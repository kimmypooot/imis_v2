<script setup>
import { computed, ref, useId } from 'vue';

/**
 * An amount in Philippine pesos: shows "₱ 20,000.00" (thousands separated,
 * two decimals) and the plain number while you type, so commas never get
 * in the way. The value is a number, or null when empty. Typed commas and
 * peso signs are ignored.
 */
const props = defineProps({
    modelValue: { type: [Number, String], default: null },
    id: { type: String, default: () => useId() },
    invalid: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    ariaLabel: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);

const focused = ref(false);
const typed = ref('');

const asNumber = (value) => {
    if (value === null || value === undefined || value === '') return null;
    const number = Number(String(value).replace(/[₱,\s]/g, ''));

    return Number.isFinite(number) ? number : null;
};

const shown = computed(() => {
    if (focused.value) return typed.value;
    const number = asNumber(props.modelValue);

    return number === null ? '' : number.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
});

const onFocus = () => {
    const number = asNumber(props.modelValue);
    typed.value = number === null ? '' : String(number);
    focused.value = true;
};
const onInput = (event) => {
    typed.value = event.target.value;
    emit('update:modelValue', asNumber(typed.value));
};
const onBlur = () => {
    focused.value = false;
    const number = asNumber(typed.value);
    emit('update:modelValue', number === null ? null : Math.round(number * 100) / 100);
};
</script>

<template>
    <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-sm text-text-muted" aria-hidden="true">₱</span>
        <input
            :id="id"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            class="form-control w-full py-2 pr-3 pl-7 text-right tabular-nums"
            :value="shown"
            :required="required"
            :disabled="disabled"
            :aria-label="ariaLabel"
            :aria-invalid="invalid ? 'true' : undefined"
            @focus="onFocus"
            @input="onInput"
            @blur="onBlur"
        />
    </div>
</template>
