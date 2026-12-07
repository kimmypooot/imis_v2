<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    problems: { type: Array, required: true },
});

const kinds = {
    card: { label: 'Card does not add up', tone: 'warning' },
    earned: { label: 'Earned above the rate', tone: 'warning' },
    ledger: { label: 'Card and IMIS differ', tone: 'info' },
};

const kind = ref('');
const shown = computed(() => props.problems.filter((row) => !kind.value || row.kind === kind.value));
const people = computed(() => new Set(props.problems.map((row) => row.employee_id)).size);

const days = (value) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 });
const monthLabel = (period) => {
    const [year, month] = period.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' });
};
const link = (row) => `/admin/hr/employees/${row.employee_id}/leave?year=${row.year}`;

const columns = [
    { key: 'name', label: 'Employee' },
    { key: 'office', label: 'Office', value: (row) => row.office ?? '' },
    { key: 'period', label: 'Month' },
    { key: 'type', label: 'Leave' },
    { key: 'shows', label: 'Card shows', align: 'right' },
    { key: 'expected', label: 'Should be / IMIS has', align: 'right' },
    { key: 'difference', label: 'Difference', align: 'right' },
    { key: 'why', label: 'Why', sortable: false },
    { key: 'kind', label: 'Problem', value: (row) => kinds[row.kind].label },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '4rem' },
];
</script>

<template>
    <Head title="Leave card check" />

    <PageHeader
        title="Leave card check"
        description="Figures on saved leave cards that do not agree, whose they are, and why."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Leave Cards', href: '/admin/hr/leave' }, { label: 'Leave card check' }]"
    />

    <Card
        title="Inconsistent entries"
        icon="exclamation"
        :description="`${problems.length} ${problems.length === 1 ? 'entry' : 'entries'} across ${people} ${people === 1 ? 'person' : 'people'}. Open the card to check it against the paper one. Fix the earliest month first.`"
    >
        <template #actions>
            <label class="sr-only" for="check-kind">Problem</label>
            <select id="check-kind" v-model="kind" class="filter-control">
                <option value="">All problems</option>
                <option v-for="(option, key) in kinds" :key="key" :value="key">{{ option.label }}</option>
            </select>
        </template>

        <DataTable :columns="columns" :rows="shown" caption="Inconsistent leave card entries" export-name="imis-leave-card-check" empty-text="Nothing inconsistent was found.">
            <template #cell-name="{ row }">
                <PersonCell :name="row.name" :photo-url="row.photo_url" :subtitle="row.position" :href="link(row)" />
            </template>
            <template #cell-office="{ row }">{{ row.office || '—' }}</template>
            <template #cell-period="{ row }"><span class="whitespace-nowrap">{{ monthLabel(row.period) }}</span></template>
            <template v-for="key in ['shows', 'expected']" :key="key" #[`cell-${key}`]="{ row }">
                <span class="tabular-nums">{{ days(row[key]) }}</span>
            </template>
            <template #cell-difference="{ row }">
                <span class="font-medium tabular-nums text-warning-fg">{{ row.difference > 0 ? '+' : '' }}{{ days(row.difference) }}</span>
            </template>
            <template #cell-why="{ row }"><span class="block min-w-64 text-xs">{{ row.why }}</span></template>
            <template #cell-kind="{ row }">
                <Badge :tone="kinds[row.kind].tone" pill dot class="whitespace-nowrap">{{ kinds[row.kind].label }}</Badge>
            </template>
            <template #cell-actions="{ row }">
                <ActionButton icon="clipboard" tone="neutral" :label="`Open the leave card of ${row.name}`" :href="link(row)" />
            </template>
        </DataTable>
    </Card>
</template>
