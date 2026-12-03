<template>
    <section
        class="overflow-hidden rounded-2xl border border-primary/15 bg-white/95 shadow-sm dark:border-white/10 dark:bg-secondary/95"
        aria-label="AI provider search results"
    >
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4 dark:border-white/10">
            <div>
                <h2 class="text-sm font-semibold text-secondary dark:text-white">Search with AI</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-gray-400">Using the query from the search box</p>
            </div>
            <button
                type="button"
                aria-label="Close AI search"
                class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-white"
                @click="emit('close')"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <div class="p-6">
            <div
                v-if="messages.length || loading"
                class="max-h-64 space-y-4 overflow-y-auto pr-2 pb-1"
                aria-live="polite"
                aria-relevant="additions text"
            >
                <div
                    v-for="(message, index) in messages"
                    :key="index"
                    class="flex"
                    :class="message.role === 'user' ? 'justify-end' : 'justify-start'"
                >
                    <p
                        class="max-w-[90%] whitespace-pre-wrap rounded-2xl px-4 py-3 text-sm leading-5"
                        :class="message.role === 'user'
                            ? 'rounded-br-md bg-primary text-white'
                            : 'rounded-bl-md bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-gray-200'"
                    >
                        {{ message.content }}
                    </p>
                </div>
                <div v-if="loading" class="flex justify-start">
                    <p class="rounded-2xl rounded-bl-md bg-slate-100 px-4 py-3 text-sm text-slate-500 dark:bg-white/10 dark:text-gray-400">
                        Searching...
                    </p>
                </div>
            </div>

            <p v-else class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600 dark:bg-white/5 dark:text-gray-300">
                Type a provider, service, or facility feature in the search box above, then choose Search with AI.
            </p>
        </div>
    </section>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { useRoute } from "vue-router";
import { X } from "lucide-vue-next";

type ChatMessage = {
    role: "user" | "assistant";
    content: string;
};

type SearchFilters = {
    provider_name: string;
    amenity: string;
    location: string;
    plan_code: string;
    contract_category: string;
    accommodation_type: string;
    billing_cycle: string;
};

const emit = defineEmits<{
    (event: "apply-filters", filters: SearchFilters): void;
    (event: "close"): void;
}>();

const route = useRoute();
const config = useRuntimeConfig();
const loading = ref(false);
const messages = ref<ChatMessage[]>([]);

const currentFilters = (): SearchFilters => ({
    provider_name: "",
    amenity: String(route.query.amenity ?? ""),
    location: String(route.query.location ?? ""),
    plan_code: String(route.query.plan_code ?? "C"),
    contract_category: String(route.query.contract_category ?? ""),
    accommodation_type: String(route.query.accommodation_type ?? ""),
    billing_cycle: String(route.query.billing_cycle ?? ""),
});

async function search(query: string) {
    const text = query.trim();
    if (loading.value) return;

    if (text.length < 2) {
        messages.value.push({
            role: "assistant",
            content: "Enter a provider, service, or feature in the search box above first.",
        });
        return;
    }

    const history = messages.value
        .filter(({ role, content }) => !(role === "assistant" && content.trim().toLowerCase() === "error"))
        .slice(-6)
        .map(({ role, content }) => ({ role, content }));
    messages.value.push({ role: "user", content: text });
    loading.value = true;

    try {
        const response = await $fetch<{
            can_search: boolean;
            reply: string;
            filters: SearchFilters;
        }>(`${config.public.backendApi}/api/branches/ai-search`, {
            method: "POST",
            body: {
                message: text,
                history,
                current_filters: currentFilters(),
            },
        });

        messages.value.push({
            role: "assistant",
            content: response.reply || "I applied those filters. Provider results are shown below.",
        });

        if (response.can_search && response.filters) {
            emit("apply-filters", response.filters);
        }
    } catch (error: any) {
        const errorMessage = String(error?.data?.message ?? "").trim();
        messages.value.push({
            role: "assistant",
            content:
                errorMessage && errorMessage.toLowerCase() !== "error"
                    ? errorMessage
                    : "I couldn't connect to AI search. Please try again in a moment.",
        });
    } finally {
        loading.value = false;
    }
}

defineExpose({ search });
</script>
