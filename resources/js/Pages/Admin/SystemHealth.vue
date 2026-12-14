<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import FilterButtons from '@cscro8/ui/Components/UI/FilterButtons.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import { formatDateTime } from '../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * System Health: the same checks as `php artisan imis:health`. "Fail"
 * means something is broken; "Check" means it works but needs attention.
 * Below them: slow pages and slow queries over a period, the latest failed
 * background jobs, and the server's software.
 */
const props = defineProps({
    checks: { type: Array, required: true },
    overall: { type: String, required: true },
    checkedAt: { type: String, required: true },
    days: { type: Number, required: true },
    periods: { type: Array, required: true },
    slowCounts: { type: Object, required: true },
    // Slow pages (RecordSlowRequests) and queries (SlowQueryRecorder), slowest first.
    slowPages: { type: Array, default: () => [] },
    slowQueries: { type: Array, default: () => [] },
    failedJobs: { type: Object, required: true },
    environment: { type: Array, default: () => [] },
    slowThreshold: { type: Object, required: true },
});

const reloadable = ['checks', 'overall', 'checkedAt', 'days', 'slowCounts', 'slowPages', 'slowQueries', 'failedJobs'];
const checkAgain = () => router.reload({ only: reloadable });
const showPeriod = (days) => router.get('/admin/system-health', { days }, { only: reloadable, preserveState: true, preserveScroll: true, replace: true });

const periodLabel = (days) => (days === 1 ? 'Last day' : `Last ${days} days`);
const periodOptions = computed(() => props.periods.map((days) => ({ value: days, label: periodLabel(days) })));
const periodText = computed(() => (props.days === 1 ? 'the last day' : `the last ${props.days} days`));

const seconds = (ms) => `${(ms / 1000).toFixed(1)} s`;
const milliseconds = (ms) => (ms >= 1000 ? seconds(ms) : `${ms} ms`);

// Failing first; each carries its `fix` from HealthFixes.
const attention = computed(() => props.checks.filter((check) => check.status !== 'ok').sort((a, b) => (a.status === 'fail' ? 0 : 1) - (b.status === 'fail' ? 0 : 1)));
const showAttention = ref(false);
const fixing = ref(null);
const fix = (check) => router.post(check.fix.action.url, check.fix.action.data, {
    preserveScroll: true,
    onStart: () => (fixing.value = check.label),
    onFinish: () => (fixing.value = null),
});

const slowColumns = [
    { key: 'route', label: 'Page', value: (row) => `${row.method} ${row.route}` },
    { key: 'count', label: 'Times', align: 'right' },
    { key: 'avg_ms', label: 'Average', align: 'right' },
    { key: 'max_ms', label: 'Slowest', align: 'right' },
    { key: 'max_queries', label: 'Most queries', align: 'right' },
    { key: 'last_at', label: 'Last', value: (row) => row.last_at ?? '' },
];

const queryColumns = [
    { key: 'sql', label: 'Query' },
    { key: 'count', label: 'Times', align: 'right' },
    { key: 'avg_ms', label: 'Average', align: 'right' },
    { key: 'max_ms', label: 'Slowest', align: 'right' },
    { key: 'last_at', label: 'Last', value: (row) => row.last_at ?? '' },
];

const failedColumns = [
    { key: 'job', label: 'Job' },
    { key: 'error', label: 'Error' },
    { key: 'failed_at', label: 'Failed', value: (row) => row.failed_at ?? '' },
];

const groups = computed(() => props.checks.reduce((all, check) => {
    (all[check.group] ??= []).push(check);

    return all;
}, {}));

const tally = computed(() => props.checks.reduce((all, check) => ({ ...all, [check.status]: all[check.status] + 1 }), { ok: 0, warn: 0, fail: 0 }));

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
            <Button variant="secondary" @click="checkAgain">Check again</Button>
        </template>
    </PageHeader>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <StatusBadge :status="badge[overall].status" :label="badge[overall].label" />
        <p class="text-sm text-text">{{ summary[overall] }}</p>
        <p class="text-sm text-text-muted">Checked {{ formatDateTime(checkedAt) }}</p>
    </div>

    <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <StatTile label="Checks" :value="`${tally.ok} / ${checks.length}`" icon="checkCircle" :tone="overall === 'ok' ? 'success' : 'warning'">
                <template v-if="tally.fail || tally.warn">
                    <span v-if="tally.fail" class="font-semibold text-danger-fg">{{ tally.fail }} failing</span>
                    <template v-if="tally.fail && tally.warn">, </template>
                    <span v-if="tally.warn" class="font-semibold text-warning-fg">{{ tally.warn }} to check</span>
                </template>
                <template v-else>all OK</template>
                <div v-if="attention.length">
                    <Button variant="link" size="sm" icon-right="arrowRight" aria-haspopup="dialog" @click="showAttention = true">See what to check</Button>
                </div>
            </StatTile>
            <StatTile label="Slow pages" :value="slowCounts.pages" icon="clock" :tone="slowCounts.pages ? 'warning' : 'success'">in {{ periodText }}</StatTile>
            <StatTile label="Slow queries" :value="slowCounts.queries" icon="database" :tone="slowCounts.queries ? 'warning' : 'success'">in {{ periodText }}</StatTile>
            <StatTile label="Failed jobs" :value="failedJobs.total" icon="exclamation" :tone="failedJobs.total ? 'warning' : 'success'">
                {{ failedJobs.total ? 'waiting to be retried or cleared' : 'none' }}
            </StatTile>
        </div>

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

        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold text-text">Performance</h2>
            <FilterButtons :model-value="days" label="Period" variant="segmented" :options="periodOptions" @update:model-value="showPeriod" />
        </div>

        <Card
            title="Slow pages"
            icon="clock"
            :description="`${periodLabel(days)}: requests that took ${seconds(slowThreshold.ms)} or more, or ran more than ${slowThreshold.queries} database queries. Only the page is recorded, never who opened it.`"
        >
            <DataTable
                :columns="slowColumns"
                :rows="slowPages"
                :caption="`Slow pages, ${periodText}`"
                export-name="imis-slow-pages"
                :numbered="false"
                :page-size-select="false"
                empty-icon="checkCircle"
                :empty-description="`No slow pages in ${periodText}.`"
            >
                <template #cell-route="{ row }"><span class="font-mono text-xs text-text-muted">{{ row.method }}</span> <span class="font-mono text-sm text-text">{{ row.route }}</span></template>
                <template #cell-avg_ms="{ row }"><span class="tabular-nums">{{ seconds(row.avg_ms) }}</span></template>
                <template #cell-max_ms="{ row }"><span class="tabular-nums">{{ seconds(row.max_ms) }}</span></template>
                <template #cell-last_at="{ row }">{{ row.last_at ? formatDateTime(row.last_at) : '' }}</template>
            </DataTable>
        </Card>

        <Card
            title="Slow queries"
            icon="database"
            :description="`${periodLabel(days)}: database queries that took ${milliseconds(slowThreshold.query_ms)} or more, from pages, background jobs and scheduled tasks. Values are never recorded: each is shown as ?.`"
        >
            <DataTable
                :columns="queryColumns"
                :rows="slowQueries"
                :caption="`Slow queries, ${periodText}`"
                export-name="imis-slow-queries"
                :numbered="false"
                :page-size-select="false"
                empty-icon="checkCircle"
                :empty-description="`No slow queries in ${periodText}.`"
            >
                <template #cell-sql="{ row }">
                    <div class="max-w-2xl space-y-1">
                        <p class="line-clamp-3 break-all font-mono text-xs text-text" :title="row.sql">{{ row.sql }}</p>
                        <p class="text-xs text-text-muted">
                            <span v-if="row.location" class="font-mono">{{ row.location }}</span>
                            <template v-if="row.location"> · </template>{{ row.source }}
                        </p>
                    </div>
                </template>
                <template #cell-avg_ms="{ row }"><span class="tabular-nums">{{ milliseconds(row.avg_ms) }}</span></template>
                <template #cell-max_ms="{ row }"><span class="tabular-nums">{{ milliseconds(row.max_ms) }}</span></template>
                <template #cell-last_at="{ row }">{{ row.last_at ? formatDateTime(row.last_at) : '' }}</template>
            </DataTable>
        </Card>

        <Card
            title="Failed background jobs"
            icon="exclamation"
            :description="failedJobs.total > failedJobs.latest.length
                ? `The latest ${failedJobs.latest.length} of ${failedJobs.total}. Retry them with php artisan queue:retry all, or clear them with php artisan queue:flush.`
                : 'Emails and notifications that could not be sent. Retry them with php artisan queue:retry all, or clear them with php artisan queue:flush.'"
        >
            <DataTable
                :columns="failedColumns"
                :rows="failedJobs.latest"
                caption="Failed background jobs"
                export-name="imis-failed-jobs"
                :numbered="false"
                :searchable="false"
                :page-size-select="false"
                empty-icon="checkCircle"
                empty-description="No failed background jobs."
            >
                <template #cell-job="{ row }">
                    <p class="font-medium text-text">{{ row.job }}</p>
                    <p class="text-xs text-text-muted">Queue: {{ row.queue }}</p>
                </template>
                <template #cell-error="{ row }"><p class="max-w-xl break-words text-sm text-text-muted">{{ row.error }}</p></template>
                <template #cell-failed_at="{ row }">{{ row.failed_at ? formatDateTime(row.failed_at) : '' }}</template>
            </DataTable>
        </Card>

        <Card title="Server" icon="desktop" description="The software the IMIS runs on.">
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-3">
                <div v-for="item in environment" :key="item.label" class="min-w-0">
                    <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">{{ item.label }}</dt>
                    <dd class="truncate text-sm text-text" :title="item.value">{{ item.value }}</dd>
                </div>
            </dl>
        </Card>
    </div>

    <Modal :open="showAttention" title="Needs attention" icon="exclamation" size="lg" @close="showAttention = false">
        <p v-if="!attention.length" class="text-sm text-text">Everything is in place and working.</p>
        <ul v-else class="divide-y divide-border">
            <li v-for="check in attention" :key="check.label" class="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge :status="badge[check.status].status" :label="badge[check.status].label" />
                        <p class="break-all text-sm font-medium text-text">{{ check.label }}</p>
                    </div>
                    <p class="text-sm text-text-muted">{{ check.detail }}</p>
                    <p v-if="check.fix.hint" class="text-sm text-text">{{ check.fix.hint }}</p>
                </div>
                <Button v-if="check.fix.action" size="sm" :loading="fixing === check.label" :disabled="fixing !== null" @click="fix(check)">{{ check.fix.action.label }}</Button>
                <Button v-else-if="check.fix.link" variant="secondary" size="sm" :href="check.fix.link.url">{{ check.fix.link.label }}</Button>
            </li>
        </ul>
        <template #footer>
            <Button variant="secondary" @click="checkAgain">Check again</Button>
            <Button variant="secondary" @click="showAttention = false">Close</Button>
        </template>
    </Modal>
</template>
