<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import HelperText from '@cscro8/ui/Components/Forms/HelperText.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatCalendarDate } from '../../Utils/datetime';

defineOptions({ layout: PortalLayout });

/**
 * DTR: your Official Business Authorization Slips (OBAS) and DTR
 * Adjustment/Pass Slips (ROO No. 299, s. 2026). File one before the
 * business, print it, have it signed, and attach the signed copy to your DTR
 * when you submit it to HRD, who verify it there. Official business is time
 * rendered: it is not deducted from your leave credits.
 */
const props = defineProps({
    slips: { type: Array, required: true },
    supervisor: { type: String, default: null },
});

const today = new Date().toISOString().slice(0, 10);
const form = useForm({ type: 'obas', date_from: today, date_to: '', time_from: '08:00', time_to: '12:00', purpose: '', destination: 'CSC RO VIII', reason_kind: '' });
const isPassSlip = computed(() => form.type === 'pass_slip');
const submit = () => form.post('/my/slips', { preserveScroll: true, onSuccess: () => form.reset('purpose', 'destination', 'date_to', 'reason_kind') });

const cancel = async (row) => {
    if (await confirm({ title: `Cancel ${row.control_number}?`, text: 'It is withdrawn; the time stops counting.', tone: 'danger', confirmText: 'Cancel slip' })) {
        router.post(`/my/slips/${row.id}/cancel`, {}, { preserveScroll: true });
    }
};

const columns = [
    { key: 'control_number', label: 'Control no.' },
    { key: 'type_label', label: 'Slip' },
    { key: 'date_from', label: 'Date', value: (row) => (row.date_from === row.date_to ? formatCalendarDate(row.date_from) : `${formatCalendarDate(row.date_from)} – ${formatCalendarDate(row.date_to)}`) },
    { key: 'time_label', label: 'Time' },
    { key: 'purpose', label: 'Purpose', sortable: false },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', sortable: false },
];
const state = (row) => (row.status === 'cancelled' ? { tone: 'neutral', label: 'Cancelled' } : row.verified_at ? { tone: 'success', label: 'Verified by HRD' } : { tone: 'warning', label: 'Attach to your DTR' });
</script>

<template>
    <Head title="My OB & Pass Slips" />

    <PageHeader
        title="My OB & Pass Slips"
        description="Official Business Authorization Slips and DTR Adjustment/Pass Slips. Sign the printed slip and attach it to your DTR when you submit it to HRD."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My OB & Pass Slips' }]"
    />

    <div class="grid gap-3 xl:grid-cols-3">
        <Card class="xl:col-span-2" title="My slips" icon="documentText">
            <DataTable :columns="columns" :rows="slips" caption="My slips" :numbered="false" empty-text="You have not filed a slip yet.">
                <template #cell-type_label="{ row }">{{ row.type_label }}<span v-if="row.type === 'pass_slip'" class="text-text-muted"> ({{ row.is_official ? 'official business' : 'personal' }})</span></template>
                <template #cell-status="{ row }"><Badge :tone="state(row).tone">{{ state(row).label }}</Badge></template>
                <template #cell-actions="{ row }">
                    <div v-if="row.status === 'filed'" class="flex gap-1">
                        <ActionButton icon="printer" :label="`Print ${row.control_number}`" :href="`/slips/${row.id}/form`" external />
                        <ActionButton v-if="!row.verified_at" icon="close" :label="`Cancel ${row.control_number}`" @click="cancel(row)" />
                    </div>
                </template>
            </DataTable>
        </Card>

        <Card title="File a slip" icon="plus">
            <form class="space-y-3" @submit.prevent="submit">
                <fieldset>
                    <legend class="sr-only">Kind of slip</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <label class="inline-flex items-center gap-2 text-sm text-text"><input v-model="form.type" type="radio" value="obas" class="h-4 w-4 border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />OBAS (official business)</label>
                        <label class="inline-flex items-center gap-2 text-sm text-text"><input v-model="form.type" type="radio" value="pass_slip" class="h-4 w-4 border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />Pass slip</label>
                    </div>
                    <InputError :message="form.errors.type" />
                </fieldset>
                <p class="rounded-md bg-surface-muted px-3 py-2 text-xs text-text-muted">
                    <template v-if="!isPassSlip">An OBAS is for official business of half a day or less, or within the same day. For a whole day, a Regional Office Order is issued instead. File it at least 1 day ahead, or before you leave the office on the same day.</template>
                    <template v-else>A pass slip is filed before you leave the office, for one day. The time you enter is only a reference: HRD use the time the Security Guard on Duty writes on the signed slip.</template>
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <InputLabel for="slip-from" required>{{ isPassSlip ? 'Date' : 'From' }}</InputLabel>
                        <input id="slip-from" v-model="form.date_from" type="date" :min="today" required class="form-control mt-1 block w-full px-3 py-2" />
                        <InputError :message="form.errors.date_from" />
                    </div>
                    <div>
                        <InputLabel v-if="!isPassSlip" for="slip-to">Until (optional)</InputLabel>
                        <input v-if="!isPassSlip" id="slip-to" v-model="form.date_to" type="date" :min="form.date_from || today" class="form-control mt-1 block w-full px-3 py-2" />
                        <InputError :message="form.errors.date_to" />
                    </div>
                    <div>
                        <InputLabel for="slip-time-from" required>{{ isPassSlip ? 'Time out' : 'Time from' }}</InputLabel>
                        <input id="slip-time-from" v-model="form.time_from" type="time" required class="form-control mt-1 block w-full px-3 py-2" />
                        <InputError :message="form.errors.time_from" />
                    </div>
                    <div>
                        <InputLabel for="slip-time-to" required>{{ isPassSlip ? 'Time back' : 'Time to' }}</InputLabel>
                        <input id="slip-time-to" v-model="form.time_to" type="time" required class="form-control mt-1 block w-full px-3 py-2" />
                        <InputError :message="form.errors.time_to" />
                    </div>
                </div>
                <div v-if="isPassSlip">
                    <TextInput id="slip-destination" v-model="form.destination" label="Name of office or place (where you are going)" maxlength="150" required :error="form.errors.destination" />
                    <fieldset class="mt-3">
                        <legend class="text-sm font-medium text-text">Reason for the pass slip <span class="text-danger-fg" aria-hidden="true">*</span></legend>
                        <div class="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                            <label class="inline-flex items-center gap-2 text-sm text-text"><input v-model="form.reason_kind" type="radio" value="official" class="h-4 w-4 border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />On official business</label>
                            <label class="inline-flex items-center gap-2 text-sm text-text"><input v-model="form.reason_kind" type="radio" value="personal" class="h-4 w-4 border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />Personal</label>
                        </div>
                        <HelperText>Official business is time rendered and is not deducted. A personal pass slip is deducted from your time (the lunch hour excepted).</HelperText>
                        <InputError :message="form.errors.reason_kind" />
                    </fieldset>
                </div>
                <div>
                    <InputLabel for="slip-purpose" required>Reason / purpose</InputLabel>
                    <Textarea id="slip-purpose" v-model="form.purpose" class="mt-1" required :invalid="!!form.errors.purpose" />
                    <InputError :message="form.errors.purpose" />
                </div>
                <p class="text-xs text-text-muted">It is approved by <strong>{{ supervisor || 'your immediate supervisor (not set yet)' }}</strong>. Official business is time rendered: it is not deducted from your leave credits.</p>
                <div class="flex justify-end"><Button type="submit" :loading="form.processing">File and generate</Button></div>
            </form>
        </Card>
    </div>
</template>
