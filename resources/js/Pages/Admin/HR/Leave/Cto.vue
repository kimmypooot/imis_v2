<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import Combobox from '../../../../Components/Forms/Combobox.vue';
import { formatCalendarDate } from '../../../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * Compensatory Time Off, all in one place: HRD encode the hours from many
 * signed Certificates of Compensatory Overtime Credits at once. The paper
 * stays with HRD; the hours go on each person's leave card (8 hours = 1
 * day) and lapse after the valid-until date. A certificate entered by
 * mistake is voided on the person's leave page.
 */
const props = defineProps({
    employees: { type: Array, required: true },
    certificates: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const blankRow = () => ({ employee_id: null, hours: '', minutes: 0, remarks: '' });
const form = useForm({ issued_on: new Date().toISOString().slice(0, 10), valid_until: '', rows: [blankRow()] });

// Employee is a fixed, compact column; hours and minutes are narrow; remarks take the rest; the last column holds the remove button.
const rowGrid = 'gap-2 sm:grid-cols-[minmax(0,26rem)_5.5rem_5.5rem_minmax(0,1fr)_2.5rem] sm:items-start';
const addRow = () => form.rows.push(blankRow());
const removeRow = (index) => form.rows.length > 1 && form.rows.splice(index, 1);
const used = computed(() => new Set(form.rows.map((row) => row.employee_id).filter(Boolean)));
const optionsFor = (row) => props.employees.filter((employee) => employee.value === row.employee_id || !used.value.has(employee.value));
const total = computed(() => form.rows.reduce((sum, row) => sum + (Number(row.hours) || 0) * 60 + (Number(row.minutes) || 0), 0));
const totalLabel = computed(() => `${Math.floor(total.value / 60)} hrs ${total.value % 60} mins`);

const submit = () => form.post('/admin/hr/leave/cto', {
    preserveScroll: true,
    onSuccess: () => form.reset('rows', 'valid_until'),
});

// Show everything, what can still be used, or what has ended.
const show = ref('all');
const listed = computed(() => props.certificates.filter((row) => show.value === 'all'
    || (show.value === 'valid' ? row.status === 'valid' : ['used', 'expired', 'lapsed', 'voided'].includes(row.status))));

// A certificate entered by mistake comes off the card (the entry is reversed, not deleted).
const voiding = ref(null);
const voidForm = useForm({ reason: '' });
const openVoid = (row) => {
    voidForm.reset();
    voidForm.clearErrors();
    voiding.value = row;
};
const submitVoid = () => voidForm.post(`/admin/hr/employees/${voiding.value.employee_id}/leave/cto/${voiding.value.id}/void`, { preserveScroll: true, onSuccess: () => (voiding.value = null) });

const tones = { valid: 'active', used: 'draft', expired: 'expired', lapsed: 'expired', voided: 'draft' };
const labels = { valid: 'Valid', used: 'Used up', expired: 'Expired', lapsed: 'Lapsed', voided: 'Voided' };
const columns = [
    { key: 'name', label: 'Employee' },
    { key: 'issued_on', label: 'Issued' },
    { key: 'valid_until', label: 'Valid until' },
    { key: 'credited', label: 'Credited', align: 'right' },
    { key: 'remaining', label: 'Left', align: 'right', value: (row) => (['valid', 'expired'].includes(row.status) ? row.remaining : '') },
    { key: 'status', label: 'Status', value: (row) => labels[row.status] },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center' },
];
</script>

<template>
    <Head title="CTO Credits" />

    <PageHeader title="CTO Credits" :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'CTO Credits' }]" />

    <div class="space-y-3">
        <Card v-if="canManage" title="Encode credits" icon="clock" description="From the signed Certificates of Compensatory Overtime Credits kept by HRD. Certificates issued and valid on the same dates go together; 8 hours is 1 day on the leave card.">
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid max-w-xl gap-4 sm:grid-cols-2">
                    <TextInput id="cto-issued" v-model="form.issued_on" type="date" label="Date issued" required :error="form.errors.issued_on" />
                    <TextInput id="cto-valid" v-model="form.valid_until" type="date" label="Valid until" required :error="form.errors.valid_until" />
                </div>

                <div class="space-y-2">
                    <!-- One header row for the columns; the rows below carry no labels of their own, so they line up. -->
                    <div :class="rowGrid" class="hidden text-xs font-medium text-text-muted sm:grid" aria-hidden="true">
                        <span>Employee</span>
                        <span>Hours</span>
                        <span>Minutes</span>
                        <span>Remarks (optional)</span>
                        <span></span>
                    </div>
                    <div v-for="(row, index) in form.rows" :key="index" :class="rowGrid" class="grid">
                        <!-- mt-1: the text inputs sit under an (empty) label's 4px gap; the dropdown has none. -->
                        <div class="mt-1">
                            <Combobox :id="`cto-employee-${index}`" v-model="row.employee_id" :options="optionsFor(row)" placeholder="Type a name or position" :invalid="!!form.errors[`rows.${index}.employee_id`]" />
                            <InputError :message="form.errors[`rows.${index}.employee_id`]" />
                        </div>
                        <TextInput :id="`cto-hours-${index}`" v-model="row.hours" type="number" placeholder="Hours" :aria-label="`Hours, row ${index + 1}`" :error="form.errors[`rows.${index}.hours`]" />
                        <TextInput :id="`cto-minutes-${index}`" v-model="row.minutes" type="number" placeholder="Minutes" :aria-label="`Minutes, row ${index + 1}`" :error="form.errors[`rows.${index}.minutes`]" />
                        <TextInput :id="`cto-remarks-${index}`" v-model="row.remarks" placeholder="Remarks" :aria-label="`Remarks, row ${index + 1}`" />
                        <div class="mt-1 flex h-10 items-center sm:justify-center">
                            <ActionButton icon="trash" tone="danger" :label="`Remove row ${index + 1}`" :disabled="form.rows.length === 1" @click="removeRow(index)" />
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Button type="button" variant="secondary" @click="addRow"><Icon name="plus" size="sm" />Add a person</Button>
                    <div class="flex items-center gap-4">
                        <span class="text-sm text-text-muted">{{ form.rows.length }} {{ form.rows.length === 1 ? 'person' : 'people' }}, {{ totalLabel }}</span>
                        <Button type="submit" variant="success" :loading="form.processing" icon="check">Credit the hours</Button>
                    </div>
                </div>
            </form>
        </Card>

        <Card title="Certificates on file" icon="clipboard" description="Every certificate entered, newest first. Void one that was entered by mistake; its credits come off the leave card.">
            <template #actions>
                <label class="sr-only" for="cto-show">Show</label>
                <select id="cto-show" v-model="show" class="filter-control">
                    <option value="all">All certificates</option>
                    <option value="valid">Still valid</option>
                    <option value="ended">Used up, expired or voided</option>
                </select>
            </template>
            <DataTable :columns="columns" :rows="listed" row-key="id" caption="Compensatory time off certificates" export-name="imis-cto-credits" empty-text="No certificates entered yet.">
                <template #cell-name="{ row }">
                    <PersonCell :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/employees/${row.employee_id}/leave`" :subtitle="row.office" />
                </template>
                <template #cell-issued_on="{ row }"><span class="whitespace-nowrap">{{ formatCalendarDate(row.issued_on) }}</span></template>
                <template #cell-valid_until="{ row }"><span class="whitespace-nowrap">{{ formatCalendarDate(row.valid_until) }}</span></template>
                <template #cell-credited="{ row }"><span class="tabular-nums">{{ row.credited }}</span></template>
                <template #cell-remaining="{ row }">
                    <span v-if="['valid', 'expired'].includes(row.status)" class="tabular-nums">{{ row.remaining }}</span>
                    <span v-else-if="row.status === 'lapsed'" class="text-xs text-text-muted">{{ row.lapsed_days }} day(s) lapsed</span>
                </template>
                <template #cell-status="{ row }"><StatusBadge :status="tones[row.status]" :label="labels[row.status]" /></template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-center gap-1">
                        <ActionButton icon="eye" :label="`Open the leave card of ${row.name}`" :href="`/admin/hr/employees/${row.employee_id}/leave`" />
                        <ActionButton v-if="canManage && ['valid', 'used', 'expired'].includes(row.status)" icon="trash" tone="danger" :label="`Void the certificate of ${row.name}`" @click="openVoid(row)" />
                    </div>
                </template>
            </DataTable>
        </Card>
    </div>

    <Modal :open="voiding !== null" title="Void this certificate?" tone="danger" @close="voiding = null">
        <form id="cto-void-form" class="space-y-3" @submit.prevent="submitVoid">
            <p v-if="voiding" class="text-sm text-text">{{ voiding.name }}: {{ voiding.credited }}, issued {{ formatCalendarDate(voiding.issued_on) }}. Its credits come off the leave card (the entry is reversed, not deleted). Not possible once some of it has been used.</p>
            <TextInput id="cto-void-reason" v-model="voidForm.reason" label="Reason" required :error="voidForm.errors.reason" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="voiding = null">Cancel</Button>
            <Button type="submit" form="cto-void-form" variant="danger" :loading="voidForm.processing">Void the certificate</Button>
        </template>
    </Modal>
</template>
