<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ProgressRing from '@cscro8/ui/Components/UI/ProgressRing.vue';

/**
 * How far a file upload has gone: the shared ProgressRing with a short
 * line beside it. While the file is being sent the ring fills with the
 * percentage; once it is all sent the ring turns while the server reads it;
 * when the server answers, the ring closes with a check (saved) or a cross
 * (not saved) for a moment, then goes away.
 *
 * Give it an Inertia `form` (useForm): its progress and outcome are read
 * from it, and `when` limits it to submits that carry a file. For a plain
 * router visit, pass `progress` (from `onProgress`) and `outcome`
 * ('success' or 'error', set in `onSuccess` / `onError`) instead.
 */
const props = defineProps({
    form: { type: Object, default: null },
    /** Only follow the form while this holds (an optional file is attached). */
    when: { type: Boolean, default: true },
    progress: { type: Object, default: null },
    outcome: { type: String, default: null },
    /** The line once the file is sent, while the server works on it. */
    processingLabel: { type: String, default: 'Processing…' },
    successLabel: { type: String, default: 'Uploaded' },
    errorLabel: { type: String, default: 'Not uploaded' },
});

const LINGER_MS = 2500;

const current = computed(() => (props.form ? (props.when ? props.form.progress : null) : props.progress));
const result = computed(() => {
    if (!props.form) {
        return props.outcome;
    }

    return props.form.wasSuccessful ? 'success' : props.form.hasErrors ? 'error' : null;
});

const finished = ref(null);
let timer = null;

watch(current, (now, before) => {
    clearTimeout(timer);

    if (now) {
        finished.value = null;
    } else if (before && result.value) {
        finished.value = result.value;
        timer = setTimeout(() => (finished.value = null), LINGER_MS);
    }
});

onBeforeUnmount(() => clearTimeout(timer));

const percentage = computed(() => current.value?.percentage ?? null);
const sending = computed(() => percentage.value !== null && percentage.value < 100);
const line = computed(() => {
    if (finished.value) {
        return finished.value === 'success' ? props.successLabel : props.errorLabel;
    }

    return sending.value ? `Uploading ${Math.round(percentage.value)}%` : props.processingLabel;
});
</script>

<template>
    <span
        v-if="current || finished"
        class="inline-flex items-center gap-2 self-center text-xs"
        :class="finished === 'success' ? 'text-success-fg' : finished === 'error' ? 'text-danger-fg' : 'text-text-muted'"
        aria-live="polite"
    >
        <ProgressRing size="sm" :value="sending ? percentage : null" :status="finished" :label="line" />
        <span class="tabular-nums" :class="{ 'font-medium': finished }">{{ line }}</span>
    </span>
</template>
