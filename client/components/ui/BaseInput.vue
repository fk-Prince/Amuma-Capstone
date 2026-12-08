<template>
    <div class="flex flex-col gap-1.5 font-primary" :class="[className]">
        <label
            v-if="label"
            class="text-sm font-semibold text-slate-700 dark:text-gray-300"
        >
            {{ label }}
            <span v-if="required" class="text-danger ml-0.5">*</span>
            <span
                v-if="labelHint"
                class="ml-1 text-xs font-normal text-slate-400 dark:text-gray-500"
            >
                ({{ labelHint }})
            </span>
            <span
                v-if="info"
                class="group relative ml-1 inline-flex align-middle"
                tabindex="0"
                :aria-label="info"
            >
                <Info
                    class="h-3.5 w-3.5 cursor-help text-slate-400 transition group-hover:text-primary group-focus:text-primary dark:text-gray-500"
                />
                <span
                    class="pointer-events-none absolute bottom-full left-1/2 z-20 mb-1.5 w-max max-w-[220px] -translate-x-1/2 rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-normal leading-4 text-white opacity-0 shadow-lg transition group-hover:opacity-100 group-focus:opacity-100 dark:bg-white dark:text-slate-900"
                >
                    {{ info }}
                </span>
            </span>
        </label>

        <div
            class="flex items-center rounded-lg bg-white overflow-hidden transition dark:bg-secondary"
            :class="[
                currentError
                    ? 'border-red-400 focus-within:ring-red-500/15'
                    : 'border-slate-200 dark:border-white/10 focus-within:border-blue-500 focus-within:ring-blue-500/15',
                disabled
                    ? 'bg-slate-100 dark:bg-white/5'
                    : readonly
                      ? 'bg-slate-50 dark:bg-white/5'
                      : 'bg-white dark:bg-secondary',
                boxClass,
            ]"
        >
            <span
                v-if="hasPrefix"
                class="flex items-center pl-3.5 text-slate-400 dark:text-gray-500 flex-shrink-0"
            >
                <slot name="prefix" />
            </span>

            <textarea
                v-if="props.mode === 'textarea'"
                v-model="value"
                :maxlength="effectiveMax"
                :data-input-kind="kindAttr"
                :placeholder="placeholder"
                :rows="rows"
                :disabled="disabled"
                :readonly="readonly"
                :class="[
                    'flex-1 min-w-0 px-3.5 py-2.5 text-sm text-slate-800 dark:text-white bg-transparent outline-none placeholder:text-slate-400 dark:placeholder:text-gray-500',
                    allowResize ? 'resize-y' : 'resize-none',
                    readonly ? 'cursor-default' : '',
                    inputClass,
                ]"
                @blur="validateSelf"
            />
            <input
                v-else
                v-model="value"
                :type="inputType"
                :maxlength="inputType === 'number' ? undefined : effectiveMax"
                :data-input-kind="kindAttr"
                :inputmode="inputMode"
                :autocomplete="
                    fieldKind === 'phone' ? 'tel-national' : undefined
                "
                :min="min || undefined"
                :max="max || undefined"
                :step="step || undefined"
                :placeholder="placeholder"
                @keydown="blockSignKeys"
                @keydown.enter.prevent="emit('enter')"
                @focus="emit('focus', $event)"
                class="flex-1 min-w-0 px-3.5 py-2.5 text-sm text-slate-800 dark:text-white bg-transparent outline-none placeholder:text-slate-400 dark:placeholder:text-gray-500"
                :class="[
                    hasPrefix ? 'pl-2' : '',
                    readonly ? 'cursor-default' : '',
                    inputClass,
                ]"
                @blur="handleBlur"
                :disabled="disabled"
                :readonly="readonly"
            />

            <!-- <span
                v-if="hasSuffix || isSearch"
                class="flex items-center flex-shrink-0 pr-3"
            >
                <slot v-if="hasSuffix" name="suffix" />
                <Search v-else-if="isSearch" />
            </span> -->
            <span
                v-if="hasSuffix || isSearch"
                :class="[
                    'flex flex-shrink-0 items-center',
                    isSearch ? 'pr-3 text-slate-400 dark:text-gray-500' : '',
                ]"
            >
                <slot v-if="hasSuffix" name="suffix" />
                <Search v-else-if="isSearch" />
            </span>
        </div>

        <div
            v-if="currentError || showCounter"
            class="flex items-start justify-between gap-3"
        >
            <p v-if="currentError" class="text-xs text-red-500 mt-0.5">
                {{ currentError }}
            </p>
            <!-- Long text: how much room is left -->
            <span
                v-if="showCounter"
                class="ml-auto shrink-0 text-[11px] tabular-nums"
                :class="
                    length >= effectiveMax
                        ? 'font-semibold text-amber-600 dark:text-amber-300'
                        : 'text-slate-400 dark:text-gray-500'
                "
            >
                {{ length }}/{{ effectiveMax }}
            </span>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, watch, useSlots } from "vue";
import { type ZodType } from "zod";
import { Info } from "lucide-vue-next";

import Search from "../icons/search.vue";

defineOptions({ name: "BaseInput" });

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: "",
    },
    label: {
        type: String,
        default: "",
    },
    labelHint: {
        type: String,
        default: "",
    },
    info: {
        type: String,
        default: "",
    },
    placeholder: String,
    error: String,
    schema: {
        type: Object as () => ZodType | undefined,
        default: undefined,
    },
    required: {
        type: Boolean,
        default: false,
    },
    mode: {
        type: String,
        default: "text",
    },
    inputClass: {
        type: String,
        default: "",
    },
    isSearch: {
        type: Boolean,
        default: false,
    },
    textMax: {
        type: Number,
        default: 255,
    },
    min: {
        type: String,
        default: "",
    },
    max: {
        type: String,
        default: "",
    },
    step: {
        type: String,
        default: "",
    },
    boxClass: {
        type: String,
        default: "border-[1.5px] focus-within:ring-2",
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    readonly: {
        type: Boolean,
        default: false,
    },
    className: {
        type: String,
        default: "",
    },
    allowResize: {
        type: Boolean,
        default: false,
    },
    rows: {
        type: Number,
        default: 0,
    },
    // What the field holds, for typing rules: "name", "email", "phone",
    // "text", or "raw" (no filtering). Worked out from mode/label if not given.
    kind: {
        type: String,
        default: "",
    },
});

const emit = defineEmits(["update:modelValue", "enter", "focus", "blur"]);

const externalError = ref(props.error);
const localError = ref("");

const currentError = computed(() => externalError.value || localError.value);

watch(
    () => props.error,
    (val) => {
        externalError.value = val;
        if (val) localError.value = "";
    },
);

function validateSelf() {
    if (!props.schema) return;

    const result = props.schema.safeParse(props.modelValue);
    localError.value = result.success
        ? ""
        : (result.error.issues[0]?.message ?? "Invalid value");
}

function handleBlur() {
    validateSelf();
    emit("blur");
}

const value = computed({
    get: () => props.modelValue,
    set: (val) => {
        emit("update:modelValue", val);
        externalError.value = "";
        if (localError.value) {
            validateSelf();
        }
    },
});

function blockSignKeys(event: KeyboardEvent) {
    const nonNegative = props.min !== "" && Number(props.min) >= 0;

    // Scientific notation ("1e5") is never what anyone means here.
    if (inputType.value === "number" && ["e", "E"].includes(event.key)) {
        event.preventDefault();
    }

    if (
        inputType.value === "number" &&
        nonNegative &&
        ["-", "+", "e", "E"].includes(event.key)
    ) {
        event.preventDefault();
    }

    if (
        inputType.value === "number" &&
        props.step === "1" &&
        [".", ","].includes(event.key)
    ) {
        event.preventDefault();
    }
}

// Typing rules (see plugins/input-guard.client.ts): which kind of field this is.
const PERSON_NAME =
    /^(first|middle|last|full|given|family)\s*name$|^name$|^surname$|^suffix$/i;
const PHONE_LABEL = /(phone|mobile|contact\s*(number|no\.?))/i;
const TIN_LABEL = /^TIN\b|taxpayer identification/i;

const fieldKind = computed(() => {
    if (props.kind) return props.kind;
    if (props.mode === "password") return "raw";
    if (props.mode === "email") return "email";
    if (props.mode === "textarea") return "textarea";
    if (["number", "date", "time", "datetime"].includes(props.mode))
        return "raw";

    const label = props.label.trim();
    if (/e-?mail/i.test(label)) return "email";
    if (PERSON_NAME.test(label)) return "name";
    if (PHONE_LABEL.test(label)) return "phone";
    if (TIN_LABEL.test(label)) return "tin";
    return "text";
});

const kindAttr = computed(() => (props.isSearch ? "text" : fieldKind.value));

// Sensible length limits per kind (never above what the form allows).
const effectiveMax = computed(() => {
    switch (fieldKind.value) {
        case "name":
            return Math.min(props.textMax, 50);
        case "email":
            return Math.min(props.textMax, 100);
        case "phone":
            // Room for a pasted "+63 917 123 4567"; only 10 digits are kept.
            return 16;
        default:
            return props.textMax;
    }
});

const inputMode = computed(() => {
    if (fieldKind.value === "phone") return "numeric";
    if (fieldKind.value === "email") return "email";
    return undefined;
});

const length = computed(() => String(props.modelValue ?? "").length);
const showCounter = computed(
    () => props.mode === "textarea" && !props.readonly && !props.disabled,
);

const slots = useSlots();

const hasPrefix = computed(() => !!slots.prefix);
const hasSuffix = computed(() => !!slots.suffix);

const inputType = computed(() => {
    switch (props.mode) {
        case "password":
            return "password";
        case "email":
            return "email";
        case "number":
            return "number";
        case "date":
            return "date";
        case "time":
            return "time";
        case "datetime":
            return "datetime-local";
        default:
            return "text";
    }
});
</script>
