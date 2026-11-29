<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import { formatDateTime } from '../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * System Health: the same checks as `php artisan imis:health`. "Fail"
 * means something is broken; "Check" means it works but needs attention.
 */
const props = defineProps({
    checks: { type: Array, required: true },
    overall: { type: String, required: true },
    checkedAt: { type: String, required: true },
    // Slow pages in the last 7 days (RecordSlowRequests), slowest first.
    slowPages: { type: Array, default: () => [] },
    slowThreshold: { type: Object, required: true },
});

const seconds = (ms) => `${(ms / 1000).toFixed(1)} s`;
const slowColumns = [
    { key: 'route', label: 'Page', value: (row) => `${row.method} ${row.route}` },
    { key: 'count', label: 'Times', align: 'right' },
    { key: 'avg_ms', label: 'Average', align: 'right' },
    { key: 'max_ms', label: 'Slowest', align: 'right' },
    { key: 'max_queries', label: 'Most queries', align: 'right' },
    { key: 'last_at', label: 'Last', value: (row) => row.last_at ?? '' },
];

const groups = computed(() => props.checks.reduce((all, check) => {
    (all[check.group] ??= []).push(check);

    return all;
}, {}));

const badge = { ok: { status: 'success', label: 'OK' }, warn: { status: 'warning', label: 'Check' }, fail: { status: 'critical', label: 'Fail' } };
const summary = {
    ok: 'Everything is in place and working.',
    warn: 'Working, with items to look at.',
    fail: 'Something needs fixing.',
};
</script>

<template>
    <Head title="System Health" />

    <PageHeader title="System Health" :breadcrumbs="[{ label: 'Home', href: '/admin' }, { label: 'System' }, { label: 'System Health' }]">
        <template #actions>
            <Button variant="secondary" @click="router.reload({ only: ['checks', 'overall', 'checkedAt', 'slowPages'] })">Check again</Button>
        </template>
    </PageHeader>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <StatusBadge :status="badge[overall].status" :label="badge[overall].label" />
        <p class="text-sm text-text">{{ summary[overall] }}</p>
        <p class="text-sm text-text-muted">Checked {{ formatDateTime(checkedAt) }}</p>
    </div>

    <div class="space-y-3">
        <Card v-for="(items, group) in groups" :key="group" :title="group" icon="activity">
            <ul class="divide-y divide-border">
                <li v-for="check in items" :key="check.label" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-text">{{ check.label }}</p>
                        <p class="text-sm text-text-muted">{{ check.detail }}</p>
                    </div>
                    <StatusBadge :status="badge[check.status].status" :label="badge[check.status].label" />
                </li>
            </ul>
        </Card>

        <Card
            title="Slow pages"
            icon="clock"
            :description="`The last 7 days: requests that took ${seconds(slowThreshold.ms)} or more, or ran more than ${slowThreshold.queries} database queries. Only the page is recorded, never who opened it.`"
        >
            <DataTable
                :columns="slowColumns"
                :rows="slowPages"
                caption="Slow pages in the last 7 days"
                export-name="imis-slow-pages"
                :numbered="false"
                :page-size-select="false"
                empty-icon="checkCircle"
                empty-description="No slow pages in the last 7 days."
            >
                <template #cell-route="{ row }"><span class="font-mono text-xs text-text-muted">{{ row.method }}</span> <span class="font-mono text-sm text-text">{{ row.route }}</span></template>
                <template #cell-avg_ms="{ row }"><span class="tabular-nums">{{ seconds(row.avg_ms) }}</span></template>
                <template #cell-max_ms="{ row }"><span class="tabular-nums">{{ seconds(row.max_ms) }}</span></template>
                <template #cell-last_at="{ row }">{{ row.last_at ? formatDateTime(row.last_at) : '' }}</template>
            </DataTable>
        </Card>
    </div>
</template>
