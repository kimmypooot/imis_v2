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
import CellFacts from '@cscro8/ui/Components/UI/CellFacts.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    problems: { type: Array, required: true },
});

// Each kind of problem: what it means, and what the two figures being compared are.
const kinds = {
    card: { label: 'Wrong balance', tone: 'warning', icon: 'exclamation', meaning: "A month's balance does not equal the previous balance, plus earned, minus used.", shows: 'Balance on card', expected: 'Should be' },
    earned: { label: 'Too much earned', tone: 'warning', icon: 'plus', meaning: 'A month credits more leave than can be earned in one month.', shows: 'Earned on card', expected: 'Monthly rate' },
    ledger: { label: 'Card and IMIS differ', tone: 'info', icon: 'refresh', meaning: 'The latest card balance is not the balance IMIS uses when leave is filed.', shows: 'Balance on card', expected: 'Balance in IMIS' },
};
const count = (key) => props.problems.filter((row) => row.kind === key).length;

const kind = ref('');
const shown = computed(() => props.problems.filter((row) => !kind.value || row.kind === kind.value));
const people = computed(() => new Set(props.problems.map((row) => row.employee_id)).size);

const days = (value) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 });
const monthLabel = (period) => {
    const [year, month] = period.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' });
};
const link = (row) => `/admin/hr/employees/${row.employee_id}/leave?year=${row.year}`;

// The figures fold into one cell, labelled by kind; hidden columns keep each one in the export.
const columns = [
    { key: 'name', label: 'Employee', width: '30%' },
    { key: 'period', label: 'Month and leave', width: '18%' },
    { key: 'why', label: 'What is wrong', width: '30%', sortable: false, value: (row) => `${kinds[row.kind].label}: ${row.why}` },
    { key: 'figures', label: 'Figures (days)', width: '18%', sortable: false, export: false },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '4rem' },
    { key: 'office', label: 'Office', hidden: true, value: (row) => row.office ?? '' },
    { key: 'type', label: 'Leave', hidden: true },
    { key: 'shows', label: 'Card shows', hidden: true, value: (row) => days(row.shows) },
    { key: 'expected', label: 'Should be / IMIS has', hidden: true, value: (row) => days(row.expected) },
    { key: 'difference', label: 'Difference', hidden: true, value: (row) => days(row.difference) },
];
</script>

<template>
    <Head title="Leave card check" />

    <PageHeader
        title="Leave card check"
        description="Finds figures on saved leave cards that may be wrong, so HR can correct them. This page changes nothing by itself."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Leave Cards', href: '/admin/hr/leave' }, { label: 'Leave card check' }]"
    />

    <div class="space-y-3">
        <div class="grid gap-3 md:grid-cols-3">
            <StatTile v-for="(option, key) in kinds" :key="key" :label="option.label" :value="count(key)" :icon="option.icon" :tone="option.tone">
                <p>{{ option.meaning }}</p>
                <button v-if="count(key)" type="button" class="mt-2 font-medium text-link hover:underline" :aria-pressed="kind === key" @click="kind = kind === key ? '' : key">
                    {{ kind === key ? 'Show all problems' : 'Show only these' }}
                </button>
            </StatTile>
        </div>

        <Card title="How to fix" icon="info">
            <ol class="list-decimal space-y-1 pl-5 text-sm text-text">
                <li>Open the employee's leave card with the button at the end of the row.</li>
                <li>Compare it with the paper card, then correct the figure that is wrong.</li>
                <li>Start with the earliest month: one wrong balance can carry into the months after it.</li>
            </ol>
        </Card>

        <Card
            :title="kind ? kinds[kind].label : 'All problems'"
            icon="clipboard"
            :description="`${problems.length} ${problems.length === 1 ? 'problem' : 'problems'} on the cards of ${people} ${people === 1 ? 'person' : 'people'}.`"
        >
            <DataTable :columns="columns" :rows="shown" caption="Leave card problems" export-name="imis-leave-card-check" empty-text="No problems found. Every saved leave card agrees.">
                <template #cell-name="{ row }">
                    <PersonCell :name="row.name" :photo-url="row.photo_url" :subtitle="row.office || row.position" :href="link(row)" />
                </template>
                <template #cell-period="{ row }">
                    <span class="whitespace-nowrap">{{ monthLabel(row.period) }}</span>
                    <span class="block text-xs text-text-muted">{{ row.type }}</span>
                </template>
                <template #cell-why="{ row }">
                    <Badge :tone="kinds[row.kind].tone" pill dot class="whitespace-nowrap">{{ kinds[row.kind].label }}</Badge>
                    <span class="mt-1 block min-w-48 text-xs">{{ row.why }}</span>
                </template>
                <template #cell-figures="{ row }">
                    <CellFacts
                        class="tabular-nums"
                        :facts="[
                            { label: kinds[row.kind].shows, value: days(row.shows) },
                            { label: kinds[row.kind].expected, value: days(row.expected) },
                            { label: 'Difference', value: `${row.difference > 0 ? '+' : ''}${days(row.difference)}` },
                        ]"
                    />
                </template>
                <template #cell-actions="{ row }">
                    <ActionButton icon="clipboard" tone="neutral" :label="`Open the leave card of ${row.name}`" :href="link(row)" />
                </template>
            </DataTable>
        </Card>
    </div>
</template>
