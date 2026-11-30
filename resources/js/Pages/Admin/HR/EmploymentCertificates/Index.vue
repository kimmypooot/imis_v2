<script setup>
import UploadProgress from '../../../../Components/Forms/UploadProgress.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Tabs from '@cscro8/ui/Components/UI/Tabs.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import PasswordInput from '@cscro8/ui/Components/Forms/PasswordInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import Combobox from '../../../../Components/Forms/Combobox.vue';
import PesoInput from '../../../../Components/Forms/PesoInput.vue';
import EmploymentCertificateSheet from '../../../../Components/HR/EmploymentCertificateSheet.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatCalendarDate } from '../../../../Utils/datetime';
import { formatPeso } from '../../../../Utils/money';

defineOptions({ layout: AdminLayout });

/**
 * Certificates of Employment with the annual gross compensation. HRD
 * issues one from what IMIS fills in (plantilla, salary schedule and the
 * compensation items), can drop or change a row for that person, prints it
 * on the letterhead, has it signed (by hand, with PNPKI, or in IMIS with
 * the signatory's e-signature) and files the signed copy in the 201 File.
 * HRD also keeps the compensation items here. Totals are worked out again
 * by the server.
 */
const props = defineProps({
    tab: { type: String, required: true },
    filters: { type: Object, required: true },
    years: { type: Array, required: true },
    certificates: { type: Array, required: true },
    employees: { type: Array, required: true },
    draft: { type: Object, default: null },
    draftError: { type: String, default: null },
    signatories: { type: Array, required: true },
    noSignatoryReason: { type: String, default: null },
    items: { type: Array, required: true },
    bases: { type: Array, required: true },
    hasSignature: { type: Boolean, required: true },
    today: { type: String, required: true },
});

const BASE = '/admin/hr/employment-certificates';
const visit = (query) => router.get(BASE, query, { preserveScroll: true });
const currentTab = computed({
    get: () => props.tab,
    set: (key) => visit({ tab: key }),
});
const tabs = [
    { key: 'certificates', label: 'Certificates', icon: 'documentText' },
    { key: 'issue', label: 'Issue a certificate', icon: 'plus' },
    { key: 'items', label: 'Compensation items', icon: 'database' },
];

const printUrl = (ids) => `${BASE}/print?${ids.map((id) => `ids[]=${id}`).join('&')}`;
const openPrint = (ids) => window.open(printUrl(ids), '_blank', 'noopener');

// ── The register ─────────────────────────────────────────────────────
const selected = ref([]);
const columns = [
    { key: 'name', label: 'Employee' },
    { key: 'control_number', label: 'No.' },
    { key: 'issue_date', label: 'Issued' },
    { key: 'annual_total', label: 'Annual gross', align: 'right' },
    { key: 'state', label: 'Status', value: (row) => (row.filed ? 'In the 201 File' : row.signed ? 'E-signed' : 'For signing') },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '10rem' },
];
const stateOf = (row) => (row.filed ? { status: 'active', label: 'In the 201 File' } : row.signed ? { status: 'info', label: 'E-signed' } : { status: 'warning', label: 'For signing' });

const destroy = async (row) => {
    if (await confirm({ title: `Delete certificate ${row.control_number}?`, text: `The certificate of ${row.name} is removed. You can issue a new one.`, tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`${BASE}/${row.id}`, { preserveScroll: true });
    }
};

// Signing with the e-signature (the signatory only).
const signing = ref(null);
const signForm = useForm({ password: '' });
const startSigning = (row) => {
    signForm.reset();
    signForm.clearErrors();
    signing.value = row;
};
const submitSign = () => signForm.post(`${BASE}/${signing.value.id}/sign`, { preserveScroll: true, onSuccess: () => (signing.value = null) });

// One signed copy into the 201 File.
const filing = ref(null);
const fileForm = useForm({ file: null });
const startFiling = (row) => {
    fileForm.reset();
    fileForm.clearErrors();
    filing.value = row;
};
const submitFile = () => fileForm.post(`${BASE}/${filing.value.id}/file`, { preserveScroll: true, forceFormData: true, onSuccess: () => (filing.value = null) });

// ── Issuing ──────────────────────────────────────────────────────────
const pickEmployee = (id) => visit({ tab: 'issue', employee: id ?? '' });
const signatoryOptions = computed(() => props.signatories.map((option) => ({ value: option.value, label: option.label })));
const honorificOptions = computed(() => {
    const list = ['Mr.', 'Ms.', 'Atty.', 'Dr.', 'Engr.', 'Arch.', 'Prof.'];
    const current = props.draft?.honorific;

    return [{ value: '', label: '(none)' }, ...(current && !list.includes(current) ? [current] : []), ...list].map((value) => (typeof value === 'string' ? { value, label: value } : value));
});
const sexOptions = [
    { value: 'male', label: 'his / him' },
    { value: 'female', label: 'her / her' },
    { value: '', label: 'his/her (not recorded)' },
];

// What the form starts from: the server's draft for the chosen employee.
const initialIssue = () => {
    const draft = props.draft;
    const first = props.signatories[0] ?? null;

    return {
        employee_id: draft?.employee_id ?? null,
        issue_date: props.today,
        service_since: draft?.service_since ?? '',
        honorific: draft?.honorific ?? '',
        sex: draft?.sex ?? '',
        purpose: draft?.purpose ?? '',
        signatory_user_id: first?.value ?? null,
        signatory_position: first?.position ?? '',
        // A monthly row keeps its monthly box even when it is cleared.
        rows: (draft?.rows ?? []).map((row) => ({ ...row, monthlyRow: row.monthly !== null, include: true })),
    };
};
const issueForm = useForm(initialIssue());
const resetIssue = () => {
    issueForm.defaults(initialIssue());
    issueForm.reset();
    issueForm.clearErrors();
};
watch(() => props.draft, resetIssue);

// The position line follows the chosen signatory (HRD can still change it).
watch(() => issueForm.signatory_user_id, (id) => {
    const option = props.signatories.find((entry) => entry.value === id);
    if (option) issueForm.signatory_position = option.position;
});

const annualOf = (row) => (row.monthlyRow ? Number(row.monthly || 0) * 12 : Number(row.annual || 0));
const issueTotal = computed(() => issueForm.rows.filter((row) => row.include).reduce((sum, row) => sum + annualOf(row), 0));
const addRow = () => issueForm.rows.push({ label: '', monthly: null, annual: 0, monthlyRow: false, include: true });
// Only ticked rows are sent, so the server's row numbers skip the unticked ones.
const rowError = (index) => {
    if (!issueForm.rows[index].include) return null;
    const sent = issueForm.rows.slice(0, index).filter((row) => row.include).length;

    return issueForm.errors[`rows.${sent}.label`] || issueForm.errors[`rows.${sent}.monthly`] || issueForm.errors[`rows.${sent}.annual`];
};

// What is sent, for the preview and for issuing alike: only the ticked rows.
const issuePayload = (data) => ({
    ...data,
    rows: data.rows.filter((row) => row.include).map((row) => ({ label: row.label, monthly: row.monthlyRow ? Number(row.monthly || 0) : null, annual: annualOf(row) })),
});

// Preview first: the server words the certificate exactly as it will print, without issuing it.
const preview = ref(null);
// False when the sheet can't fit on one page even at its tightest; issuing waits until rows are removed or combined.
const previewFits = ref(true);
const previewHttp = useHttp({});
const showPreview = async () => {
    issueForm.clearErrors();
    const response = await previewHttp.transform(() => issuePayload(issueForm.data())).post(`${BASE}/preview`);

    if (response?.certificate) {
        previewFits.value = true;
        preview.value = response.certificate;
    } else {
        issueForm.setError(previewHttp.errors);
    }
};

const submitIssue = () =>
    issueForm.transform(issuePayload).post(BASE, {
        preserveScroll: true,
        onSuccess: () => (preview.value = null),
        // A problem found on issuing (the details changed meanwhile) shows on the form.
        onError: () => (preview.value = null),
    });

// ── Compensation items ───────────────────────────────────────────────
const itemColumns = [
    { key: 'order', label: '', sortable: false, export: false, width: '4.5rem' },
    { key: 'name', label: 'Row', sortable: false },
    { key: 'basis_label', label: 'Worked out as', sortable: false },
    { key: 'value', label: 'Amount', align: 'right', sortable: false },
    { key: 'is_active', label: 'On certificates', sortable: false, value: (row) => (row.is_active ? 'Yes' : 'No') },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '6rem' },
];
const itemValue = (item) => {
    if (item.basis === 'salary_multiple') return `${Number(item.multiplier)} × monthly salary`;
    if (item.basis === 'monthly') return `${formatPeso(item.amount)} a month (${formatPeso(item.amount * 12)} a year)`;
    return `${formatPeso(item.amount)} a year`;
};

const editingItem = ref(null);
const itemForm = useForm({ name: '', basis: 'annual', amount: null, multiplier: 1, is_active: true });
const startItem = (item = null) => {
    itemForm.defaults({
        name: item?.name ?? '',
        basis: item?.basis ?? 'annual',
        amount: item?.amount ?? null,
        multiplier: item?.multiplier ?? 1,
        is_active: item?.is_active ?? true,
    });
    itemForm.reset();
    itemForm.clearErrors();
    editingItem.value = item ?? {};
};
const submitItem = () => {
    const options = { preserveScroll: true, onSuccess: () => (editingItem.value = null) };
    if (editingItem.value.id) itemForm.put(`/admin/hr/compensation-items/${editingItem.value.id}`, options);
    else itemForm.post('/admin/hr/compensation-items', options);
};
const moveItem = (item, direction) => router.post(`/admin/hr/compensation-items/${item.id}/move`, { direction }, { preserveScroll: true });
const destroyItem = async (item) => {
    if (await confirm({ title: `Delete ${item.name}?`, text: 'New certificates will leave it out. Certificates already issued keep it. To leave it out for now, turn it off instead.', tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/admin/hr/compensation-items/${item.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Certificates of Employment" />

    <PageHeader
        title="Certificates of Employment"
        description="Issue certificates of employment with the annual gross compensation, print them for signing, then file the signed copies in each employee's 201 File."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Certificates of Employment' }]"
    />

    <Tabs v-model="currentTab" :tabs="tabs">
        <!-- The register -->
        <template #certificates>
            <Card title="Certificates" icon="documentText" description="Printing someone else's certificate is logged. Sign by hand, with PNPKI on the saved PDF, or with the signatory's e-signature.">
                <template #actions>
                    <select id="certificate-year" class="filter-control" :value="filters.year" aria-label="Year" @change="(event) => visit({ tab: 'certificates', year: event.target.value })">
                        <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                    </select>
                    <Button icon="plus" @click="currentTab = 'issue'">Issue a certificate</Button>
                </template>

                <DataTable
                    v-model:selected="selected"
                    :columns="columns"
                    :rows="certificates"
                    selectable
                    caption="Certificates of Employment"
                    :export-name="`imis-certificates-of-employment-${filters.year}`"
                    empty-text="No certificates issued this year yet."
                >
                    <template #bulk="{ selected: ids }">
                        <Button size="sm" icon="printer" @click="openPrint(ids)">Print</Button>
                    </template>
                    <template #cell-name="{ row }"><PersonCell :name="row.name" :photo-url="row.photo_url" :subtitle="row.position" /></template>
                    <template #cell-control_number="{ row }"><span class="whitespace-nowrap font-mono text-xs">{{ row.control_number }}</span></template>
                    <template #cell-issue_date="{ row }"><span class="whitespace-nowrap">{{ formatCalendarDate(row.issue_date) }}</span></template>
                    <template #cell-annual_total="{ row }"><span class="whitespace-nowrap">{{ formatPeso(row.annual_total) }}</span></template>
                    <template #cell-state="{ row }">
                        <StatusBadge :status="stateOf(row).status" :label="stateOf(row).label" />
                        <p class="mt-0.5 text-xs text-text-muted">{{ row.signatory_name }}</p>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex justify-center gap-1">
                            <ActionButton icon="printer" tone="neutral" :label="`Print certificate ${row.control_number} of ${row.name}`" :href="printUrl([row.id])" external />
                            <ActionButton v-if="row.can_sign" icon="pencil" tone="primary" :label="`Sign certificate ${row.control_number} with your e-signature`" @click="startSigning(row)" />
                            <template v-if="!row.filed">
                                <ActionButton icon="upload" tone="primary" :label="`File the signed certificate of ${row.name}`" @click="startFiling(row)" />
                                <ActionButton icon="trash" tone="danger" :label="`Delete certificate ${row.control_number}`" @click="destroy(row)" />
                            </template>
                            <ActionButton v-else icon="eye" tone="neutral" :label="`Open the 201 File of ${row.name}`" :href="`/admin/hr/employees/${row.employee_id}/documents`" />
                        </div>
                    </template>
                </DataTable>
            </Card>
        </template>

        <!-- Issuing one -->
        <template #issue>
            <Card title="Issue a certificate" icon="plus" description="Pick the employee. IMIS fills in their position, status, salary and the compensation rows; check them before issuing.">
                <div class="max-w-xl">
                    <Combobox id="issue-employee" :model-value="draft?.employee_id ?? null" label="Employee" :options="employees" placeholder="Type a name or position" @update:model-value="pickEmployee" />
                </div>
                <p v-if="draftError" class="mt-4 rounded-md border border-warning-border bg-warning-bg px-4 py-3 text-sm text-text">{{ draftError }}</p>
            </Card>

            <form v-if="draft" class="mt-6 grid gap-6" @submit.prevent="showPreview">
                <Card title="Certificate" icon="documentText">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <InputLabel for="issue-honorific">Title</InputLabel>
                            <Select id="issue-honorific" v-model="issueForm.honorific" class="mt-1 block w-full" :options="honorificOptions" />
                        </div>
                        <div>
                            <InputLabel for="issue-sex">Pronoun</InputLabel>
                            <Select id="issue-sex" v-model="issueForm.sex" class="mt-1 block w-full" :options="sexOptions" />
                        </div>
                        <TextInput id="issue-since" v-model="issueForm.service_since" type="date" label="Employee of this office since" required :error="issueForm.errors.service_since" />
                        <TextInput id="issue-date" v-model="issueForm.issue_date" type="date" label="Date issued" required :error="issueForm.errors.issue_date" />
                    </div>

                    <p class="mt-4 text-sm text-text">
                        <strong>{{ [issueForm.honorific, draft.addressee].filter(Boolean).join(' ').toUpperCase() }}</strong>
                        is an employee of this Regional Office since <strong>{{ issueForm.service_since ? formatCalendarDate(issueForm.service_since) : '…' }}</strong>,
                        and is presently holding the position of {{ draft.position_title }} under {{ draft.employment_status.toLowerCase() }} status with Salary Grade {{ draft.salary_grade }} Step {{ draft.step }}.
                    </p>

                    <div class="mt-4">
                        <TextInput id="issue-purpose" v-model="issueForm.purpose" label="Purpose" required :error="issueForm.errors.purpose" />
                        <p class="mt-1 text-xs text-text-muted">Reads: “This certification is issued upon the request of {{ [issueForm.honorific, draft.surname].filter(Boolean).join(' ') }} {{ issueForm.purpose }}.”</p>
                    </div>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="issue-signatory">Signatory</InputLabel>
                            <Select v-if="signatoryOptions.length" id="issue-signatory" v-model="issueForm.signatory_user_id" class="mt-1 block w-full" :options="signatoryOptions" />
                            <p v-else class="mt-1 rounded-md border border-warning-border bg-warning-bg px-3 py-2 text-sm text-text">
                                {{ noSignatoryReason }}
                                <Link href="/admin/hr/plantilla" class="font-medium text-link hover:underline">Open the Plantilla</Link>
                            </p>
                            <p v-if="signatories[0]?.position === 'Director IV'" class="mt-1 text-xs text-text-muted">
                                This is the head of HRD's own certificate, so the Director IV signs it.
                            </p>
                            <InputError :message="issueForm.errors.signatory_user_id" />
                        </div>
                        <TextInput id="issue-signatory-position" v-model="issueForm.signatory_position" label="Signatory's position, as printed" required :error="issueForm.errors.signatory_position" />
                    </div>
                </Card>

                <Card title="Annual gross compensation" icon="database" description="Untick a row this employee doesn't receive, or change an amount for this certificate only. A monthly amount is counted twelve times.">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-border text-left text-xs uppercase tracking-wide text-text-muted">
                                    <th class="w-10 py-2"><span class="sr-only">Include</span></th>
                                    <th class="py-2">Row</th>
                                    <th class="w-40 py-2 text-right">Monthly</th>
                                    <th class="w-40 py-2 text-right">Annual</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in issueForm.rows" :key="index" class="border-b border-border" :class="{ 'opacity-50': !row.include }">
                                    <td class="py-1.5">
                                        <input :id="`row-include-${index}`" v-model="row.include" type="checkbox" class="rounded border-border" :aria-label="`Include ${row.label || 'this row'}`" />
                                    </td>
                                    <td class="py-1.5 pr-2">
                                        <input v-model="row.label" type="text" class="filter-control w-full" :aria-label="`Name of row ${index + 1}`" maxlength="150" />
                                        <InputError :message="rowError(index)" />
                                    </td>
                                    <td class="py-1.5 pr-2">
                                        <PesoInput v-if="row.monthlyRow" :id="`row-monthly-${index}`" v-model="row.monthly" :aria-label="`Monthly amount of ${row.label}`" />
                                    </td>
                                    <td class="py-1.5 text-right">
                                        <span v-if="row.monthlyRow" class="whitespace-nowrap px-2">{{ formatPeso(annualOf(row)) }}</span>
                                        <PesoInput v-else :id="`row-annual-${index}`" v-model="row.annual" :aria-label="`Annual amount of ${row.label}`" />
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="font-semibold">
                                    <td></td>
                                    <td class="py-2">Annual Gross Compensation</td>
                                    <td></td>
                                    <td class="whitespace-nowrap py-2 pr-2 text-right">{{ formatPeso(issueTotal) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <InputError :message="issueForm.errors.rows" />
                    <div class="mt-3">
                        <Button variant="secondary" size="sm" icon="plus" @click="addRow">Add a row for this certificate</Button>
                    </div>
                </Card>

                <div class="flex gap-2">
                    <Button type="submit" icon="eye" :loading="previewHttp.processing" :disabled="!signatoryOptions.length">Preview</Button>
                    <Button variant="ghost" @click="resetIssue">Start over</Button>
                </div>
            </form>
        </template>

        <!-- Compensation items -->
        <template #items>
            <Card title="Compensation items" icon="database" description="The rows below the basic salary, in the order they print. Changing them never changes a certificate already issued.">
                <template #actions>
                    <Button icon="plus" @click="startItem()">Add a row</Button>
                </template>

                <DataTable :columns="itemColumns" :rows="items" caption="Compensation items" export-name="imis-compensation-items" :default-page-size="100" empty-text="No rows yet: certificates show only the basic salary.">
                    <template #cell-order="{ row }">
                        <div class="flex gap-0.5">
                            <ActionButton icon="chevronUp" tone="neutral" :label="`Move ${row.name} up`" :disabled="items[0]?.id === row.id" @click="moveItem(row, 'up')" />
                            <ActionButton icon="chevronDown" tone="neutral" :label="`Move ${row.name} down`" :disabled="items[items.length - 1]?.id === row.id" @click="moveItem(row, 'down')" />
                        </div>
                    </template>
                    <template #cell-value="{ row }"><span class="whitespace-nowrap">{{ itemValue(row) }}</span></template>
                    <template #cell-is_active="{ row }">
                        <StatusBadge :status="row.is_active ? 'active' : 'warning'" :label="row.is_active ? 'Yes' : 'Off'" />
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex justify-center gap-1">
                            <ActionButton icon="pencil" tone="primary" :label="`Edit ${row.name}`" @click="startItem(row)" />
                            <ActionButton icon="trash" tone="danger" :label="`Delete ${row.name}`" @click="destroyItem(row)" />
                        </div>
                    </template>
                </DataTable>
            </Card>
        </template>
    </Tabs>

    <!-- The certificate as it will print, before it is issued -->
    <Modal :open="preview !== null" size="xl" title="Preview the certificate" icon="eye" @close="preview = null">
        <template v-if="preview">
            <p v-if="!previewFits" class="mb-4 rounded-md border border-danger-border bg-danger-bg px-4 py-3 text-sm text-danger-fg" role="alert">
                Too many rows to fit on one page: the signatory would run into the letterhead's footer. Go back to the form and remove or combine some rows.
            </p>
            <p v-else class="mb-4 text-sm text-text-muted">This is how the certificate will print. Check it, then issue it; it gets its number when issued. To change something, go back to the form.</p>
            <div class="overflow-x-auto rounded-md bg-surface-muted p-4">
                <EmploymentCertificateSheet :certificate="preview" @fit="(value) => (previewFits = value)" />
            </div>
        </template>
        <template #footer>
            <Button variant="ghost" icon="arrowLeft" @click="preview = null">Back to the form</Button>
            <Button icon="check" :loading="issueForm.processing" :disabled="!previewFits" @click="submitIssue">Issue the certificate</Button>
        </template>
    </Modal>

    <!-- A compensation item -->
    <Modal :open="editingItem !== null" :title="editingItem?.id ? 'Edit the row' : 'Add a row'" icon="database" @close="editingItem = null">
        <form v-if="editingItem" id="item-form" class="grid gap-4" @submit.prevent="submitItem">
            <TextInput id="item-name" v-model="itemForm.name" label="Name, as printed" required :error="itemForm.errors.name" />
            <div>
                <InputLabel for="item-basis">Worked out as</InputLabel>
                <Select id="item-basis" v-model="itemForm.basis" class="mt-1 block w-full" :options="bases" />
                <InputError :message="itemForm.errors.basis" />
            </div>
            <TextInput
                v-if="itemForm.basis === 'salary_multiple'"
                id="item-multiplier"
                v-model="itemForm.multiplier"
                type="number"
                :min="0.01"
                :step="0.01"
                label="Times the monthly basic salary"
                required
                :error="itemForm.errors.multiplier"
            />
            <div v-else>
                <InputLabel for="item-amount">{{ itemForm.basis === 'monthly' ? 'Amount a month' : 'Amount a year' }}</InputLabel>
                <PesoInput id="item-amount" v-model="itemForm.amount" class="mt-1" required :invalid="!!itemForm.errors.amount" />
                <p v-if="itemForm.basis === 'monthly' && itemForm.amount" class="mt-1 text-xs text-text-muted">{{ formatPeso(itemForm.amount * 12) }} a year</p>
                <InputError :message="itemForm.errors.amount" />
            </div>
            <Switch id="item-active" v-model="itemForm.is_active" label="On new certificates" description="Turn it off to leave it out for now without deleting it." />
        </form>
        <template #footer>
            <Button variant="ghost" @click="editingItem = null">Cancel</Button>
            <Button type="submit" form="item-form" :loading="itemForm.processing">Save</Button>
        </template>
    </Modal>

    <!-- Signing with the e-signature -->
    <Modal :open="signing !== null" title="Sign with your e-signature" icon="pencil" @close="signing = null">
        <form v-if="signing" id="sign-form" class="grid gap-3" @submit.prevent="submitSign">
            <template v-if="hasSignature">
                <p class="text-sm text-text">
                    Your saved e-signature goes on certificate <strong>{{ signing.control_number }}</strong> of <strong>{{ signing.name }}</strong>.
                    This is optional: you can also sign the printed copy by hand, or the saved PDF with PNPKI.
                </p>
                <PasswordInput id="sign-password" v-model="signForm.password" label="Your password" icon="key" autocomplete="current-password" required :error="signForm.errors.password || signForm.errors.certificate" />
            </template>
            <p v-else class="text-sm text-text">
                You have no saved e-signature yet. Draw or upload it under
                <Link href="/my/employee-record" class="font-medium text-link hover:underline">My Employee Record</Link> first.
            </p>
        </form>
        <template #footer>
            <Button variant="ghost" @click="signing = null">Cancel</Button>
            <Button v-if="hasSignature" type="submit" form="sign-form" icon="check" :loading="signForm.processing">Sign</Button>
        </template>
    </Modal>

    <!-- One signed copy -->
    <Modal :open="filing !== null" title="File the signed copy" icon="upload" @close="filing = null">
        <form v-if="filing" id="file-form" class="grid gap-3" @submit.prevent="submitFile">
            <p class="text-sm text-text">The signed certificate of <strong>{{ filing.name }}</strong> goes to their 201 File, where they can open it.</p>
            <div>
                <InputLabel for="file-input">Signed copy</InputLabel>
                <FileInput
                    id="file-input"
                    v-model="fileForm.file"
                    class="mt-1"
                    accept="application/pdf,image/jpeg,image/png"
                    required
                    :max-size-mb="10"
                    :invalid="!!fileForm.errors.file"
                    hint="PDF, JPG or PNG, up to 10 MB. Stored privately."
                />
                <InputError :message="fileForm.errors.file" />
            </div>
        </form>
        <template #footer>
            <UploadProgress :form="fileForm" class="mr-auto" />
            <Button variant="ghost" @click="filing = null">Cancel</Button>
            <Button type="submit" form="file-form" icon="upload" :loading="fileForm.processing" :disabled="!fileForm.file">File in the 201 File</Button>
        </template>
    </Modal>
</template>
