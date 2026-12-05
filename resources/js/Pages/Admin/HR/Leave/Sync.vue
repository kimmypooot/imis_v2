<script setup>
import UploadProgress from '../../../../Components/Forms/UploadProgress.vue';
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';

defineOptions({ layout: AdminLayout });

/**
 * Syncing IMIS with the leave card workbook HR keeps as its master file.
 * Upload it, see each person's card against the system, choose who to
 * sync, and apply: the card history is refreshed and any difference in
 * the Vacation and Sick Leave balance is posted as one visible entry on
 * the person's leave card (which can be reversed there).
 */
const props = defineProps({
    upload: { type: Object, default: null },
    rows: { type: Array, default: null },
    summary: { type: Object, default: null },
    large: { type: Number, required: true },
});

const form = useForm({ file: null });
const send = () => form.post('/admin/hr/leave/sync', { forceFormData: true, onSuccess: () => { form.reset(); replacing.value = false; } });

// With a file already checked, the upload form is tucked away until HR wants a different one.
const replacing = ref(false);
const uploading = computed(() => !props.upload || replacing.value);

const matched = computed(() => (props.rows ?? []).filter((row) => row.ready));
const unmatched = computed(() => (props.rows ?? []).filter((row) => !row.ready));
const needsAttention = computed(() => matched.value.filter((row) => row.sync.status !== 'in_sync' || row.warnings.length));
const inSync = computed(() => matched.value.filter((row) => row.sync.status === 'in_sync' && !row.warnings.length));
// Cards whose own figures don't agree (a month that is not last month's balance plus earned less used) or that disagree with the system's entries.
const inconsistent = computed(() => matched.value.filter((row) => row.warnings.length));

// Which cards the table lists, and who is ticked: everyone except large differences, which want a second look first.
const show = ref('attention');
const selected = ref([]);
watch(
    () => props.rows,
    () => {
        selected.value = matched.value.filter((row) => row.sync.status !== 'large').map((row) => row.employee_id);
        show.value = needsAttention.value.length ? 'attention' : 'all';
    },
    { immediate: true },
);

const shown = computed(() => ({ attention: needsAttention.value, notes: inconsistent.value, in_sync: inSync.value, all: matched.value })[show.value] ?? matched.value);
const tabs = computed(() => [
    { key: 'attention', label: 'Needs attention', count: needsAttention.value.length },
    { key: 'notes', label: 'Data inconsistencies', count: inconsistent.value.length },
    { key: 'in_sync', label: 'Already in sync', count: inSync.value.length },
    { key: 'all', label: 'All matched', count: matched.value.length },
    { key: 'unmatched', label: 'Not matched', count: unmatched.value.length },
]);
const titles = { attention: 'Needs attention', notes: 'Data inconsistencies', in_sync: 'Already in sync', all: 'All matched cards' };

// "Oct 2026": the card's last month is all that matters here.
const cardEnd = (iso) => {
    if (!iso) return '';
    const [year, month] = iso.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' });
};
const days = (value) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 });
const signed = (value) => (Math.abs(value) < 0.0005 ? '—' : (value > 0 ? '+' : '') + days(value));
const diffClass = (value) => (Math.abs(value) < 0.0005 ? 'text-text-muted' : Math.abs(value) > props.large ? 'font-semibold text-warning-fg' : 'font-medium text-link');
const statuses = {
    in_sync: { label: 'In sync', tone: 'success' },
    adjust: { label: 'Will adjust', tone: 'info' },
    large: { label: 'Check first', tone: 'warning' },
    check: { label: 'History only', tone: 'neutral' },
};

// The months read from one sheet, opened to check the imported credits before syncing.
const viewing = ref(null);
const viewMonths = ref([]);
const viewLoading = ref(false);
const viewFailed = ref(false);
const monthName = (month) => (month ? new Date(2000, month - 1, 1).toLocaleDateString(undefined, { month: 'short' }) : '');
const view = async (row) => {
    viewing.value = row;
    viewMonths.value = [];
    viewFailed.value = false;
    viewLoading.value = true;
    try {
        const response = await fetch('/admin/hr/leave/sync/sheet?sheet=' + encodeURIComponent(row.sheet), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('failed');
        viewMonths.value = (await response.json()).months;
    } catch {
        viewFailed.value = true;
    } finally {
        viewLoading.value = false;
    }
};
const figureOrDash = (value) => (value === null || value === undefined ? '—' : days(value));

// One column per figure so they line up for scanning; the export carries the same columns.
const figure = (group, part) => (row) => (row.sync[group] ? days(row.sync[group][part]) : '');
const columns = computed(() => [
    { key: 'name', label: 'Employee' },
    ...(show.value === 'notes' ? [{ key: 'notes', label: 'What does not add up', sortable: false, value: (row) => row.warnings.join(' ') }] : []),
    { key: 'vl_card', label: 'VL card', align: 'right', sortable: false, value: figure('vl', 'card') },
    { key: 'vl_system', label: 'VL system', align: 'right', sortable: false, value: figure('vl', 'system') },
    { key: 'vl_diff', label: 'VL diff.', align: 'right', sortable: false, value: figure('vl', 'diff') },
    { key: 'sl_card', label: 'SL card', align: 'right', sortable: false, value: figure('sl', 'card') },
    { key: 'sl_system', label: 'SL system', align: 'right', sortable: false, value: figure('sl', 'system') },
    { key: 'sl_diff', label: 'SL diff.', align: 'right', sortable: false, value: figure('sl', 'diff') },
    { key: 'status', label: 'Status', value: (row) => statuses[row.sync.status].label },
    { key: 'view', label: '', sortable: false, export: false, align: 'center' },
    { key: 'card_to', label: 'Card to', hidden: true, value: (row) => row.sync.date ?? '' },
]);

const applying = ref(false);
const apply = async () => {
    const adjusting = matched.value.filter((row) => selected.value.includes(row.employee_id) && ['adjust', 'large'].includes(row.sync.status)).length;
    const ok = await confirm({
        title: `Sync ${selected.value.length} ${selected.value.length === 1 ? 'person' : 'people'} with the workbook?`,
        text: `Their card history is refreshed, and ${adjusting} ${adjusting === 1 ? 'person has' : 'people have'} a balance difference posted as an entry on their leave card. You can reverse any entry there.`,
        confirmText: 'Sync',
    });
    if (ok) {
        router.post('/admin/hr/leave/sync/apply', { employee_ids: selected.value }, { onStart: () => (applying.value = true), onFinish: () => (applying.value = false) });
    }
};
const discard = () => router.delete('/admin/hr/leave/sync');

const steps = [
    { icon: 'download', title: 'Upload the workbook', text: 'Save it from Excel as .xlsx. Reading a large file can take a minute.' },
    { icon: 'clipboard', title: 'Compare', text: "Each person's card is set against the system, and anything that differs is flagged." },
    { icon: 'checkCircle', title: 'Choose and sync', text: 'Nothing is saved until you apply. Each balance difference is posted as one entry on the leave card, which you can reverse.' },
];
</script>

<template>
    <Head title="Sync leave cards" />

    <PageHeader
        title="Sync with the leave card file"
        description="HR's leave card workbook is the master. Bring each person's card history and Vacation and Sick Leave balance in line with it."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Leave Cards', href: '/admin/hr/leave' }, { label: 'Sync with the leave card file' }]"
    />

    <div class="space-y-3">
        <!-- A file that is already checked: a slim bar with what it is and what can be done with it. -->
        <Card v-if="upload && summary">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-success-bg text-success-fg" aria-hidden="true"><Icon name="checkCircle" /></span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-text">{{ upload.name }}</p>
                        <p class="text-xs text-text-muted">
                            {{ summary.sheets }} sheets checked. Nothing is saved until you sync.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button variant="secondary" size="sm" icon="download" @click="replacing = !replacing">{{ replacing ? 'Keep this file' : 'Use a different file' }}</Button>
                    <Button variant="secondary" size="sm" icon="close" @click="discard">Discard</Button>
                </div>
            </div>
        </Card>

        <div v-if="uploading" class="grid gap-3 lg:grid-cols-3">
            <Card title="Upload the leave card workbook" icon="download" :class="upload ? 'lg:col-span-3' : 'lg:col-span-2'">
                <form class="space-y-4" @submit.prevent="send">
                    <div>
                        <label for="sync-file" class="sr-only">Leave card workbook (.xlsx)</label>
                        <FileInput id="sync-file" accept=".xlsx" required hint="XLSX, up to 30 MB" :invalid="!!form.errors.file" @update:model-value="(file) => (form.file = file)" />
                        <InputError :message="form.errors.file" />
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <UploadProgress :form="form" processing-label="Checking the file…" />
                        <Button type="submit" :loading="form.processing" :disabled="!form.file"><Icon name="checkCircle" size="sm" />Check the file</Button>
                    </div>
                </form>
            </Card>

            <Card v-if="!upload" title="How it works" icon="info">
                <ol class="space-y-4">
                    <li v-for="(step, index) in steps" :key="step.title" class="flex gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-info-bg text-xs font-semibold text-link" aria-hidden="true">{{ index + 1 }}</span>
                        <span class="min-w-0 text-sm">
                            <span class="block font-medium text-text">{{ step.title }}</span>
                            <span class="block text-text-muted">{{ step.text }}</span>
                        </span>
                    </li>
                </ol>
            </Card>
        </div>

        <template v-if="upload && summary">
            <nav aria-label="Show cards" class="overflow-x-auto border-b border-border">
                <ul class="flex min-w-max gap-1">
                    <li v-for="tab in tabs" :key="tab.key">
                        <button
                            type="button"
                            class="-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-inset"
                            :class="show === tab.key ? 'border-primary text-link' : 'border-transparent text-text-muted hover:border-border-strong hover:text-text'"
                            :aria-pressed="show === tab.key"
                            @click="show = tab.key"
                        >
                            {{ tab.label }}
                            <span
                                class="rounded-full px-2 py-px text-xs font-semibold tabular-nums"
                                :class="show === tab.key ? (tab.key === 'notes' || tab.key === 'unmatched' ? 'bg-warning-fg text-surface' : 'bg-primary text-white') : tab.count && (tab.key === 'notes' || tab.key === 'unmatched') ? 'bg-warning-bg text-warning-fg' : 'bg-surface-muted text-text-muted'"
                            >{{ tab.count }}</span>
                        </button>
                    </li>
                </ul>
            </nav>

            <!-- Sheets that could not be matched to an employee are skipped; here is why. -->
            <Card v-if="show === 'unmatched'" title="Not matched to an employee" icon="xCircle" description="These sheets are skipped. Fix the name in the workbook (or the employee's record) and check the file again.">
                <ul v-if="unmatched.length" class="divide-y divide-border">
                    <li v-for="row in unmatched" :key="row.sheet" class="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2.5 text-sm">
                        <span class="font-medium text-text">{{ row.sheet }}</span>
                        <span class="text-text-muted">{{ row.errors[0] }}</span>
                    </li>
                </ul>
                <EmptyState v-else inline icon="checkCircle" title="Every sheet was matched to an employee" />
            </Card>

            <Card v-else :title="titles[show]" icon="clipboard">
                <template #actions>
                    <span class="text-sm text-text-muted tabular-nums">{{ selected.length }} selected</span>
                    <Button variant="success" :disabled="!selected.length" :loading="applying" icon="checkCircle" @click="apply">
                        Sync {{ selected.length }} {{ selected.length === 1 ? 'person' : 'people' }}
                    </Button>
                </template>

                <p v-if="show === 'notes'" class="mb-4 rounded-md bg-info-bg px-3 py-2 text-sm text-text">
                    These are notes about the <strong>workbook</strong>, not about the employee. Each month's balance on a card should be last month's balance plus earned, less used.
                    Where it is not, compare that month with the paper card. Nothing here changes what the sync posts, but a wrong month carries into the ones after it.
                </p>
                <p class="mb-4 text-xs text-text-muted">
                    VL is Vacation Leave and SL is Sick Leave. Difference is what the card says minus what the system has at the card's last month.
                    Differences over {{ large }} days start unselected until you look at them.
                </p>

                <DataTable
                    v-model:selected="selected"
                    :columns="columns"
                    :rows="shown"
                    row-key="employee_id"
                    selectable
                    caption="Each person's leave card compared with the system"
                    export-name="imis-leave-card-sync"
                    :numbered="false"
                    empty-text="Nothing here: every matched card already agrees with the system."
                >
                    <template #cell-name="{ row }">
                        <PersonCell class="sm:min-w-56" :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/employees/${row.employee_id}/leave`" :subtitle="`${row.months} card months, to ${cardEnd(row.sync.date)}`">
                            <ul v-if="row.warnings.length && show !== 'notes'" class="mt-1 space-y-0.5 text-xs text-warning-fg">
                                <li v-for="warning in row.warnings" :key="warning">{{ warning }}</li>
                            </ul>
                        </PersonCell>
                    </template>
                    <template v-for="group in ['vl', 'sl']" :key="group" #[`cell-${group}_card`]="{ row }">
                        <span v-if="row.sync[group]" class="tabular-nums">{{ days(row.sync[group].card) }}</span>
                        <span v-else class="text-xs text-text-muted">Not on card</span>
                    </template>
                    <template v-for="group in ['vl', 'sl']" :key="group" #[`cell-${group}_system`]="{ row }">
                        <span v-if="row.sync[group]" class="tabular-nums text-text-muted">{{ days(row.sync[group].system) }}</span>
                    </template>
                    <template v-for="group in ['vl', 'sl']" :key="group" #[`cell-${group}_diff`]="{ row }">
                        <span v-if="row.sync[group]" class="tabular-nums" :class="diffClass(row.sync[group].diff)">{{ signed(row.sync[group].diff) }}</span>
                    </template>
                    <template #cell-notes="{ row }">
                        <ul class="min-w-80 space-y-1.5 text-xs text-text">
                            <li v-for="warning in row.warnings" :key="warning" class="flex gap-1.5">
                                <Icon name="exclamation" size="xs" class="mt-0.5 shrink-0 text-warning-fg" />
                                <span>{{ warning }}</span>
                            </li>
                        </ul>
                    </template>
                    <template #cell-status="{ row }">
                        <Badge :tone="statuses[row.sync.status].tone" pill dot class="whitespace-nowrap">{{ statuses[row.sync.status].label }}</Badge>
                    </template>
                    <template #cell-view="{ row }">
                        <ActionButton icon="eye" :label="`View the imported card data of ${row.name}`" @click="view(row)" />
                    </template>
                </DataTable>
            </Card>
        </template>
    </div>

    <Modal :open="viewing !== null" :title="viewing ? `Imported card — ${viewing.name}` : ''" icon="eye" size="xl" @close="viewing = null">
        <div v-if="viewing" class="space-y-3">
            <p v-if="viewing.sync" class="text-sm text-text-muted">
                Balance at the card's last month ({{ cardEnd(viewing.sync.date) }}):
                <template v-for="group in ['vl', 'sl']" :key="group">
                    <span v-if="viewing.sync[group]" class="mr-3"><strong>{{ group.toUpperCase() }}</strong> card {{ days(viewing.sync[group].card) }}, system {{ days(viewing.sync[group].system) }}, difference {{ signed(viewing.sync[group].diff) }}</span>
                </template>
            </p>
            <ul v-if="viewing.warnings.length" class="space-y-0.5 text-xs text-warning-fg">
                <li v-for="warning in viewing.warnings" :key="warning">{{ warning }}</li>
            </ul>
            <p v-if="viewLoading" class="text-sm text-text-muted">Loading the imported months…</p>
            <p v-else-if="viewFailed" class="text-sm text-danger-fg">The imported data could not be loaded. Check the file again.</p>
            <div v-else class="max-h-[60vh] overflow-auto rounded-md border border-border">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-surface-muted text-xs text-text-muted">
                        <tr>
                            <th class="px-2 py-1.5 text-left">Period</th>
                            <th class="px-2 py-1.5 text-right">VL earned</th>
                            <th class="px-2 py-1.5 text-right">VL used</th>
                            <th class="px-2 py-1.5 text-right">VL balance</th>
                            <th class="px-2 py-1.5 text-right">SL earned</th>
                            <th class="px-2 py-1.5 text-right">SL used</th>
                            <th class="px-2 py-1.5 text-right">SL balance</th>
                            <th class="px-2 py-1.5 text-left">Particulars</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr v-for="(month, index) in viewMonths" :key="index">
                            <td class="px-2 py-1.5 whitespace-nowrap">{{ monthName(month.month) }} {{ month.year }}</td>
                            <td class="px-2 py-1.5 text-right">{{ figureOrDash(month.vl_earned) }}</td>
                            <td class="px-2 py-1.5 text-right">{{ figureOrDash(month.vl_used) }}</td>
                            <td class="px-2 py-1.5 text-right font-medium">{{ figureOrDash(month.vl_balance) }}</td>
                            <td class="px-2 py-1.5 text-right">{{ figureOrDash(month.sl_earned) }}</td>
                            <td class="px-2 py-1.5 text-right">{{ figureOrDash(month.sl_used) }}</td>
                            <td class="px-2 py-1.5 text-right font-medium">{{ figureOrDash(month.sl_balance) }}</td>
                            <td class="px-2 py-1.5 text-xs">{{ month.particulars || month.applications || '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <template #footer><Button variant="secondary" icon="close" @click="viewing = null">Close</Button></template>
    </Modal>
</template>
