<template>
    <Teleport to="body">
        <div
            v-if="open && anchor"
            class="fixed z-[120] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-white/10 dark:bg-secondary"
            :style="positionStyle"
            @mousedown.prevent
        >
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 dark:border-white/10">
                <div>
                    <p class="text-sm font-semibold text-secondary dark:text-white">
                        {{ title }}
                    </p>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-gray-400">
                        {{ subtitle }}
                    </p>
                </div>
                <span class="text-xs text-slate-400">
                    {{ visibleSuggestions.length }} shown
                </span>
            </div>

            <div class="max-h-72 overflow-y-auto p-2" role="listbox">
                <p v-if="loading && !suggestions.length" class="px-3 py-3 text-sm text-slate-500 dark:text-gray-400">
                    Loading suggestions...
                </p>
                <p v-else-if="!visibleSuggestions.length" class="px-3 py-3 text-sm text-slate-500 dark:text-gray-400">
                    {{ emptyText }}
                </p>
                <button
                    v-for="suggestion in visibleSuggestions"
                    :key="suggestion"
                    type="button"
                    role="option"
                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-left text-sm text-slate-700 transition hover:bg-primary/5 hover:text-primary dark:text-gray-200 dark:hover:bg-white/5"
                    @click="emit('select', suggestion)"
                >
                    <Sparkles class="h-3.5 w-3.5 shrink-0 text-primary" />
                    <span>{{ suggestion }}</span>
                </button>
            </div>

            <button
                v-if="hasMore || visibleSuggestions.length < suggestions.length"
                type="button"
                :disabled="loading"
                class="w-full border-t border-slate-100 px-4 py-2.5 text-sm font-medium text-primary hover:bg-primary/5 disabled:cursor-wait disabled:opacity-60 dark:border-white/10 dark:hover:bg-white/5"
                @click="loadMore"
            >
                {{ loading ? "Loading..." : "Load more suggestions" }}
            </button>
        </div>
    </Teleport>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Sparkles } from "lucide-vue-next";

const props = withDefaults(
    defineProps<{
        open: boolean;
        anchor: HTMLElement | null;
        suggestions: readonly string[];
        title: string;
        subtitle: string;
        emptyText?: string;
        hasMore?: boolean;
        loading?: boolean;
    }>(),
    {
        emptyText: "No suggestions available.",
        hasMore: false,
        loading: false,
    },
);

const emit = defineEmits<{
    (event: "select", suggestion: string): void;
    (event: "load-more"): void;
}>();

const position = ref({ top: 0, left: 8, width: 280 });
const visibleSuggestions = computed(() => props.suggestions);
const positionStyle = computed(() => ({
    top: `${position.value.top}px`,
    left: `${position.value.left}px`,
    width: `${position.value.width}px`,
    maxWidth: "calc(100vw - 1rem)",
}));

function updatePosition() {
    if (!props.anchor || typeof window === "undefined") return;

    const rect = props.anchor.getBoundingClientRect();
    const width = Math.min(Math.max(rect.width, 240), window.innerWidth - 16);
    const left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
    const maxHeight = Math.min(340, window.innerHeight - 16);
    const spaceBelow = window.innerHeight - rect.bottom - 8;
    const top =
        spaceBelow < 200 && rect.top > maxHeight
            ? Math.max(8, rect.top - maxHeight - 8)
            : rect.bottom + 6;

    position.value = { top, left, width };
}

function loadMore() {
    emit("load-more");
}

watch(
    () => props.open,
    async (open) => {
        if (!open) return;
        await nextTick();
        updatePosition();
    },
);

watch(
    () => props.anchor,
    async () => {
        if (!props.open) return;
        await nextTick();
        updatePosition();
    },
);

onMounted(() => {
    window.addEventListener("scroll", updatePosition, true);
    window.addEventListener("resize", updatePosition);
});

onBeforeUnmount(() => {
    window.removeEventListener("scroll", updatePosition, true);
    window.removeEventListener("resize", updatePosition);
});
</script>
