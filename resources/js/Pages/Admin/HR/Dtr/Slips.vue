<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import HelperText from '@cscro8/ui/Components/Forms/HelperText.vue';
import { formatCalendarDate, formatDateTime } from '../../../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * DTR: the OBAS and pass slips filed in a month. The signed copies come
 * attached to each employee's DTR (ROO No. 299, s. 2026); HRD verify them
 * here, one by one or all that are still waiting.
 */
const props = defineProps({
    filters: { type: Object, required: true },
    monthLabel: { type: String, required: true },
    slips: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});

const apply = (changes) => {
    const query = { ...props.filters, ...changes };
    router.get('/admin/hr/dtr/slips', Object.fromEntries(Object.entries(query).filter(([, value]) => value !== null && value !== '')), { preserveScroll: true });
};

// An OBAS is verified against its signed copy; a pass slip by recording the guard's times (below).
const waiting = computed(() => props.slips.filter((slip) => slip.status === 'filed' && !slip.verified_at && slip.type === 'obas'));
const verifyForm = useForm({ ids: [] });
const verify = (ids) => {
    verifyForm.ids = ids;
    verifyForm.post('/admin/hr/dtr/slips/verify', { preserveScroll: true });
};

// A pass slip's time as typed is only a reference: what the DTR uses is the time the Security Guard on Duty wrote on the signed slip.
const recording = ref(null);
const guard = useForm({ actual_time_out: '', actual_time_in: '' });
const openGuard = (row) => {
    recording.value = row;
    guard.clearErrors();
    guard.actual_time_out = row.actual_time_out ?? '';
    guard.actual_time_in = row.actual_time_in ?? '';
};
const saveGuard = () => guard.post(`/admin/hr/dtr/slips/${recording.value.id}/guard`, { preserveScroll: true, onSuccess: () => (recording.value = null) });

const columns = [
    { key: 'control_number', label: 'Control no.' },
    { key: 'employee', label: 'Employee' },
    { key: 'type_label', label: 'Slip' },
    { key: 'date_from', label: 'Date', value: (row) => (row.date_from === row.date_to ? formatCalendarDate(row.date_from) : `${formatCalendarDate(row.date_from)} – ${formatCalendarDate(row.date_to)}`) },
    { key: 'time_label', label: 'Time (as filed)' },
    { key: 'guard_label', label: "Guard's time", value: (row) => row.guard_label ?? (row.type === 'pass_slip' ? 'Not recorded' : '') },
    { key: 'purpose', label: 'Purpose', sortable: false },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', sortable: false },
];
const state = (row) => (row.status === 'cancelled' ? { tone: 'neutral', label: 'Cancelled' } : row.verified_at ? { tone: 'success', label: 'Verified' } : { tone: 'warning', label: 'To verify' });
</script>

<template>
    <Head title="OB & Pass Slips" />

    <PageHeader
        title="OB & Pass Slips"
        description="Official business is time rendered: the DTR counts it and it is not charged to leave credits. Verify each slip against the signed copy attached to the employee's DTR."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'DTR Management', href: '/admin/hr/dtr' }, { label: 'OB & Pass Slips' }]"
    >
        <template #actions>
            <label class="sr-only" for="slips-month">Month</label>
            <input id="slips-month" type="month" :value="filters.month" class="filter-control" @change="apply({ month: $event.target.value })" />
            <label class="sr-only" for="slips-status">Status</label>
            <select id="slips-status" :value="filters.status ?? ''" class="filter-control" @change="apply({ status: $event.target.value || null })">
                <option value="">All slips</option>
                <option value="to_verify">To verify</option>
                <option value="verified">Verified</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </template>
    </PageHeader>

    <Card :title="`Slips, ${monthLabel}`" icon="documentText">
        <template v-if="canManage && waiting.length" #actions>
            <Button size="sm" :loading="verifyForm.processing" @click="verify(waiting.map((slip) => slip.id))">Verify all {{ waiting.length }} shown</Button>
        </template>
        <DataTable :columns="columns" :rows="slips" caption="OB and pass slips" :export-name="`imis-dtr-slips-${filters.month}`" empty-text="No slips this month.">
            <template #cell-employee="{ row }"><PersonCell :name="row.employee" :photo-url="row.photo_url" :subtitle="row.office" /></template>
            <template #cell-type_label="{ row }">{{ row.type_label }}<span v-if="row.type === 'pass_slip'" class="text-text-muted"> ({{ row.is_official ? 'official' : 'personal' }})</span></template>
            <template #cell-status="{ row }">
                <Badge :tone="state(row).tone">{{ state(row).label }}</Badge>
                <span v-if="row.verified_by" class="mt-1 block text-xs text-text-muted">{{ row.verified_by }} · {{ formatDateTime(row.verified_at) }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex gap-1">
                    <ActionButton icon="printer" :label="`Open ${row.control_number}`" :href="`/slips/${row.id}/form`" external />
                    <ActionButton v-if="canManage && row.status === 'filed' && !row.verified_at && row.type === 'obas'" icon="checkCircle" :label="`Verify ${row.control_number}`" @click="verify([row.id])" />
                    <ActionButton v-if="canManage && row.status === 'filed' && row.type === 'pass_slip'" icon="clock" :label="`Record the guard's times on ${row.control_number}`" @click="openGuard(row)" />
                </div>
            </template>
        </DataTable>
    </Card>

    <Modal :open="recording !== null" title="Guard's time out and in" icon="clock" tone="success" @close="recording = null">
        <form id="guard-form" class="space-y-3" @submit.prevent="saveGuard">
            <p v-if="recording" class="text-sm text-text">{{ recording.control_number }}, {{ recording.employee }}. Filed for {{ recording.time_label }}.</p>
            <p class="rounded-md bg-surface-muted px-3 py-2 text-xs text-text-muted">Copy the time out and time in the Security Guard on Duty wrote on the signed slip. These are what the DTR uses: a personal pass slip is deducted from them (the lunch hour excepted), and official business is credited from them. Saving verifies the slip.</p>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <InputLabel for="guard-out" required>Time out</InputLabel>
                    <input id="guard-out" v-model="guard.actual_time_out" type="time" required class="form-control mt-1 block w-full px-3 py-2" />
                    <InputError :message="guard.errors.actual_time_out" />
                </div>
                <div>
                    <InputLabel for="guard-in" required>Time in</InputLabel>
                    <input id="guard-in" v-model="guard.actual_time_in" type="time" required class="form-control mt-1 block w-full px-3 py-2" />
                    <InputError :message="guard.errors.actual_time_in" />
                </div>
            </div>
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="recording = null">Cancel</Button>
            <Button type="submit" form="guard-form" variant="success" :loading="guard.processing">Save and verify</Button>
        </template>
    </Modal>
</template>
