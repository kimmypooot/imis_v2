<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { computed } from 'vue';
import { Deferred, Link } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Skeleton from '@cscro8/ui/Components/UI/Skeleton.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';
import SimpleChart from '../Charts/SimpleChart.vue';
import { formatDateTime } from '../../Utils/datetime';

/**
 * The system administration dashboard, in full-width bands so nothing
 * sits beside a column of different length: metric tiles; "Needs
 * attention" (AdminAttention, a deferred prop: health problems, expiring
 * tokens, lockouts, accounts due for deactivation or without access, new
 * feedback, ...); the login trend and access per system side by side at
 * one height; recent admin activity, one line per entry. Each section
 * only appears if the server sent it (permission-scoped).
 */
const props = defineProps({
    // Deferred: null until it arrives. [{ key, kind, title, meta, href, action }].
    attention: { type: Array, default: null },
    dashboard: { type: Object, required: true },
});

const metrics = computed(() => props.dashboard.metrics);
const percent = (part, whole) => (whole ? Math.round((part / whole) * 100) : 0);

// Needs attention: the label and colour of each kind of item.
const attentionKinds = {
    problem: { label: 'Problem', class: 'bg-danger-bg text-danger-fg' },
    warning: { label: 'Warning', class: 'bg-warning-bg text-warning-fg' },
    security: { label: 'Security', class: 'bg-danger-bg text-danger-fg' },
    review: { label: 'Review', class: 'bg-info-bg text-info-fg' },
    notice: { label: 'Notice', class: 'bg-surface-muted text-text-muted' },
};
const problemCount = computed(() => (props.attention ?? []).filter((item) => item.kind === 'problem').length);

// The two charts share one height so their cards line up.
const chartHeight = computed(() => Math.max(260, (props.dashboard.accessBySystem?.labels.length ?? 0) * 26));
const bothCharts = computed(() => Boolean(props.dashboard.loginTrend && props.dashboard.accessBySystem));
</script>

<template>
    <div class="space-y-4">
        <!-- Metric tiles -->
        <div class="stagger grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatTile v-if="metrics.users" label="Total Users" :value="metrics.users.total" icon="users" tone="primary">
                <span class="font-semibold text-success-fg">{{ metrics.users.active }}</span> active ·
                {{ metrics.users.inactive }} inactive
            </StatTile>
            <StatTile
                v-if="metrics.systems"
                label="Registered Systems"
                :value="metrics.systems.total"
                icon="grid"
                tone="success"
                :progress="percent(metrics.systems.active, metrics.systems.total)"
            >
                <span class="font-semibold text-success-fg">{{ metrics.systems.active }}</span> active
                <template v-if="metrics.systems.underMaintenance"> · <span class="text-warning-fg">{{ metrics.systems.underMaintenance }}</span> in maintenance</template>
            </StatTile>
            <StatTile
                v-if="metrics.access"
                label="Access Grants"
                :value="metrics.access.grants"
                icon="key"
                tone="primary"
                :progress="percent(metrics.access.usersWithAccess, metrics.access.usersWithAccess + metrics.access.usersWithoutAccess)"
            >
                <span class="font-semibold text-success-fg">{{ metrics.access.usersWithAccess }}</span> people with access ·
                {{ metrics.access.usersWithoutAccess }} without
            </StatTile>
            <StatTile v-if="metrics.logins" label="Login Activity" :value="metrics.logins.today ?? '—'" icon="activity" tone="info">
                logins today
                <template v-if="metrics.logins.failedToday"> · <span class="font-semibold text-danger-fg">{{ metrics.logins.failedToday }} failed</span></template>
                <template v-if="metrics.logins.activeSessions !== null">
                    · <Link href="/admin/sessions" class="font-semibold text-link hover:underline">{{ metrics.logins.activeSessions }} active now</Link>
                </template>
            </StatTile>
        </div>

        <!-- Needs attention: what to act on, each with the page that settles it -->
        <section aria-labelledby="admin-attention-heading" class="rounded-lg border border-border bg-surface p-5 sm:p-6">
            <Deferred data="attention">
                <template #fallback>
                    <h2 id="admin-attention-heading" class="text-lg font-semibold text-text">Needs attention</h2>
                    <div class="mt-4 space-y-4" role="status" aria-label="Checking what needs attention">
                        <div v-for="n in 2" :key="n" class="flex items-center gap-4">
                            <Skeleton class="h-6 w-20 shrink-0" />
                            <div class="min-w-0 flex-1 space-y-2">
                                <Skeleton class="h-4 w-56 max-w-full" />
                                <Skeleton class="h-3 w-96 max-w-full" />
                            </div>
                        </div>
                    </div>
                </template>

                <div class="flex items-center justify-between gap-3">
                    <h2 id="admin-attention-heading" class="text-lg font-semibold text-text">Needs attention</h2>
                    <span v-if="attention?.length" class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="problemCount ? 'bg-danger-bg text-danger-fg' : 'bg-warning-bg text-warning-fg'">
                        {{ attention.length }} open
                    </span>
                </div>
                <ul v-if="attention?.length" class="stagger mt-2 divide-y divide-border">
                    <li v-for="item in attention" :key="item.key" class="flex items-center gap-4 py-3">
                        <span class="w-20 shrink-0 rounded-md py-1 text-center text-xs font-semibold uppercase" :class="attentionKinds[item.kind]?.class">
                            {{ attentionKinds[item.kind]?.label }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-text">{{ item.title }}</span>
                            <span class="block truncate text-xs text-text-muted" :title="item.meta">{{ item.meta }}</span>
                        </span>
                        <Link
                            :href="item.href"
                            class="shrink-0 rounded-md border border-border px-3.5 py-2 text-sm font-semibold text-link transition-colors hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                        >
                            {{ item.action }}<span class="sr-only">: {{ item.title }}</span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="mt-3 flex items-center gap-2.5 text-sm text-text-muted">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-success-bg text-success-fg" aria-hidden="true"><Icon name="checkCircle" size="sm" /></span>
                    All clear. Nothing needs your attention.
                </p>
            </Deferred>
        </section>

        <!-- Login trend + access by system, one height -->
        <div v-if="dashboard.loginTrend || dashboard.accessBySystem" class="grid gap-4" :class="{ 'xl:grid-cols-2': bothCharts }">
            <Card v-if="dashboard.loginTrend" title="Login Trend" description="Sign-ins per day, last 14 days" icon="activity" class="min-w-0">
                <SimpleChart
                    type="line"
                    :labels="dashboard.loginTrend.labels"
                    :values="dashboard.loginTrend.values"
                    label="Sign-ins"
                    :height="chartHeight"
                    :summary="`Sign-ins per day over the last 14 days; ${dashboard.loginTrend.values.reduce((a, b) => a + b, 0)} in total.`"
                />
            </Card>
            <Card v-if="dashboard.accessBySystem" title="Access by System" description="People with a role in each system" icon="chartBar" class="min-w-0">
                <SimpleChart
                    type="bar"
                    :labels="dashboard.accessBySystem.labels"
                    :values="dashboard.accessBySystem.values"
                    label="People with access"
                    :height="chartHeight"
                    summary="Number of people with a role in each system, most first."
                />
            </Card>
        </div>

        <!-- Recent admin activity: one line per entry -->
        <Card v-if="dashboard.recentActivity" title="Recent Admin Activity" icon="clipboard">
            <template #actions>
                <Link href="/admin/audit-logs" class="text-sm font-medium text-link hover:text-primary-hover">View audit log</Link>
            </template>
            <EmptyState v-if="!dashboard.recentActivity.length" icon="clipboard" title="No activity yet" description="Changes made by administrators will be listed here." />
            <ul v-else class="divide-y divide-border">
                <li
                    v-for="entry in dashboard.recentActivity"
                    :key="entry.id"
                    class="grid gap-x-4 gap-y-1 py-2.5 text-sm sm:grid-cols-[13rem_minmax(0,1fr)_auto] sm:items-center"
                >
                    <span class="min-w-0"><Badge tone="info">{{ entry.event }}</Badge></span>
                    <span class="min-w-0 truncate text-text" :title="entry.description">{{ entry.description }}</span>
                    <span class="text-xs whitespace-nowrap text-text-muted sm:text-right">
                        <span :title="entry.actor_label || undefined">{{ entry.actor }}</span> ·
                        <time :datetime="entry.created_at">{{ formatDateTime(entry.created_at) }}</time>
                    </span>
                </li>
            </ul>
        </Card>
    </div>
</template>
