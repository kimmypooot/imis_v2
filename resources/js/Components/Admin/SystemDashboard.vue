<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { computed, ref } from 'vue';
import { Deferred, Link } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Skeleton from '@cscro8/ui/Components/UI/Skeleton.vue';
import SimpleChart from '../Charts/SimpleChart.vue';
import { formatDateTime } from '../../Utils/datetime';

/**
 * The admin command center, under the page's welcome banner: server
 * status tiles; "Needs attention" beside the last day's security figures; recent
 * changes beside accounts to review; trends on request. `attention` and
 * `status` are deferred (AdminAttention). Each section only appears if the
 * server sent it (permission-scoped).
 */
const props = defineProps({
    // Deferred: null until it arrives. [{ key, kind, title, meta, href, action }].
    attention: { type: Array, default: null },
    // Deferred. [{ label, status, detail, href }].
    status: { type: Array, default: null },
    dashboard: { type: Object, required: true },
});

// Needs attention: the label and colour of each kind of item.
const attentionKinds = {
    problem: { label: 'Problem', class: 'bg-danger-bg text-danger-fg' },
    warning: { label: 'Warning', class: 'bg-warning-bg text-warning-fg' },
    security: { label: 'Security', class: 'bg-danger-bg text-danger-fg' },
    review: { label: 'Review', class: 'bg-info-bg text-info-fg' },
    notice: { label: 'Notice', class: 'bg-surface-muted text-text-muted' },
};
const problemCount = computed(() => (props.attention ?? []).filter((item) => item.kind === 'problem').length);
const statusLooks = {
    ok: { word: 'OK', icon: 'checkCircle', class: 'bg-success-bg text-success-fg' },
    warn: { word: 'Warning', icon: 'exclamation', class: 'bg-warning-bg text-warning-fg' },
    fail: { word: 'Problem', icon: 'exclamation', class: 'bg-danger-bg text-danger-fg' },
};

const securityRows = computed(() => {
    const security = props.dashboard.security;
    if (!security) return [];

    return [
        { label: 'Failed sign-ins', value: security.failed, alert: security.failed > 0, href: '/admin/audit-logs?event=auth.login_failed' },
        { label: 'Lockouts and blocks', value: security.lockouts, alert: security.lockouts > 0, href: '/admin/audit-logs?event=auth.lockout' },
        { label: 'Role and permission changes', value: security.roleChanges, href: '/admin/audit-logs' },
        { label: 'New accounts', value: security.newAccounts, href: '/admin/audit-logs' },
        { label: 'Signed in now', value: security.signedIn, href: '/admin/sessions' },
    ].filter((row) => row.value !== null);
});

const accountRows = computed(() => {
    const accounts = props.dashboard.accounts;
    if (!accounts) return [];

    return [
        { label: 'Active accounts', value: accounts.active },
        { label: 'Never signed in', value: accounts.neverSignedIn },
        { label: `Idle over ${accounts.idleDays} days`, value: accounts.idle },
        { label: 'Super administrators', value: accounts.superAdmins },
    ];
});

const showTrends = ref(false);
// The two charts share one height so their cards line up.
const chartHeight = computed(() => Math.max(260, (props.dashboard.accessBySystem?.labels.length ?? 0) * 26));
const bothCharts = computed(() => Boolean(props.dashboard.loginTrend && props.dashboard.accessBySystem));
</script>

<template>
    <div class="space-y-3">
        <!-- Server status -->
        <Deferred data="status">
            <template #fallback>
                <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-5" role="status" aria-label="Checking server status">
                    <Skeleton v-for="n in 5" :key="n" class="h-20" />
                </div>
            </template>
            <ul v-if="status?.length" class="stagger grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
                <li v-for="tile in status" :key="tile.label" class="min-w-0">
                    <Link :href="tile.href" class="flex h-full items-start gap-3 rounded-lg border border-border bg-surface p-4 transition-colors hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="statusLooks[tile.status].class" aria-hidden="true">
                            <Icon :name="statusLooks[tile.status].icon" size="sm" />
                        </span>
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-text">{{ tile.label }}<span class="sr-only">: {{ statusLooks[tile.status].word }}</span></span>
                            <span class="line-clamp-2 text-xs text-text-muted" :title="tile.detail">{{ tile.detail }}</span>
                        </span>
                    </Link>
                </li>
            </ul>
        </Deferred>

        <!-- Work queue beside security -->
        <div class="grid gap-3 xl:grid-cols-12">
            <!-- Needs attention: what to act on, each with the page that settles it -->
            <section aria-labelledby="admin-attention-heading" class="min-w-0 rounded-lg border border-border bg-surface p-5 xl:col-span-8">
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
                                <span class="line-clamp-2 text-xs text-text-muted" :title="item.meta">{{ item.meta }}</span>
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


            <Card v-if="dashboard.security" title="Security" description="Last 24 hours" icon="shield" class="min-w-0 xl:col-span-4">
                <ul class="divide-y divide-border">
                    <li v-for="row in securityRows" :key="row.label">
                        <Link :href="row.href" class="flex items-center justify-between gap-3 py-2.5 text-sm text-text hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                            {{ row.label }}
                            <Badge pill :tone="row.alert ? 'warning' : 'neutral'">{{ row.value }}</Badge>
                        </Link>
                    </li>
                </ul>
            </Card>
        </div>

        <!-- Recent changes beside accounts -->
        <div class="grid gap-3 xl:grid-cols-12">
            <Card v-if="dashboard.recentActivity" title="Recent changes" icon="clipboard" class="min-w-0 xl:col-span-8">
                <template #actions>
                    <Link href="/admin/audit-logs" class="text-sm font-medium text-link hover:text-primary-hover">View audit log</Link>
                </template>
                <EmptyState v-if="!dashboard.recentActivity.length" icon="clipboard" title="No activity yet" description="Changes made by administrators will be listed here." />
                <ul v-else class="divide-y divide-border">
                    <li v-for="entry in dashboard.recentActivity" :key="entry.id" class="py-2.5 text-sm">
                        <p class="flex items-center gap-2">
                            <span class="min-w-0 truncate text-text" :title="entry.description">{{ entry.description }}</span>
                            <Badge v-if="entry.count > 1" pill tone="neutral">+{{ entry.count - 1 }} more</Badge>
                        </p>
                        <p class="text-xs text-text-muted">
                            {{ entry.event }} · <span :title="entry.actor_label || undefined">{{ entry.actor }}</span> ·
                            <time :datetime="entry.created_at">{{ formatDateTime(entry.created_at) }}</time>
                        </p>
                    </li>
                </ul>
            </Card>
            <Card v-if="dashboard.accounts" title="Accounts to review" icon="users" class="min-w-0 xl:col-span-4">
                <template #actions>
                    <Link href="/users" class="text-sm font-medium text-link hover:text-primary-hover">Manage users</Link>
                </template>
                <dl class="divide-y divide-border">
                    <div v-for="row in accountRows" :key="row.label" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                        <dt class="text-text">{{ row.label }}</dt>
                        <dd class="font-semibold text-text tabular-nums">{{ row.value }}</dd>
                    </div>
                </dl>
            </Card>
        </div>

        <!-- Trends, drawn only when asked for -->
        <div v-if="dashboard.loginTrend || dashboard.accessBySystem">
            <Button variant="outline" size="sm" :aria-expanded="showTrends" aria-controls="admin-trends" @click="showTrends = !showTrends">
                <Icon name="chartBar" size="sm" />{{ showTrends ? 'Hide trends' : 'Show trends' }}
            </Button>
        </div>
        <!-- Login trend + access by system, one height -->
        <div v-if="showTrends" id="admin-trends" class="grid gap-3" :class="{ 'xl:grid-cols-2': bothCharts }">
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
            <Card v-if="dashboard.accessBySystem" title="Access by System" description="People with a role, top 12 systems" icon="chartBar" class="min-w-0">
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
    </div>
</template>
