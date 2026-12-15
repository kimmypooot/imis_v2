<script setup>
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import CellFacts from '@cscro8/ui/Components/UI/CellFacts.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatDateTime } from '../../../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * HR-6 / DTR: a month's tardiness and undertime, charged to leave credits.
 * The minutes come from each employee's DTR (late plus undertime), are
 * converted with CSC Table IV (MC No. 14, s. 1999) on the month's total, and
 * come off Vacation Leave (Omnibus Rules on Leave, Rule XVI Sec. 34). Sick
 * Leave only for undertime for health reasons, supported by a medical
 * certificate and a leave application. HR reviews, then charges; a charge
 * can be reversed.
 */
const props = defineProps({
    month: { type: String, required: true },
    label: { type: String, required: true },
    finished: { type: Boolean, required: true },
    rows: { type: Array, required: true },
    conversionTable: { type: Object, required: true },
    canManage: { type: Boolean, default: false },
});

// Nobody verifies or charges their own record, so those actions are not offered on it.
const me = usePage().props.auth.user.id;
const isOwn = (row) => row.user_id === me;

// CSC Table IV, for reference: hidden until HR asks to see it.
const showTable = ref(false);
const hourRows = computed(() => Object.entries(props.conversionTable.hours));
const minuteBlocks = computed(() => {
    const entries = Object.entries(props.conversionTable.minutes);
    return [0, 10, 20, 30, 40, 50].map((start) => entries.slice(start, start + 10));
});

const hm = (minutes) => (minutes ? `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}` : '—');
const days = (value) => Number(value).toFixed(3);
const changeMonth = (value) => value && router.get('/admin/hr/leave/tardiness', { month: value }, { preserveScroll: true });

const charging = ref(null);
const charge = useForm({ employee_id: '', month: props.month, charge: 'VL', health_certified: false, post_anyway: false });
const chargeOptions = [
    { value: 'VL', label: 'Vacation Leave (the rule)' },
    { value: 'SL', label: 'Sick Leave (health reasons only)' },
];
const openCharge = (row) => {
    charging.value = row;
    charge.reset();
    charge.clearErrors();
    charge.employee_id = row.employee_id;
    charge.month = props.month;
};
const submitCharge = () => charge.post('/admin/hr/leave/tardiness', { preserveScroll: true, onSuccess: () => (charging.value = null) });

const reversing = ref(null);
const reversal = useForm({ reason: '' });
const openReverse = (row) => {
    reversing.value = row;
    reversal.reset();
    reversal.clearErrors();
};
const submitReverse = () => reversal.post(`/admin/hr/leave/tardiness/${reversing.value.deduction.id}/reverse`, { preserveScroll: true, onSuccess: () => (reversing.value = null) });

// Days the employee entered: expand to see them; HR can verify them when the supervisor can't.
const opened = ref([]);
const toggleOpen = (id) => (opened.value = opened.value.includes(id) ? opened.value.filter((item) => item !== id) : [...opened.value, id]);
const verifyAsHr = async (row) => {
    const ok = await confirm({ title: `Verify ${row.name}'s entered days?`, text: 'Their supervisor or office head normally verifies these. Verify them yourself only if you have checked them.', confirmText: 'Verify' });
    if (ok) router.post('/admin/hr/leave/tardiness/verify', { employee_id: row.employee_id, month: props.month }, { preserveScroll: true });
};

// Ticked rows narrow the sync; with none ticked it covers everyone.
const selected = ref([]);
const picked = computed(() => (selected.value.length ? props.rows.filter((row) => selected.value.includes(row.employee_id)) : props.rows));

// Rows that need no decision: something to charge, nothing unverified, not already imported.
const readyCount = computed(() => picked.value.filter((row) => !row.deduction && row.minutes && !row.card_managed && !row.unverified_days && !isOwn(row)).length);
// Charged months whose DTR has changed since (an adjustment or a late import).
const changedCount = computed(() => picked.value.filter((row) => row.deduction?.dtr_changed && !row.card_managed && !row.unverified_days && !isOwn(row)).length);
const syncCount = computed(() => readyCount.value + changedCount.value);
// What the sync would take from leave: nobody's own row, and only as far as credits go.
const syncRows = computed(() => picked.value.filter((row) => (!row.deduction || row.deduction.dtr_changed) && row.minutes && !row.card_managed && !row.unverified_days && !isOwn(row)));
// The Vacation Leave balance before this month's charge (a re-charge first gives back the old one), what comes off it, and what is left.
const balanceBefore = (row) => row.available + (row.deduction ? row.deduction.days : 0);
const deducted = (row) => Math.min(row.days, balanceBefore(row));
const balanceAfter = (row) => balanceBefore(row) - deducted(row);
const syncDays = computed(() => syncRows.value.reduce((sum, row) => sum + deducted(row), 0));
const syncWithoutPay = computed(() => syncRows.value.reduce((sum, row) => sum + (row.days - deducted(row)), 0));
// Reviewed in a table before anything is posted.
const syncing = ref(false);
const syncWithDtr = () =>
    router.post('/admin/hr/leave/tardiness/sync', { month: props.month, employee_ids: selected.value }, {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = [];
            syncing.value = false;
        },
    });

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
const absenceText = (row) =>
    [row.absences ? plural(row.absences, 'absence') : null, row.half_day_absences ? `${plural(row.half_day_absences, 'half-day absence')}` : null].filter(Boolean).join(' and ');
const total = computed(() => props.rows.reduce((sum, row) => sum + row.minutes, 0));

// Whether the employee generated their DTR for the month.
const dtrStatus = {
    generated: { label: 'Generated', tone: 'success' },
    changed: { label: 'Changed since generated', tone: 'warning' },
    not_generated: { label: 'Not generated', tone: 'neutral' },
};
// Minutes and days fold into one cell; hidden columns keep each figure in the export.
const columns = computed(() => [
    { key: 'name', label: 'Employee' },
    { key: 'time', label: 'Tardiness & undertime', sortable: false, export: false },
    { key: 'available', label: 'VL at month end', align: 'right', value: (row) => days(row.available) },
    { key: 'dtr_status', label: 'DTR', value: (row) => dtrStatus[row.dtr_status].label },
    { key: 'charge', label: 'Charge', sortable: false, value: (row) => (row.deduction ? `Charged ${days(row.deduction.days)} to ${row.deduction.type}` : row.card_managed ? 'In imported balance' : 'Not charged') },
    ...(props.canManage ? [{ key: 'actions', label: '', sortable: false, export: false, align: 'right' }] : []),
    { key: 'late_minutes', label: 'Late', hidden: true, value: (row) => hm(row.late_minutes) },
    { key: 'undertime_minutes', label: 'Undertime', hidden: true, value: (row) => hm(row.undertime_minutes) },
    { key: 'minutes', label: 'Total', hidden: true, value: (row) => hm(row.minutes) },
    { key: 'days', label: 'Days (Table IV)', hidden: true, value: (row) => (row.minutes ? days(row.days) : '') },
]);
</script>

<template>
    <Head title="Tardiness and undertime" />

    <PageHeader
        title="Tardiness and undertime"
        :description="`${label}: late and undertime minutes from each DTR, converted to days of leave credits.`"
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Leave', href: '/admin/hr/leave' }, { label: 'Tardiness and undertime' }]"
    >
        <template #actions>
            <label class="flex items-center gap-2 text-sm text-text">
                Month
                <DatePicker :model-value="month" @update:model-value="changeMonth" type="month" aria-label="Month" class="w-44" />
            </label>
        </template>
    </PageHeader>

    <div class="space-y-3">
        <Card title="How it is worked out" icon="info">
            <ul class="list-disc space-y-1 pl-5 text-sm text-text">
                <li>Minutes late plus undertime minutes from the DTR for the month. Absences are not charged here.</li>
                <li>The month's total is converted with CSC Table IV, <em>Conversion of Working Hours/Minutes into Fractions of a Day</em> (CSC MC No. 14, s. 1999). For example 2 hours 20 minutes is .250 + .042 = .292 day.</li>
                <li>It comes off <strong>Vacation Leave</strong> (Omnibus Rules on Leave, Rule XVI Sec. 34). Sick Leave is charged only when the undertime is for health reasons, supported by a medical certificate and a leave application.</li>
                <li>The charge is dated the last day of the month, once the month has ended. A charge can be reversed; the leave card keeps both entries.</li>
            </ul>
        </Card>

        <Card title="CSC Table IV (reference)" icon="documentText">
            <template #actions>
                <Button variant="secondary" :icon="showTable ? 'eyeSlash' : 'eye'" :aria-expanded="showTable" aria-controls="table-iv" @click="showTable = !showTable">
                    {{ showTable ? 'Hide the table' : 'Show the table' }}
                </Button>
            </template>
            <p class="text-sm text-text-muted">Conversion of Working Hours/Minutes into Fractions of a Day (CSC MC No. 14, s. 1999). These are the values used for every charge.</p>
            <div v-show="showTable" id="table-iv" class="mt-4 space-y-4">
                <div class="overflow-x-auto">
                    <table class="border border-border-strong text-left text-sm">
                        <caption class="mb-1 text-left text-xs font-medium text-text-muted">Hours</caption>
                        <thead class="border-b border-border-strong bg-surface-muted text-xs text-text-muted">
                            <tr class="divide-x divide-border">
                                <th v-for="[hours] in hourRows" :key="hours" scope="col" class="px-4 py-1.5 text-right font-medium">{{ hours }} {{ hours === '1' ? 'hour' : 'hours' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="divide-x divide-border">
                                <td v-for="[hours, day] in hourRows" :key="hours" class="px-4 py-1.5 text-right tabular-nums">{{ Number(day).toFixed(3) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <table v-for="(block, index) in minuteBlocks" :key="index" class="border border-border-strong text-left text-sm">
                        <caption class="sr-only">Minutes {{ block[0][0] }} to {{ block[block.length - 1][0] }}</caption>
                        <thead class="border-b border-border-strong bg-surface-muted text-xs text-text-muted">
                            <tr>
                                <th scope="col" class="border-r border-border px-3 py-1.5 font-medium">Minutes</th>
                                <th scope="col" class="px-3 py-1.5 text-right font-medium">Day</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="[minutes, day] in block" :key="minutes">
                                <td class="border-r border-border px-3 py-1 tabular-nums">{{ minutes }}</td>
                                <td class="px-3 py-1 text-right tabular-nums">{{ Number(day).toFixed(3) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-text-muted">The month's total is read off this table: whole hours first, then the minutes left over. Eight hours or more carries into whole days.</p>
            </div>
        </Card>

        <Card :title="`${label}: ${rows.length} ${rows.length === 1 ? 'employee' : 'employees'}`" icon="clock">
            <template v-if="canManage" #actions>
                <Button icon="check" :disabled="!finished || !syncCount" @click="syncing = true">Sync {{ plural(syncCount, 'employee') }}<template v-if="syncCount"> · {{ days(syncDays) }} day</template></Button>
            </template>
            <p v-if="!finished" class="mb-3 text-sm text-warning-fg">This month has not ended yet. Figures are for review only; syncing opens when it ends.</p>
            <p v-else-if="canManage && !syncCount && !selected.length" class="mb-3 text-sm text-text-muted">
                Nothing to sync: every row is already charged, is in the imported balance, has nothing to charge, or still has unverified days.
            </p>
            <DataTable
                v-model:selected="selected"
                :selectable="canManage"
                :columns="columns"
                :rows="rows"
                row-key="employee_id"
                :caption="`Tardiness and undertime by employee, ${label}`"
                :export-name="`imis-tardiness-${month}`"
                :numbered="false"
                :empty-text="`No tardiness or undertime for ${label}.`"
            >
                <template #cell-name="{ row }">
                    <PersonCell :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/employees/${row.employee_id}/dtr?month=${month}`" :subtitle="row.absences || row.half_day_absences ? `${absenceText(row)}, without pay: not charged here` : null">
                        <div v-if="row.entered_days.length" class="mt-1 text-xs">
                            <button type="button" class="text-left text-link hover:underline" :aria-expanded="opened.includes(row.employee_id)" @click="toggleOpen(row.employee_id)">
                                {{ plural(row.entered_days.length, 'day') }} entered by the employee{{ row.entered_minutes ? `, ${hm(row.entered_minutes)} late or short` : '' }}{{ row.unverified_days ? `; ${row.unverified_days} not verified` : '; all verified' }}
                            </button>
                            <ul v-if="opened.includes(row.employee_id)" class="mt-1 space-y-0.5 text-text-muted">
                                <li v-for="day in row.entered_days" :key="day.date">
                                    {{ day.date }} · {{ day.hours ? `${day.hours} ${day.hours === 1 ? 'hour' : 'hours'} worked` : `${day.time_in || '—'} to ${day.time_out || '—'}` }}{{ day.minutes ? ` (${day.minutes} min)` : '' }} · {{ day.remark }}
                                    <span :class="day.verified ? 'text-success-fg' : 'text-warning-fg'">{{ day.verified ? 'Verified' : 'Not verified' }}</span>
                                </li>
                            </ul>
                            <ActionButton v-if="canManage && row.unverified_days && !isOwn(row)" icon="check" :label="`Verify ${row.name}'s entered days as HR`" @click="verifyAsHr(row)" />
                            <p v-if="canManage && isOwn(row)" class="text-text-muted">This is your own record: your supervisor or another HR officer has to verify and charge it.</p>
                        </div>
                        <div v-if="row.habitual.tardiness" class="mt-1 text-xs text-warning-fg">Possible habitual tardiness (CSC MC No. 23, s. 1998): {{ row.habitual.tardiness }}.</div>
                        <div v-if="row.habitual.undertime" class="mt-1 text-xs text-warning-fg">Possible habitual undertime (CSC MC No. 16, s. 2010): {{ row.habitual.undertime }}. A half-day absence counts: morning as tardiness, afternoon as undertime (MC No. 17, s. 2010).</div>
                        <div v-if="row.awol" class="mt-1 text-xs font-medium" :class="row.awol.level === 'drop' ? 'text-danger-fg' : 'text-warning-fg'">AWOL watch: {{ row.awol.message }}</div>
                        <div v-if="row.habitual.absenteeism" class="mt-1 text-xs text-warning-fg">Possible habitual absenteeism (CSC MC No. 23, s. 1998): {{ row.habitual.absenteeism }}.</div>
                    </PersonCell>
                </template>
                <template #cell-time="{ row }">
                    <CellFacts
                        class="tabular-nums"
                        :facts="[
                            { label: 'Late / undertime', value: `${hm(row.late_minutes)} / ${hm(row.undertime_minutes)}` },
                            { label: 'Total', value: hm(row.minutes) },
                            { label: 'Days (Table IV)', value: row.minutes ? days(row.days) : '—' },
                        ]"
                    />
                </template>
                <template #cell-dtr_status="{ row }">
                    <Badge :tone="dtrStatus[row.dtr_status].tone" pill>{{ dtrStatus[row.dtr_status].label }}</Badge>
                </template>
                <template #cell-available="{ row }">
                    <span class="tabular-nums" :class="!row.deduction && row.without_pay > 0 ? 'text-danger-fg' : ''">{{ days(row.available) }}</span>
                    <div v-if="!row.deduction && row.without_pay > 0" class="text-xs text-danger-fg">{{ days(row.without_pay) }} day without pay</div>
                </template>
                <template #cell-charge="{ row }">
                    <template v-if="row.deduction">
                        <Badge tone="success" pill>Charged {{ days(row.deduction.days) }} to {{ row.deduction.type }}</Badge>
                        <div v-if="row.deduction.days_without_pay > 0" class="mt-1 text-xs text-danger-fg">{{ days(row.deduction.days_without_pay) }} day without pay: credits used up</div>
                        <div class="mt-1 text-xs text-text-muted">{{ formatDateTime(row.deduction.posted_at) }}</div>
                        <div v-if="row.deduction.dtr_changed" class="mt-1 text-xs text-warning-fg">The DTR has changed since: now {{ hm(row.minutes) }}. Reverse and charge again to correct it.</div>
                    </template>
                    <span v-else-if="row.card_managed" class="text-xs text-text-muted">Already included in the balance brought over from the imported leave card.</span>
                    <template v-else>
                        <span class="text-text-muted">Not charged</span>
                        <div v-if="row.minutes" class="mt-1 text-xs text-text">Will deduct {{ days(row.days - row.without_pay) }} day from VL</div>
                    </template>
                </template>
                <template #cell-actions="{ row }">
                    <span v-if="!isOwn(row)" class="inline-flex">
                        <ActionButton v-if="row.deduction" icon="refresh" tone="danger" :label="`Reverse the charge for ${row.name}`" @click="openReverse(row)" />
                        <ActionButton v-else-if="finished && row.minutes && !row.card_managed" icon="plus" :label="`Charge ${row.name}`" @click="openCharge(row)" />
                    </span>
                </template>
            </DataTable>
            <p v-if="rows.length" class="mt-3 text-xs text-text-muted">All employees: {{ hm(total) }} of tardiness and undertime.</p>
        </Card>
    </div>

    <Modal :open="syncing" :title="`Sync ${label} with the DTR?`" icon="check" tone="primary" size="xl" @close="syncing = false">
        <p class="mb-3 text-sm text-text">
            Review before syncing: <strong>{{ days(syncDays) }} day(s)</strong> of Vacation Leave will be deducted from <strong>{{ plural(syncRows.length, 'employee') }}</strong><template v-if="syncWithoutPay > 0">, and <strong>{{ days(syncWithoutPay) }} day(s)</strong> that credits can't cover will be recorded as without pay</template>.
        </p>
        <div class="max-h-[55vh] overflow-auto">
            <table class="data-table" data-sticky>
                <caption class="sr-only">Leave to be deducted for {{ label }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col" class="text-right">Late / undertime</th>
                        <th scope="col" class="text-right">Balance now</th>
                        <th scope="col" class="text-right">Days to deduct</th>
                        <th scope="col" class="text-right">New balance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in syncRows" :key="row.employee_id">
                        <td>
                            {{ row.name }}
                            <div v-if="row.deduction" class="text-xs text-warning-fg">Re-charge: replaces {{ days(row.deduction.days) }} to {{ row.deduction.type }}</div>
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ hm(row.minutes) }}</td>
                        <td class="text-right tabular-nums">{{ days(balanceBefore(row)) }}</td>
                        <td class="text-right tabular-nums">
                            {{ days(deducted(row)) }}
                            <div v-if="row.days > deducted(row)" class="text-xs text-warning-fg">+ {{ days(row.days - deducted(row)) }} without pay</div>
                        </td>
                        <td class="text-right font-medium tabular-nums">{{ days(balanceAfter(row)) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td colspan="3">Total, {{ plural(syncRows.length, 'employee') }}</td>
                        <td class="text-right tabular-nums">{{ days(syncDays) }}</td>
                        <td />
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="mt-3 text-xs text-text-muted">Deducted from Vacation Leave; a re-charge reverses the old entry and uses the same leave type. Rows that need a decision stay in the list.</p>
        <template #footer>
            <Button variant="secondary" icon="close" @click="syncing = false">Cancel</Button>
            <Button icon="check" @click="syncWithDtr">Sync</Button>
        </template>
    </Modal>

    <Modal :open="charging !== null" :title="charging ? `Charge ${charging.name}` : 'Charge'" icon="plus" tone="success" @close="charging = null">
        <form id="tardiness-charge-form" class="space-y-4" @submit.prevent="submitCharge">
            <p v-if="charging" class="text-sm text-text">
                {{ hm(charging.minutes) }} of tardiness and undertime in {{ label }} is <strong>{{ days(charging.days) }} day</strong> by CSC Table IV. It will be posted to the leave card, dated the last day of the month.
            </p>
            <p v-if="charging && charging.without_pay > 0 && charge.charge === 'VL'" class="rounded-md bg-warning-bg p-3 text-sm text-warning-fg">
                Vacation Leave credits at the end of the month are only {{ days(charging.available) }}. That much is taken off the credits; the other <strong>{{ days(charging.without_pay) }} day</strong> is recorded as without pay, for payroll.
            </p>
            <div>
                <InputLabel for="tardiness-charge" required>Charge to</InputLabel>
                <Select id="tardiness-charge" v-model="charge.charge" :options="chargeOptions" required :invalid="!!charge.errors.charge" />
            </div>
            <div v-if="charge.charge === 'SL'">
                <Checkbox id="tardiness-health" v-model="charge.health_certified" label="The undertime is for health reasons" />
                <p class="mt-1 pl-6 text-xs text-text-muted">A medical certificate and a leave application are on file.</p>
            </div>
            <div v-if="charging && charging.unverified_days">
                <Checkbox id="tardiness-post-anyway" v-model="charge.post_anyway" label="Charge anyway" />
                <p class="mt-1 pl-6 text-xs text-text-muted">{{ plural(charging.unverified_days, 'day') }} the employee entered {{ charging.unverified_days === 1 ? 'is' : 'are' }} not verified yet. This is recorded in the audit log.</p>
            </div>
            <InputError :message="charge.errors.charge || charge.errors.month" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="charging = null">Cancel</Button>
            <Button type="submit" form="tardiness-charge-form" variant="success" :loading="charge.processing">Charge</Button>
        </template>
    </Modal>

    <Modal :open="reversing !== null" title="Reverse this charge?" tone="danger" @close="reversing = null">
        <form id="tardiness-reverse-form" class="space-y-3" @submit.prevent="submitReverse">
            <p v-if="reversing" class="text-sm text-text">
                {{ reversing.name }}: {{ days(reversing.deduction.days) }} day charged to {{ reversing.deduction.type }} for {{ label }}. An equal and opposite entry is posted today; the original stays on the leave card.
            </p>
            <TextInput id="tardiness-reverse-reason" v-model="reversal.reason" label="Reason" required maxlength="255" :error="reversal.errors.reason" />
        </form>
        <template #footer>
            <Button variant="secondary" icon="close" @click="reversing = null">Cancel</Button>
            <Button type="submit" form="tardiness-reverse-form" variant="danger" :loading="reversal.processing">Reverse</Button>
        </template>
    </Modal>
</template>
