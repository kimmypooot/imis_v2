<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PortalLayout from '../Layouts/PortalLayout.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import { useBranding } from '../Composables/useBranding';

/**
 * DTR: what the QR code on a printed OBAS or pass slip opens. Anyone can
 * check it, signed in or not. It says only whether the slip is genuine and
 * still in force, with the name and the date: never the purpose.
 */
defineOptions({
    layout: (render, page) => (page.props.auth?.user ? render(PortalLayout, () => page) : page),
});

const props = defineProps({
    state: { type: String, required: true },
    type_label: { type: String, default: null },
    control_number: { type: String, default: null },
    employee: { type: String, default: null },
    dates: { type: String, default: null },
    time_label: { type: String, default: null },
});

const signedIn = !!usePage().props.auth?.user;
const brand = useBranding();

const states = {
    valid: { icon: 'checkCircle', title: 'This slip is genuine', text: 'It was filed in IMIS and is still in force. It counts once signed by the approver.', tone: 'bg-success-bg text-success-fg' },
    cancelled: { icon: 'exclamation', title: 'This slip was cancelled', text: 'The employee withdrew it. Do not honour this printed copy.', tone: 'bg-warning-bg text-warning-fg' },
    not_found: { icon: 'close', title: 'No slip matches this code', text: 'Check that the code was scanned correctly. A slip that was not filed in IMIS has no code.', tone: 'bg-danger-bg text-danger-fg' },
};
const view = computed(() => states[props.state] ?? states.not_found);
</script>

<template>
    <Head title="Validate a slip" />

    <div :class="signedIn ? '' : 'min-h-dvh bg-surface-muted px-4 py-8 sm:px-6'">
        <div class="mx-auto max-w-xl">
            <div v-if="!signedIn" class="mb-5 flex items-center gap-3">
                <span class="flex shrink-0 rounded-lg bg-white p-1.5 shadow-sm">
                    <img :src="brand.app_logo" alt="" class="h-10 w-auto" />
                </span>
                <p class="text-sm font-semibold text-text">Integrated Management Information System (IMIS)</p>
            </div>

            <section class="overflow-hidden rounded-xl border border-border bg-surface shadow-sm">
                <div class="flex items-start gap-3 px-6 py-5" :class="view.tone">
                    <Icon :name="view.icon" />
                    <div>
                        <h1 class="text-lg font-semibold">{{ view.title }}</h1>
                        <p class="mt-1 text-sm">{{ view.text }}</p>
                    </div>
                </div>

                <dl v-if="employee" class="divide-y divide-border px-6 text-sm">
                    <div class="flex justify-between gap-4 py-3"><dt class="text-text-muted">Slip</dt><dd class="font-medium text-text">{{ type_label }}, {{ control_number }}</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-text-muted">Employee</dt><dd class="font-medium text-text">{{ employee }}</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-text-muted">Date</dt><dd class="font-medium text-text">{{ dates }}</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-text-muted">Time</dt><dd class="font-medium text-text">{{ time_label }}</dd></div>
                </dl>

                <p class="border-t border-border px-6 py-4 text-xs text-text-muted">
                    ROO No. 299, s. 2026. This page does not show the purpose of the slip.
                    <Link v-if="!signedIn" href="/privacy" class="text-link hover:underline">Privacy notice</Link>
                </p>
            </section>
        </div>
    </div>
</template>
