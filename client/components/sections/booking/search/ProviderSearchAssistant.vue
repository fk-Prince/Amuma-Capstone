<template>
    <section
        class="overflow-hidden rounded-2xl border border-primary/15 bg-white/95 shadow-sm dark:border-white/10 dark:bg-secondary/95"
        aria-label="AI provider search"
    >
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4 dark:border-white/10">
            <h2 class="text-sm font-semibold text-secondary dark:text-white">Search with AI</h2>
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
                class="mb-4 max-h-64 space-y-4 overflow-y-auto pr-2 pb-1"
                aria-live="polite"
                aria-relevant="additions text"
            >
                <div
                    v-for="(message, index) in messages"
                    :key="index"
                    class="flex"
                    :class="
                        message.role === 'user'
                            ? 'justify-end'
                            : 'justify-start'
                    "
                >
                    <p
                        class="max-w-[90%] whitespace-pre-wrap rounded-2xl px-4 py-3 text-sm leading-5"
                        :class="
                            message.role === 'user'
                                ? 'rounded-br-md bg-primary text-white'
                                : 'rounded-bl-md bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-gray-200'
                        "
                    >
                        {{ message.content }}
                    </p>
                </div>
                <div v-if="loading" class="flex justify-start">
                    <p
                        class="rounded-2xl rounded-bl-md bg-slate-100 px-4 py-3 text-sm text-slate-500 dark:bg-white/10 dark:text-gray-400"
                    >
                        Searching...
                    </p>
                </div>
            </div>

            <form class="flex gap-3" @submit.prevent="send()">
                <input
                    v-model="draft"
                    type="text"
                    maxlength="300"
                    autocomplete="off"
                    placeholder="e.g. swimming pool in Davao"
                    aria-label="Describe the provider you are looking for"
                    class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-secondary outline-none transition placeholder:text-slate-400 focus:border-primary focus:ring-2 focus:ring-primary/10 dark:border-white/10 dark:bg-white/5 dark:text-white"
                />
                <button
                    type="submit"
                    :disabled="loading || draft.trim().length < 2"
                    class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span>{{ loading ? "Searching" : "Search" }}</span>
                    <Send v-if="!loading" class="h-3.5 w-3.5" />
                    <LoaderCircle v-else class="h-3.5 w-3.5 animate-spin" />
                </button>
            </form>
        </div>
    </section>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { useRoute } from "vue-router";
import { LoaderCircle, Send, X } from "lucide-vue-next";

type ChatMessage = {
    role: "user" | "assistant";
    content: string;
};

type SearchFilters = {
    provider_name: string;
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
const draft = ref("");
const loading = ref(false);
const messages = ref<ChatMessage[]>([]);

const currentFilters = (): SearchFilters => ({
    provider_name: String(route.query.provider_name ?? ""),
    location: String(route.query.location ?? ""),
    plan_code: String(route.query.plan_code ?? "C"),
    contract_category: String(route.query.contract_category ?? ""),
    accommodation_type: String(route.query.accommodation_type ?? ""),
    billing_cycle: String(route.query.billing_cycle ?? ""),
});

async function send() {
    const text = draft.value.trim();
    if (loading.value || text.length < 2) return;

    const history = messages.value
        .slice(-6)
        .map(({ role, content }) => ({ role, content }));
    messages.value.push({ role: "user", content: text });
    draft.value = "";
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
            content:
                response.reply ||
                "I understood your search and applied the matching filters below.",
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
</script>
