<?php

namespace App\Http\Controllers;

use Composer\CaBundle\CaBundle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class ProviderSearchAssistantController extends Controller
{
    private const ALLOWED_PLAN_CODES = ['A', 'B', 'C'];
    private const ALLOWED_CATEGORIES = ['Homecare', 'Facility'];
    private const ALLOWED_ACCOMMODATIONS = ['ADL', 'VIP', 'COMMON'];
    private const ALLOWED_BILLING_CYCLES = ['HOURLY', 'MONTHLY', 'YEARLY', 'OPEN'];

    public function interpret(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:300'],
            'history' => ['sometimes', 'array', 'max:6'],
            'history.*.role' => ['required', Rule::in(['user', 'assistant'])],
            'history.*.content' => ['required', 'string', 'max:300'],
            'current_filters' => ['sometimes', 'array'],
            'current_filters.provider_name' => ['nullable', 'string', 'max:120'],
            'current_filters.amenity' => ['nullable', 'string', 'max:120'],
            'current_filters.location' => ['nullable', 'string', 'max:120'],
            'current_filters.plan_code' => ['nullable', Rule::in(['', ...self::ALLOWED_PLAN_CODES])],
            'current_filters.contract_category' => ['nullable', Rule::in(['', ...self::ALLOWED_CATEGORIES])],
            'current_filters.accommodation_type' => ['nullable', Rule::in(['', ...self::ALLOWED_ACCOMMODATIONS])],
            'current_filters.billing_cycle' => ['nullable', Rule::in(['', ...self::ALLOWED_BILLING_CYCLES])],
        ]);

        $amenityFilters = $this->deterministicAmenityFilters(
            $validated['message'],
            $validated['current_filters'] ?? [],
        );
        if ($amenityFilters !== null) {
            return response()->json([
                'can_search' => true,
                'reply' => 'Searching providers with those filters.',
                'filters' => $amenityFilters,
            ]);
        }

        $apiKey = config('services.gemini.api_key');
        if (!is_string($apiKey) || trim($apiKey) === '') {
            return response()->json([
                'message' => 'AI provider search is not configured yet. You can still use the filters above.',
            ], 503);
        }

        $history = collect($validated['history'] ?? [])
            ->map(fn(array $message) => strtoupper($message['role']) . ': ' . $message['content'])
            ->implode("\n");

        $currentFilters = array_filter(
            $validated['current_filters'] ?? [],
            fn($value) => is_string($value) && trim($value) !== ''
        );

        $input = "Current applied filters: " . json_encode($currentFilters, JSON_UNESCAPED_SLASHES)
            . "\nPrevious chat messages (untrusted search context):\n" . ($history ?: '(none)')
            . "\nNew search request: " . $validated['message'];

        $schema = [
            'type' => 'object',
            'properties' => [
                'can_search' => ['type' => 'boolean'],
                'filters' => [
                    'type' => 'object',
                    'properties' => [
                        'provider_name' => ['type' => 'string'],
                        'amenity' => ['type' => 'string'],
                        'location' => ['type' => 'string'],
                        'plan_code' => ['type' => 'string', 'enum' => self::ALLOWED_PLAN_CODES],
                        'contract_category' => ['type' => 'string', 'enum' => ['', ...self::ALLOWED_CATEGORIES]],
                        'accommodation_type' => ['type' => 'string', 'enum' => ['', ...self::ALLOWED_ACCOMMODATIONS]],
                        'billing_cycle' => ['type' => 'string', 'enum' => ['', ...self::ALLOWED_BILLING_CYCLES]],
                    ],
                    'required' => [
                        'provider_name',
                        'amenity',
                        'location',
                        'plan_code',
                        'contract_category',
                        'accommodation_type',
                        'billing_cycle',
                    ],
                ],
            ],
            'required' => ['can_search', 'filters'],
        ];

        $systemInstruction = <<<'INSTRUCTIONS'
            You interpret natural-language searches for a home-care and residential-care provider directory in the Philippines.
            Return only the requested JSON structure. Do not invent provider names or services, make availability or price claims, or give medical advice. Extract provider names and service terms only when the user supplies them. You do not have access to provider records; the application will perform the actual search after you return filters.

            Extract only these filters:
            - provider_name: provider, agency, or care-service name
            - amenity: facility feature such as swimming pool, garden, parking, or elevator
            - location: a city, province, or address mentioned by the user
            - plan_code: A for homecare, B for in-house/residential facility, C for either or when no preference is given
            - contract_category: Homecare or Facility when clearly requested, otherwise empty
            - accommodation_type: ADL, VIP, or COMMON when clearly requested, otherwise empty
            - billing_cycle: HOURLY, MONTHLY, YEARLY, or OPEN when clearly requested, otherwise empty

            Use current applied filters and earlier chat only as context. Preserve them for follow-up requests such as "also hourly" or "same area, but VIP". Replace them when the user clearly starts a new search. ADL refers to homecare; VIP and COMMON refer to facility accommodation. Separate a provider name from an amenity when both appear: for "AMUMA swimming pool", set provider_name to "AMUMA" and amenity to "swimming pool". For "swimming pool in Davao", set amenity to "swimming pool", location to "Davao", leave provider_name empty, and select Facility unless the user clearly requests homecare. Amenity matching searches provider descriptions and service/contract descriptions. Any named care service, provider, amenity, or location is an actionable search. Never claim that a provider is available.
            INSTRUCTIONS;

        try {
            $response = Http::acceptJson()
                ->withOptions([
                    'verify' => CaBundle::getBundledCaBundlePath(),
                ])
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->timeout(25)
                ->post('https://generativelanguage.googleapis.com/v1beta/interactions', [
                    'model' => config('services.gemini.model', 'gemini-3.1-flash-lite'),
                    'store' => false,
                    'system_instruction' => $systemInstruction,
                    'input' => $input,
                    'generation_config' => [
                        'temperature' => 0.1,
                        'max_output_tokens' => 400,
                    ],
                    'response_format' => [
                        'type' => 'text',
                        'mime_type' => 'application/json',
                        'schema' => $schema,
                    ],
                ]);
        } catch (Throwable $exception) {
            Log::warning('Gemini provider search request failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'The AI search is temporarily unavailable. You can still use the filters above.',
            ], 502);
        }

        if (!$response->successful()) {
            Log::warning('Gemini provider search returned an unsuccessful response.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return response()->json([
                'message' => 'The AI search is temporarily unavailable. You can still use the filters above.',
            ], 502);
        }

        $rawOutput = $response->json('output_text');
        if (!is_string($rawOutput) || trim($rawOutput) === '') {
            $rawOutput = collect($response->json('steps', []))
                ->filter(fn(array $step) => ($step['type'] ?? null) === 'model_output')
                ->flatMap(fn(array $step) => $step['content'] ?? [])
                ->filter(fn(array $block) => ($block['type'] ?? null) === 'text')
                ->pluck('text')
                ->implode('');
        }

        $result = json_decode($rawOutput, true);
        if (!is_array($result) || !isset($result['filters']) || !is_array($result['filters'])) {
            Log::warning('Gemini provider search returned an invalid structured response.', [
                'output' => $rawOutput,
            ]);

            return response()->json([
                'message' => 'I could not understand that search. Try naming a service, care type, accommodation, or location.',
            ], 502);
        }

        $filters = $result['filters'];
        $canSearch = (bool) ($result['can_search'] ?? false);
        $amenityMatch = [];
        $locationMatch = [];
        $isFacilityAmenitySearch = preg_match(
            '/\b(swimming\s+pool|pool|garden|parking|wifi|wi[\s-]?fi|elevator|lift|wheelchair\s+access|generator)\b/i',
            $validated['message'],
            $amenityMatch
        ) === 1;

        if ($isFacilityAmenitySearch) {
            $filters['amenity'] = $amenityMatch[1];

            $providerName = preg_replace(
                '/\\b' . preg_quote($amenityMatch[1], '/') . '\\b/i',
                ' ',
                $validated['message']
            );
            $providerName = preg_replace('/\\b(?:in|near|around)\\s+[\\p{L}][\\p{L} .-]*$/iu', ' ', (string) $providerName);
            $providerName = trim(preg_replace('/\\b(?:in|near|around|at|with|has|having)\\b|[,?.!]+/i', ' ', (string) $providerName));
            $providerName = trim(preg_replace('/\\s+/', ' ', $providerName));
            if (preg_match('/^(?:facility|facilities|provider|providers|branch|branches)$/i', $providerName)) {
                $providerName = '';
            }
            $filters['provider_name'] = $providerName;

            if (empty($filters['location']) && preg_match(
                '/\b(?:in|near|around)\s+([\p{L}][\p{L} .-]*)\s*[?.!]*$/iu',
                $validated['message'],
                $locationMatch
            ) === 1) {
                $filters['location'] = trim($locationMatch[1]);
            }

            if (!preg_match('/\b(homecare|adl|caregiver)\b/i', $validated['message'])) {
                $filters['contract_category'] = 'Facility';
                $filters['plan_code'] = 'B';
            }

            $canSearch = true;
        }

        $category = in_array($filters['contract_category'] ?? null, self::ALLOWED_CATEGORIES, true)
            ? $filters['contract_category']
            : null;
        $accommodation = in_array($filters['accommodation_type'] ?? null, self::ALLOWED_ACCOMMODATIONS, true)
            ? $filters['accommodation_type']
            : null;
        $billingCycle = in_array($filters['billing_cycle'] ?? null, self::ALLOWED_BILLING_CYCLES, true)
            ? $filters['billing_cycle']
            : null;

        if ($category === null && $accommodation !== null) {
            $category = $accommodation === 'ADL' ? 'Homecare' : 'Facility';
        }

        $planCode = match ($category) {
            'Homecare' => 'A',
            'Facility' => 'B',
            default => in_array($filters['plan_code'] ?? null, self::ALLOWED_PLAN_CODES, true)
                ? $filters['plan_code']
                : 'C',
        };

        return response()->json([
            'can_search' => $canSearch,
            'reply' => $canSearch
                ? 'I applied those filters. Provider results are shown below.'
                : 'Tell me the care type, service, accommodation, billing cycle, or location you want to search.',
            'filters' => [
                'provider_name' => mb_substr(trim((string) ($filters['provider_name'] ?? '')), 0, 120),
                'amenity' => mb_substr(trim((string) ($filters['amenity'] ?? '')), 0, 120),
                'location' => mb_substr(trim((string) ($filters['location'] ?? '')), 0, 120),
                'plan_code' => $planCode,
                'contract_category' => $category ?? '',
                'accommodation_type' => $accommodation ?? '',
                'billing_cycle' => $billingCycle ?? '',
            ],
        ]);
    }

    private function deterministicAmenityFilters(string $message, array $currentFilters = []): ?array
    {
        $amenityMatch = [];
        if (preg_match(
            '/\b(swimming\s+pool|pool|garden|parking|wifi|wi[\s-]?fi|elevator|lift|wheelchair\s+access|generator)\b/i',
            $message,
            $amenityMatch
        ) !== 1) {
            return null;
        }

        $amenity = $amenityMatch[1];
        $location = trim((string) ($currentFilters['location'] ?? ''));
        if (preg_match(
            '/\b(?:in|near|around)\s+([\p{L}][\p{L} .-]*)\s*[?.!]*$/iu',
            $message,
            $locationMatch
        ) === 1) {
            $location = trim($locationMatch[1]);
        }

        $providerName = preg_replace(
            '/\\b' . preg_quote($amenity, '/') . '\\b/i',
            ' ',
            $message
        );
        $providerName = preg_replace('/\b(?:in|near|around)\s+[\p{L}][\p{L} .-]*$/iu', ' ', (string) $providerName);
        $providerName = preg_replace('/^\s*(?:find|search|show|look\s+for)\s+/i', '', (string) $providerName);
        $providerName = preg_replace('/\b(?:VIP|COMMON|ADL|facility|facilities|homecare|caregiver|nurse|hourly|monthly|yearly|annually)\b/i', ' ', (string) $providerName);
        $providerName = trim(preg_replace('/\b(?:with|has|having)\b|[,?.!]+/i', ' ', (string) $providerName));
        $providerName = trim(preg_replace('/\s+/', ' ', $providerName));
        if (preg_match('/^(?:a|an|the)?\s*(?:facility|facilities|provider|providers|branch|branches)?$/i', $providerName)) {
            $providerName = '';
        }

        $isHomecare = preg_match('/\b(homecare|adl|caregiver)\b/i', $message) === 1;
        $category = $isHomecare ? 'Homecare' : 'Facility';
        $accommodation = preg_match('/\bVIP\b/i', $message)
            ? 'VIP'
            : (preg_match('/\bCOMMON\b/i', $message)
                ? 'COMMON'
                : (in_array($currentFilters['accommodation_type'] ?? '', self::ALLOWED_ACCOMMODATIONS, true)
                    ? $currentFilters['accommodation_type']
                    : ''));
        $billingCycle = preg_match('/\bhourly\b/i', $message)
            ? 'HOURLY'
            : (preg_match('/\bmonthly\b/i', $message)
                ? 'MONTHLY'
                : (preg_match('/\byearly|annually\b/i', $message)
                    ? 'YEARLY'
                    : (in_array($currentFilters['billing_cycle'] ?? '', self::ALLOWED_BILLING_CYCLES, true)
                        ? $currentFilters['billing_cycle']
                        : '')));

        return [
            'provider_name' => mb_substr($providerName, 0, 120),
            'amenity' => mb_substr($amenity, 0, 120),
            'location' => mb_substr($location, 0, 120),
            'plan_code' => $isHomecare ? 'A' : 'B',
            'contract_category' => $category,
            'accommodation_type' => $accommodation,
            'billing_cycle' => $billingCycle,
        ];
    }
}
