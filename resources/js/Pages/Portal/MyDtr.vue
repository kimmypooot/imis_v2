<script setup>
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import DtrSheetTable from '../../Components/HR/DtrSheetTable.vue';
import DtrPrintChoice from '../../Components/HR/DtrPrintChoice.vue';
import Combobox from '../../Components/Forms/Combobox.vue';
import { formatDateTime } from '../../Utils/datetime';

defineOptions({ layout: PortalLayout });

/**
 * DTR self-service: your own monthly Daily Time Record from the biometric
 * punches, one sheet per office you served that month. Read-only: ask HRD
 * to correct a day (a missed punch, an event, travel). Once a sheet's last
 * day has passed you can sign it with your saved e-signature; the printed
 * form then carries your signature and a code anyone can validate.
 */
const props = defineProps({
    employee: { type: Object, default: null },
    month: { type: String, required: true },
    label: { type: String, required: true },
    sheets: { type: Array, required: true },
    hasRecord: { type: Boolean, required: true },
    hasSignature: { type: Boolean, default: false },
    // HR settings: off, the printed DTR carries a code and QR only and is signed by hand (COA requires wet signatures).
    esignatureAllowed: { type: Boolean, default: false },
    earliestEntry: { type: String, default: '' },
    // Months HRD already charged to leave credits: closed to your own entries.
    chargedMonths: { type: Array, default: () => [] },
    /** Who can verify a sheet: [{ value, label, description, group }]. */
    signatoryOptions: { type: Array, default: () => [] },
});

const changeMonth = (value) => value && router.get('/my/dtr', { month: value }, { preserveScroll: true });
const printUrl = (sheet) => `/my/dtr/print?from=${sheet.from}&to=${sheet.to}`;
// The sheet whose "Print CS Form 48" is open, to choose a single or double DTR.
const printing = ref(null);
const exportUrl = (sheet) => `/my/dtr/export?from=${sheet.from}&to=${sheet.to}`;
// The sheet whose "Export to Excel" is open, to choose the same single or double layout.
const exporting = ref(null);

const localToday = (() => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
})();
const finished = (sheet) => sheet.to < localToday;
// Printing and exporting give a final copy: they wait for the period to end and for unsaved entries to be saved or cancelled.
const lock = (sheet) => {
    if (!finished(sheet)) return `Generate your DTR to enable this. It opens once the period ends (${exportOpens(sheet, true)}).`;
    if (needsSigning(sheet)) return 'Generate your DTR to enable this. Generating records it with HRD.';
    if (editingFrom.value) return 'Save or cancel your changes to enable this, so the copy matches your DTR in IMIS.';

    return null;
};
const exportOpens = (sheet, lastDay = false) => {
    const day = new Date(`${sheet.to}T00:00:00`);
    if (!lastDay) day.setDate(day.getDate() + 1);

    return (lastDay ? 'after ' : '') + day.toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' });
};
const needsSigning = (sheet) => finished(sheet) && (!sheet.signature || sheet.signature.status !== 'valid');

// Who verifies a sheet (the name under "Office Head Name/Signature"): you pick, because supervisors are sometimes away at short notice.
const picking = ref(null);
const pickForm = useForm({ from: '', to: '', signatory_id: null });
const openPick = (sheet) => {
    picking.value = sheet;
    pickForm.clearErrors();
    pickForm.from = sheet.from;
    pickForm.to = sheet.to;
    pickForm.signatory_id = sheet.signatory?.chosen ? sheet.signatory.id : null;
};
const savePick = () => pickForm.post('/my/dtr/signatory', { preserveScroll: true, onSuccess: () => (picking.value = null) });

const signing = ref(null);
const form = useForm({ from: '', to: '', certify: false, use_signature: true });
const openSign = (sheet) => {
    signing.value = sheet;
    form.reset();
    form.clearErrors();
    form.from = sheet.from;
    form.to = sheet.to;
    form.use_signature = props.hasSignature;
};
// Entering your own times: edit the rows, then certify them as true and correct before they are saved.
const editingFrom = ref(null);
const drafts = reactive({});
const base = {};
const confirming = ref(false);
const adjustForm = useForm({ entries: [], certify: false });

// While editing, the worked hours (and late and undertime) of each changed day, worked out by the server
// with the same rules as the DTR, shortly after the times stop changing.
const previews = ref({});
let previewTimer = null;
let previewRun = 0;
const xsrfToken = () => decodeURIComponent(document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
// The hours worked, or null when the box is empty.
const hoursOf = (value) => (value === '' || value == null ? null : Number(value));
const loadPreviews = async () => {
    const entries = Object.keys(drafts)
        .filter((date) => ['in', 'out', 'hours'].some((field) => drafts[date][field] !== base[date][field]))
        .map((date) => ({ date, time_in: drafts[date].in || null, time_out: drafts[date].out || null, hours: hoursOf(drafts[date].hours) }));
    if (!entries.length) {
        previews.value = {};
        return;
    }

    const run = ++previewRun;
    try {
        const response = await fetch('/my/dtr/preview', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ entries }),
        });
        if (response.ok && run === previewRun) previews.value = (await response.json()).days;
    } catch {
        // The figures simply stay as they were; saving does not depend on them.
    }
};
watch(
    () => Object.values(drafts).map((draft) => `${draft.in}|${draft.out}|${draft.hours}`).join(','),
    () => {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(loadPreviews, 250);
    },
);
onBeforeUnmount(() => window.clearTimeout(previewTimer));

const canEnter = (row) => row.date <= localToday && !props.chargedMonths.includes(row.date.slice(0, 7)) && (!props.earliestEntry || row.date >= props.earliestEntry) && !(row.adjustment && !row.adjustment.by_employee);
const startEdit = (sheet) => {
    Object.keys(drafts).forEach((key) => delete drafts[key]);
    for (const row of sheet.rows) {
        if (canEnter(row)) {
            base[row.date] = { in: row.in ?? '', out: row.out ?? '', hours: row.adjustment?.by_employee ? (row.adjustment.hours ?? '') : '', remark: row.adjustment?.by_employee ? row.adjustment.remark : '' };
            drafts[row.date] = { ...base[row.date] };
        }
    }
    adjustForm.reset();
    adjustForm.clearErrors();
    editingFrom.value = sheet.from;
};
const stopEdit = () => {
    editingFrom.value = null;
    confirming.value = false;
    previews.value = {};
};
const hadEntry = (sheet, date) => !!sheet.rows.find((row) => row.date === date)?.adjustment?.by_employee;
const changes = computed(() => {
    const sheet = props.sheets.find((item) => item.from === editingFrom.value);
    if (!sheet) return [];

    return Object.keys(drafts)
        .filter((date) => ['in', 'out', 'hours', 'remark'].some((field) => drafts[date][field] !== base[date][field]))
        // Clearing the times and hours on a day with no entry of yours changes nothing.
        .filter((date) => drafts[date].in || drafts[date].out || hoursOf(drafts[date].hours) || hadEntry(sheet, date))
        .map((date) => ({ date, time_in: drafts[date].in || null, time_out: drafts[date].out || null, hours: hoursOf(drafts[date].hours), remark: drafts[date].remark }))
        .sort((a, b) => a.date.localeCompare(b.date));
});
// Days with a reason typed but no time in or out: they are not saved, so say so instead of leaving Save disabled without a word.
const reasonOnly = computed(() =>
    Object.keys(drafts)
        .filter((date) => drafts[date].remark !== base[date].remark && !drafts[date].in && !drafts[date].out && !hoursOf(drafts[date].hours) && !hadEntry(props.sheets.find((item) => item.from === editingFrom.value), date))
        .sort(),
);
const saveHint = computed(() => {
    if (changes.value.length) return '';
    if (reasonOnly.value.length) return `Add the time in and time out, or the hours worked, for ${reasonOnly.value.map(dayLabel).join(', ')}: a reason alone isn't saved.`;

    return 'Enter a time in and time out, or the hours worked, for a day first. A time counts once the hour, minutes and AM/PM are all filled in.';
});
const askToConfirm = () => {
    adjustForm.certify = false;
    adjustForm.clearErrors();
    confirming.value = true;
};
const saveEntries = () => {
    adjustForm.entries = changes.value;
    adjustForm.post('/my/dtr/adjustments', { preserveScroll: true, onSuccess: stopEdit });
};
const entryLabel = (item) => {
    if (item.hours) return `${item.hours} ${item.hours === 1 ? 'hour' : 'hours'} worked`;

    return item.time_in || item.time_out ? `${clockLabel(item.time_in)} to ${clockLabel(item.time_out)}` : 'Take back my entry';
};
const clockLabel = (value) => {
    if (!value) return '—';
    const [h, m] = value.split(':').map(Number);

    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
const dayLabel = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', weekday: 'short' });

// A second prompt before generating: it is recorded with HRD and not altered afterwards.
const confirmingGenerate = ref(false);
const submit = () =>
    form.post('/my/dtr/sign', {
        preserveScroll: true,
        onSuccess: () => (signing.value = null),
        onFinish: () => (confirmingGenerate.value = false),
    });
</script>

<template>
    <Head title="My DTR" />

    <PageHeader title="My Daily Time Record" :description="label" :breadcrumbs="[{ label: 'Home', href: '/' }, { label: 'My DTR' }]">
        <template v-if="hasRecord" #actions>
            <label class="flex items-center gap-2 text-sm text-text">
                Month
                <DatePicker :model-value="month" @update:model-value="changeMonth" type="month" aria-label="Month" class="w-44" />
            </label>
        </template>
    </PageHeader>

    <Card v-if="!hasRecord">
        <EmptyState icon="clock" title="No employee record yet" description="Your Daily Time Record appears here once HR has set up your employee record and matched your biometric ID." />
    </Card>

    <div v-else class="space-y-3">
        <Card v-for="sheet in sheets" :key="sheet.from" :title="`${sheet.period}${sheet.unit ? ` · ${sheet.unit}` : ''}`" icon="clock">
            <template #actions>
                <template v-if="editingFrom === sheet.from">
                    <Button variant="secondary" icon="close" @click="stopEdit">Cancel</Button>
                    <Tooltip v-if="!changes.length" :label="saveHint">
                        <Button icon="check" disabled>Save changes</Button>
                    </Tooltip>
                    <Button v-else icon="check" @click="askToConfirm">Save {{ changes.length }} {{ changes.length === 1 ? 'change' : 'changes' }}</Button>
                </template>
                <Button v-else-if="!editingFrom && !sheet.signature" variant="secondary" icon="pencil" @click="startEdit(sheet)">Edit my entries</Button>
                <Button v-if="needsSigning(sheet) && !editingFrom" variant="success" icon="pencil" @click="openSign(sheet)">{{ sheet.signature ? 'Generate again' : 'Generate DTR' }}</Button>
                <Tooltip v-if="lock(sheet)" :label="lock(sheet)">
                    <Button variant="secondary" icon="printer" disabled>Print CS Form 48</Button>
                </Tooltip>
                <Button v-else variant="secondary" icon="printer" @click="printing = sheet">Print CS Form 48</Button>
                <Tooltip v-if="lock(sheet)" :label="lock(sheet)">
                    <Button variant="secondary" icon="download" disabled>Export to Excel</Button>
                </Tooltip>
                <Button v-else variant="secondary" icon="download" @click="exporting = sheet">Export to Excel</Button>
            </template>
            <p v-if="!finished(sheet)" class="mb-3 text-sm text-text-muted">
                Print and Export to Excel open on {{ exportOpens(sheet) }}, once this period has ended. Fix any wrong time here first, so the copy you get is final.
            </p>
            <p class="mb-3 text-sm text-text-muted">
                Work schedule: <span class="text-text">{{ sheet.schedule ?? 'Not assigned yet' }}</span>
            </p>
            <p class="mb-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-text-muted">
                <span>Verified by:</span>
                <template v-if="sheet.signatory">
                    <span class="font-medium text-text">{{ sheet.signatory.name }}</span>
                    <span v-if="sheet.signatory.position">({{ sheet.signatory.position }})</span>
                    <span v-if="!sheet.signatory.chosen">· the office head</span>
                    <span v-if="!sheet.signatory.active" class="text-warning-fg">· no longer active, choose someone else</span>
                </template>
                <span v-else class="text-warning-fg">No one yet: choose who verifies this sheet</span>
                <Button v-if="!sheet.signature" :variant="sheet.signatory?.chosen ? 'secondary' : 'primary'" size="sm" icon="pencil" @click="openPick(sheet)">
                    {{ sheet.signatory?.chosen ? 'Change verifier' : 'Choose verifier' }}
                </Button>
            </p>
            <p v-if="sheet.signature" class="mb-3 text-sm">
                <span
                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="sheet.signature.status === 'valid' ? 'bg-success-bg text-success-fg' : 'bg-warning-bg text-warning-fg'"
                >
                    {{ sheet.signature.status === 'valid' ? 'Generated' : 'Changed since generated' }}
                </span>
                <span class="ml-2 text-text-muted">{{ formatDateTime(sheet.signature.signed_at) }} · code {{ sheet.signature.code }}</span>
                <span v-if="sheet.signature.status !== 'valid'" class="ml-2 text-warning-fg">HRD changed this sheet after you generated it. Review it and generate it again.</span>
                <span v-else class="ml-2 text-text-muted">Recorded with HRD and locked. For any change, contact HRD.</span>
            </p>
            <p v-else-if="finished(sheet) && esignatureAllowed && !hasSignature" class="mb-3 text-sm text-text-muted">
                To put your e-signature on this sheet, first <Link href="/my/employee-record" class="text-link hover:underline">save your e-signature</Link>. You can still generate it without one.
            </p>
            <p v-if="editingFrom === sheet.from" class="mb-3 rounded-md border border-info-border bg-info-bg px-3 py-2 text-sm text-text">
                Enter your actual time in and out for a day where a punch is missing or wrong, with a reason. For a day on an Office Order, enter the hours you worked instead of times: it counts up to the hours your schedule requires that day, and any shortfall is undertime. Your fingerprint punches are never changed: what you enter is kept beside them and HRD can see it. Days HRD adjusted, and months already charged to leave credits, are locked. Your supervisor or office head verifies what you enter. Keep reasons short (about 35 characters): a longer one is cut off on the double DTR. Clear both times to take back an entry of yours.
            </p>
            <p v-if="editingFrom === sheet.from && reasonOnly.length" class="mb-3 rounded-md border border-warning-border bg-warning-bg px-3 py-2 text-sm text-text" role="status">{{ saveHint }}</p>
            <DtrSheetTable :rows="sheet.rows" :totals="sheet.totals" :editing="editingFrom === sheet.from" :drafts="drafts" :previews="previews" :earliest="earliestEntry" file-leave />
        </Card>
    </div>

    <Modal :open="confirming" title="Is what you entered true and correct?" icon="check" tone="primary" @close="confirming = false">
        <form id="dtr-entries-form" class="space-y-3" @submit.prevent="saveEntries">
            <p class="text-sm text-text">You are about to change {{ changes.length }} {{ changes.length === 1 ? 'day' : 'days' }} on your Daily Time Record:</p>
            <ul class="max-h-56 divide-y divide-border overflow-y-auto rounded-md border border-border text-sm">
                <li v-for="item in changes" :key="item.date" class="px-3 py-2">
                    <span class="font-medium">{{ dayLabel(item.date) }}</span>
                    <span class="ml-2 tabular-nums">{{ entryLabel(item) }}</span>
                    <span v-if="item.remark" class="block text-xs text-text-muted">{{ item.remark }}</span>
                </li>
            </ul>
            <label class="flex items-start gap-2 text-sm text-text">
                <input v-model="adjustForm.certify" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 rounded-sm border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />
                <span>I certify on my honor that the times and reasons I entered are true and correct. I understand that HRD can see them and that a false entry may have consequences.</span>
            </label>
            <InputError :message="adjustForm.errors.certify || adjustForm.errors.entries" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="confirming = false">Go back</Button>
            <p v-if="!adjustForm.certify" class="mr-auto text-xs text-text-muted">Tick the box above to certify your entries, then save.</p>
            <Button type="submit" form="dtr-entries-form" :loading="adjustForm.processing" :disabled="!adjustForm.certify">Yes, save them</Button>
        </template>
    </Modal>

    <Modal :open="picking !== null" title="Who verifies this DTR?" icon="pencil" @close="picking = null">
        <form id="dtr-signatory-form" class="space-y-3" @submit.prevent="savePick">
            <p v-if="picking" class="text-sm text-text">
                Choose the supervisor or office head who verifies your {{ picking.period }} record. Their name is printed under “Office Head Name/Signature”, with their title (Atty., Dr., Engr. and so on) if their account has one.
            </p>
            <Combobox id="dtr-signatory" v-model="pickForm.signatory_id" inline label="Verified by" :options="signatoryOptions" placeholder="Type a name or position" :invalid="!!pickForm.errors.signatory_id" />
            <p class="text-xs text-text-muted">Leave it empty to use the office head. If you had already signed this sheet, sign it again after changing who verifies it.</p>
            <InputError :message="pickForm.errors.signatory_id || pickForm.errors.to || pickForm.errors.from" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="picking = null">Cancel</Button>
            <Button type="submit" form="dtr-signatory-form" icon="check" :loading="pickForm.processing">Save</Button>
        </template>
    </Modal>

    <DtrPrintChoice :url="printing ? printUrl(printing) : null" :period="printing?.period ?? ''" @close="printing = null" />
    <DtrPrintChoice action="export" acknowledge :url="exporting ? exportUrl(exporting) : null" :period="exporting?.period ?? ''" @close="exporting = null" />

    <Modal :open="signing !== null" title="Generate your DTR" icon="pencil" tone="success" @close="signing = null">
        <form id="dtr-sign-form" class="space-y-3" @submit.prevent="confirmingGenerate = true">
            <Alert class="text-justify" tone="danger" title="This cannot be changed afterwards">Once generated, your DTR is recorded with HRD and will not be altered anymore. For any change after submission, you need to contact HRD.</Alert>
            <p v-if="signing" class="text-justify text-sm text-text">
                You are certifying on your honor that the <strong class="font-semibold">{{ signing.period }}</strong> record above is a true and correct report of the hours of work you performed. A validation code and QR go on the printed form{{ esignatureAllowed ? ', with your saved e-signature if you choose' : ', which you sign by hand' }}. If HRD changes the sheet afterwards, the printed copy says it has changed.
            </p>
            <Checkbox v-if="esignatureAllowed && hasSignature" id="dtr-use-signature" v-model="form.use_signature" label="Put my e-signature on the printed form" />
            <p v-else class="text-xs text-text-muted">{{ esignatureAllowed ? 'You have no saved e-signature, so the form prints without it. You can sign it by hand.' : 'Print the form and sign it by hand, as COA requires wet signatures.' }}</p>
            <label class="flex items-start gap-2 text-sm text-text">
                <input v-model="form.certify" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 rounded-sm border-border-strong text-link focus:ring-2 focus:ring-focus-ring" />
                <span class="text-justify">I certify on my honor that this DTR is a true and correct record of the hours of work I performed.</span>
            </label>
            <InputError :message="form.errors.certify" />
            <InputError :message="form.errors.to || form.errors.from || form.errors.signature" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="signing = null">Cancel</Button>
            <Button type="submit" form="dtr-sign-form" variant="success" :loading="form.processing" :disabled="!form.certify">Generate</Button>
        </template>
    </Modal>

    <Modal :open="confirmingGenerate" title="Are you sure you want to save your DTR?" icon="exclamation" tone="danger" @close="confirmingGenerate = false">
        <p class="text-justify text-sm text-text">Your DTR will be recorded with HRD. This cannot be undone here.</p>
        <template #footer>
            <Button variant="secondary" icon="close" :disabled="form.processing" @click="confirmingGenerate = false">Go back</Button>
            <Button variant="success" icon="check" :loading="form.processing" @click="submit">Yes, generate my DTR</Button>
        </template>
    </Modal>
</template>
