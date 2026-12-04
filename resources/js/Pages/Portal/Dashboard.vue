<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Deferred, Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Skeleton from '@cscro8/ui/Components/UI/Skeleton.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import ReleaseNotes from '../../Components/Portal/ReleaseNotes.vue';
import { formatDate, formatDateTime } from '../../Utils/datetime';
import { greetingName } from '../../Composables/useSplash';
import { useInstallApp } from '../../Composables/useInstallApp';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import WelcomeBanner from '../../Components/Portal/WelcomeBanner.vue';
import GettingStartedCard from '../../Components/Portal/GettingStartedCard.vue';
import DashboardTipCard from '../../Components/Portal/DashboardTipCard.vue';
import SystemDirectory from '../../Components/Portal/SystemDirectory.vue';
import MiniCalendar from '../../Components/Portal/MiniCalendar.vue';
import OutThisWeekCard from '../../Components/Portal/OutThisWeekCard.vue';

/**
 * The portal home, laid out as a command center: the welcome banner and the
 * At a glance stat strip on top; then "Needs your attention" and the Systems
 * Directory in a card (three across), beside a side column with what's
 * coming up (a month calendar and the next 7 days), announcements and system
 * status. What's New pops up once per release.
 */
defineOptions({ layout: PortalLayout });

const props = defineProps({
    whatsNew: { type: Object, default: null },
    // Needs your attention (a deferred prop): [{ key, group, kind, title, meta, href, action, count, waiting, flag }]. null while it loads; [] once loaded with nothing waiting, which hides the card.
    attention: { type: Array, default: null },
    glance: { type: Array, default: null },
    shortcuts: { type: Array, default: () => [] },
    activities: { type: Object, default: null },
    // Who in the person's division is on approved leave in the next 7 days; null without an employee record or division.
    outThisWeek: { type: Object, default: null },
    gettingStarted: { type: Object, default: null },
    // The Tip card (a deferred prop): [{ key, title, body, href, action }], in today's order.
    tips: { type: Array, default: null },
    directory: { type: Object, required: true },
    division: { type: String, default: null },
    announcements: { type: Array, required: true },
    maintenanceNotices: { type: Array, required: true },
    welcomeMessage: { type: String, default: null },
    userDivision: { type: String, default: null },
});

// Install IMIS as an app: offered once per device, where the browser can.
const INSTALL_DISMISSED_KEY = 'imis-install-offer-dismissed';
const { canInstall, install } = useInstallApp();
const installDismissed = ref(typeof localStorage !== 'undefined' && localStorage.getItem(INSTALL_DISMISSED_KEY) === '1');
const offerInstall = computed(() => canInstall.value && !installDismissed.value);
const dismissInstall = () => {
    installDismissed.value = true;
    localStorage.setItem(INSTALL_DISMISSED_KEY, '1');
};
const installFromCard = async () => {
    if (await install()) dismissInstall();
};

// "What's New": pops up once for the latest unseen release.
const whatsNewOpen = ref(Boolean(props.whatsNew));
const dismissWhatsNew = () => {
    whatsNewOpen.value = false;
    router.post('/whats-new/seen', {}, { preserveScroll: true, preserveState: true });
};

const tileTones = {
    info: 'bg-info-bg text-link',
    success: 'bg-success-bg text-success-fg',
    warning: 'bg-warning-bg text-warning-fg',
    danger: 'bg-danger-bg text-danger-fg',
};

// At a glance: columns follow the number of tiles so every row is full.
const glanceColumns = {
    1: 'lg:grid-cols-1',
    2: 'lg:grid-cols-2',
    3: 'lg:grid-cols-3',
    4: 'lg:grid-cols-4',
    5: 'lg:grid-cols-5',
    6: 'lg:grid-cols-3',
};
const glanceGrid = computed(() => glanceColumns[Math.min(props.glance?.length ?? 4, 6)] ?? 'lg:grid-cols-4');

// Needs your attention: an icon and tone per kind of item (named for screen readers).
const attentionKinds = {
    approve: { label: 'To approve', icon: 'checkCircle', class: 'bg-warning-bg text-warning-fg' },
    review: { label: 'To check', icon: 'clipboard', class: 'bg-info-bg text-info-fg' },
    sign: { label: 'To sign', icon: 'pencil', class: 'bg-success-bg text-success-fg' },
    returned: { label: 'Sent back', icon: 'exclamation', class: 'bg-danger-bg text-danger-fg' },
};

// "For others" and "Your own", each already sorted (urgent, then longest waiting).
const ATTENTION_SHOWN = 6;
const attentionExpanded = ref(false);
const attentionTotal = computed(() => (props.attention ?? []).reduce((sum, item) => sum + (item.count ?? 1), 0));
const attentionGroups = computed(() => {
    const items = props.attention ?? [];
    const visible = attentionExpanded.value ? items : items.slice(0, ATTENTION_SHOWN);

    return [
        { key: 'others', title: 'For others', items: visible.filter((item) => item.group === 'others') },
        { key: 'own', title: 'Your own', items: visible.filter((item) => item.group === 'own') },
    ].filter((group) => group.items.length);
});
const attentionHidden = computed(() => Math.max(0, (props.attention?.length ?? 0) - ATTENTION_SHOWN));
const waitingLabel = (days) => (days === 0 ? 'Since today' : days === 1 ? 'Waiting 1 day' : `Waiting ${days} days`);

// Something new in the bell (e.g. a leave application to approve): refresh the list.
const refreshAttention = () => router.reload({ only: ['attention'] });
onMounted(() => window.addEventListener('imis:notifications-arrived', refreshAttention));
onBeforeUnmount(() => window.removeEventListener('imis:notifications-arrived', refreshAttention));

// Coming up: a date chip per item (today, holidays and the rest look different).
const parseDate = (iso) => {
    const [year, month, day] = iso.split('-').map(Number);
    return new Date(year, month - 1, day);
};
const chip = (item) => {
    const date = parseDate(item.date);
    return { top: item.today ? 'Today' : date.toLocaleDateString(undefined, { weekday: 'short' }), day: date.getDate() };
};
const chipClass = (item) => {
    if (item.type === 'holiday') return 'bg-danger-bg text-danger-fg';
    return item.today ? 'bg-primary text-white' : 'bg-info-bg text-link';
};
const details = (item) => (item.type === 'holiday' ? item.kind : [item.time, item.venue].filter(Boolean).join(' · '));
const COMING_UP_LIMIT = 5;

const page = usePage();
const user = computed(() => page.props.auth.user);

// "Needs your attention" loads after the page. To keep its skeleton from flashing for people who usually
// have nothing waiting, remember (in this browser) how many items there were last time: with none, the
// card stays out until the items arrive; first time, or last time with items, the skeleton shows.
const attentionMemoryKey = `imis:attention-count:${page.props.auth.user.id}`;
const lastAttentionCount = (() => {
    try {
        const stored = window.localStorage.getItem(attentionMemoryKey);
        return stored === null ? null : Number(stored);
    } catch {
        return null;
    }
})();
watch(
    () => props.attention,
    (items) => {
        if (!Array.isArray(items)) return;
        try {
            window.localStorage.setItem(attentionMemoryKey, String(items.length));
        } catch {
            // Storage unavailable: the skeleton simply shows each time.
        }
    },
    { immediate: true },
);
const showAttention = computed(() => (props.attention == null ? lastAttentionCount !== 0 : props.attention.length > 0));

const greeting = computed(() => {
    const hour = new Date().getHours();
    const part = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const name = greetingName(user.value);

    return name ? `${part}, ${name}! 👋` : `${part}!`;
});
</script>

<template>
    <Head title="Portal" />

    <div class="space-y-3">
        <WelcomeBanner
            :greeting="greeting"
            :division="userDivision"
            :version="page.props.app?.version"
            :message="welcomeMessage"
            :shortcuts="shortcuts"
        />

        <div
            v-if="offerInstall"
            class="flex flex-col gap-4 rounded-lg border border-border bg-surface p-4 sm:flex-row sm:items-center"
            role="region"
            aria-label="Install IMIS"
        >
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-info-bg text-link" aria-hidden="true"><Icon name="download" /></span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-text">Install IMIS on this computer</p>
                <p class="text-sm text-text-muted">Open IMIS from your desktop or Start menu in its own window, like any other app.</p>
            </div>
            <div class="flex gap-2">
                <Button variant="ghost" size="sm" @click="dismissInstall">Not now</Button>
                <Button variant="primary" size="sm" icon="download" @click="installFromCard">Install</Button>
            </div>
        </div>

        <Deferred data="glance">
            <template #fallback>
                <div class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border lg:grid-cols-4" role="status" aria-label="Loading your summary">
                    <div v-for="n in 4" :key="n" class="flex items-center gap-3.5 bg-surface px-5 py-4">
                        <Skeleton class="h-10 w-10 shrink-0" />
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <Skeleton class="h-3 w-20 max-w-full" />
                            <Skeleton class="h-4 w-24 max-w-full" />
                        </div>
                    </div>
                    <span class="sr-only">Loading your summary…</span>
                </div>
            </template>

            <!--
                At a glance as one stat strip: a single card split by hairline
                dividers (gap-px over the border colour, so they follow any wrap),
                each tile two lines: the label, then the figure with its hint.
            -->
            <section
                v-if="glance?.length"
                aria-label="At a glance"
                class="stagger grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border [&>*:last-child:nth-child(odd)]:col-span-2 lg:[&>*:last-child:nth-child(odd)]:col-span-1"
                :class="glanceGrid"
            >
                <Link
                    v-for="tile in glance"
                    :key="tile.key"
                    :href="tile.href"
                    class="group flex min-w-0 items-center gap-3.5 bg-surface px-5 py-4 transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-inset"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md transition-transform duration-200 group-hover:scale-105" :class="tileTones[tile.tone]" aria-hidden="true">
                        <Icon :name="tile.icon" size="sm" />
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-xs text-text-muted">{{ tile.label }}</span>
                        <span class="mt-0.5 flex items-baseline gap-1.5">
                            <span class="text-xl leading-tight font-semibold text-text tabular-nums">{{ tile.value }}</span>
                            <span class="truncate text-xs text-text-muted">{{ tile.hint }}</span>
                        </span>
                    </span>
                </Link>
            </section>
        </Deferred>

        <div class="grid items-start gap-3 lg:grid-cols-3">
            <div class="min-w-0 space-y-3 lg:col-span-2">
                <!-- One-time setup still to do (signature, PDS, fingerprint); gone once done. -->
                <GettingStartedCard v-if="gettingStarted" :checklist="gettingStarted" />

                <!-- Needs your attention: what is waiting on you, each with the page that settles it.
                     Hidden once loaded with nothing waiting; while loading, its skeleton shows unless last time there was nothing. -->
                <section v-if="showAttention" aria-labelledby="attention-heading" class="rounded-lg border border-border bg-surface p-5 sm:p-6">
                    <Deferred data="attention">
                        <template #fallback>
                            <h2 id="attention-heading" class="text-lg font-semibold text-text">Needs your attention</h2>
                            <div class="mt-4 space-y-4" role="status" aria-label="Loading what needs your attention">
                                <div v-for="n in 3" :key="n" class="flex items-center gap-4">
                                    <Skeleton class="h-6 w-20 shrink-0" />
                                    <div class="min-w-0 flex-1 space-y-2">
                                        <Skeleton class="h-4 w-56 max-w-full" />
                                        <Skeleton class="h-3 w-72 max-w-full" />
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="flex items-center justify-between gap-3">
                            <h2 id="attention-heading" class="text-lg font-semibold text-text">Needs your attention</h2>
                            <span v-if="attentionTotal" class="rounded-full bg-danger-bg px-2.5 py-0.5 text-xs font-semibold text-danger-fg">
                                {{ attentionTotal }} {{ attentionTotal === 1 ? 'item' : 'items' }}
                            </span>
                        </div>
                        <div class="mt-2 space-y-3">
                            <div v-for="group in attentionGroups" :key="group.key">
                                <h3 v-if="attentionGroups.length > 1" class="pt-2 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ group.title }}</h3>
                                <ul class="stagger divide-y divide-border">
                                    <li v-for="item in group.items" :key="item.key" class="flex items-center gap-3.5 py-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="attentionKinds[item.kind]?.class">
                                            <Icon :name="attentionKinds[item.kind]?.icon ?? 'info'" size="sm" />
                                            <span class="sr-only">{{ attentionKinds[item.kind]?.label }}:</span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-medium text-text">{{ item.title }}</span>
                                            <span class="flex min-w-0 items-center gap-2 text-xs text-text-muted">
                                                <span v-if="item.flag" class="shrink-0 rounded-full bg-danger-bg px-2 py-px font-semibold text-danger-fg">{{ item.flag }}</span>
                                                <span v-else-if="item.waiting !== null" class="shrink-0">{{ waitingLabel(item.waiting) }}</span>
                                                <span v-if="item.flag || item.waiting !== null" class="shrink-0" aria-hidden="true">·</span>
                                                <span class="truncate">{{ item.meta }}</span>
                                            </span>
                                        </span>
                                        <Link
                                            :href="item.href"
                                            class="group inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1.5 text-sm font-semibold text-link transition-colors hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                        >
                                            {{ item.action }}<span class="sr-only">: {{ item.title }}</span>
                                            <Icon name="arrowRight" size="xs" class="transition-transform group-hover:translate-x-0.5" />
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                            <button
                                v-if="attentionHidden"
                                type="button"
                                class="text-sm font-medium text-link hover:text-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                :aria-expanded="attentionExpanded"
                                @click="attentionExpanded = !attentionExpanded"
                            >
                                {{ attentionExpanded ? 'Show fewer' : `Show all (${attention.length})` }}
                            </button>
                        </div>
                    </Deferred>
                </section>

                <SystemDirectory :directory="directory" :division="division" framed />
            </div>

            <aside class="min-w-0 space-y-3" aria-label="Coming up and notices">
                <!-- Coming up: the next 7 days from the Calendar of Activities (hidden without access). -->
                <Deferred data="activities">
                    <template #fallback>
                        <div class="space-y-4 rounded-lg border border-border bg-surface p-5" role="status" aria-label="Loading what's coming up">
                            <Skeleton class="h-5 w-28" />
                            <Skeleton class="h-48 w-full" />
                            <div v-for="n in 3" :key="n" class="flex gap-3">
                                <Skeleton class="h-11 w-11 shrink-0" />
                                <div class="min-w-0 flex-1 space-y-2">
                                    <Skeleton class="h-4 w-40 max-w-full" />
                                    <Skeleton class="h-3 w-28 max-w-full" />
                                </div>
                            </div>
                        </div>
                    </template>

                    <section v-if="activities" aria-labelledby="coming-up-heading" class="rounded-lg border border-border bg-surface p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 id="coming-up-heading" class="text-base font-semibold text-text">Coming up</h2>
                            <Link href="/activities" class="text-sm font-medium text-link hover:text-primary-hover hover:underline">Open calendar</Link>
                        </div>

                        <!-- The month at a glance, then the next 7 days in detail. -->
                        <MiniCalendar class="mt-3" :month="activities.month" :today="activities.today" />

                        <h3 class="mt-4 border-t border-border pt-4 text-xs font-semibold tracking-wide text-text-muted uppercase">Next 7 days</h3>
                        <ol v-if="activities.items.length" class="mt-3 space-y-3">
                            <li v-for="item in activities.items.slice(0, COMING_UP_LIMIT)" :key="item.key">
                                <Link :href="item.href" class="group flex gap-3 rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                                    <span class="flex w-11 shrink-0 flex-col items-center rounded-md py-1 text-2xs leading-tight font-semibold uppercase" :class="chipClass(item)" aria-hidden="true">
                                        {{ chip(item).top }}
                                        <span class="text-base">{{ chip(item).day }}</span>
                                    </span>
                                    <span class="min-w-0 text-sm">
                                        <span class="block font-medium text-text group-hover:text-link group-hover:underline">{{ item.title }}</span>
                                        <span v-if="details(item)" class="block truncate text-xs text-text-muted">{{ details(item) }}</span>
                                    </span>
                                </Link>
                            </li>
                        </ol>
                        <EmptyState v-else inline icon="calendar" title="Nothing on the calendar for the next 7 days" class="mt-3" />
                        <p v-if="activities.items.length > COMING_UP_LIMIT" class="mt-3 text-xs text-text-muted">
                            and {{ activities.items.length - COMING_UP_LIMIT }} more this week
                        </p>
                    </section>
                </Deferred>

                <!-- Out this week: colleagues in the person's own division on approved leave (names and dates only). -->
                <Deferred data="outThisWeek">
                    <template #fallback>
                        <div class="space-y-3 rounded-lg border border-border bg-surface p-5" role="status" aria-label="Loading who is out this week">
                            <Skeleton class="h-5 w-32" />
                            <div v-for="n in 2" :key="n" class="flex items-center gap-3">
                                <Skeleton class="h-7 w-7 shrink-0 rounded-full" />
                                <Skeleton class="h-4 w-40 max-w-full" />
                            </div>
                        </div>
                    </template>

                    <OutThisWeekCard v-if="outThisWeek" :data="outThisWeek" />
                </Deferred>

                <!-- Tip: one pointer at a time to something in IMIS this person may not know about. -->
                <Deferred data="tips">
                    <template #fallback>
                        <div class="space-y-2 rounded-lg border border-border bg-surface p-5" role="status" aria-label="Loading a tip">
                            <Skeleton class="h-5 w-16" />
                            <Skeleton class="h-4 w-48 max-w-full" />
                            <Skeleton class="h-3 w-full" />
                        </div>
                    </template>

                    <DashboardTipCard v-if="tips?.length" :tips="tips" />
                </Deferred>

                <section aria-labelledby="announcements-heading" class="rounded-lg border border-border bg-surface p-5">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="announcements-heading" class="flex items-center gap-2 text-base font-semibold text-text">
                            <Icon name="megaphone" size="sm" class="text-link" />Announcements
                        </h2>
                        <Link href="/announcements" class="text-sm font-medium text-link hover:text-primary-hover hover:underline">View all</Link>
                    </div>
                    <ul v-if="announcements.length" class="mt-3 space-y-2">
                        <li v-for="announcement in announcements" :key="announcement.id">
                            <Link
                                :href="`/announcements/${announcement.slug}`"
                                class="group block rounded-lg border p-3 transition-colors hover:border-primary/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                :class="announcement.featured ? 'border-info-border bg-info-bg/40' : 'border-border hover:bg-surface-muted/50'"
                            >
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-muted">
                                    <span v-if="announcement.featured" class="rounded-full bg-info-bg px-2 py-0.5 text-2xs font-semibold text-info-fg">Featured</span>
                                    <time :datetime="announcement.publish_at">{{ formatDate(announcement.publish_at) }}</time>
                                </span>
                                <span class="mt-1 block text-sm font-semibold text-text group-hover:text-link">{{ announcement.title }}</span>
                                <span v-if="announcement.excerpt || announcement.summary" class="mt-0.5 line-clamp-3 break-words text-sm leading-snug text-text-muted">{{ announcement.excerpt || announcement.summary }}</span>
                                <span class="mt-1.5 inline-flex items-center gap-1 text-xs font-medium text-link">
                                    Read more
                                    <Icon name="arrowRight" size="xs" class="transition-transform group-hover:translate-x-0.5" />
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <EmptyState v-else icon="megaphone" title="No announcements right now" />
                </section>

                <!-- System status: what's under maintenance, or that everything is running. -->
                <section aria-labelledby="status-heading" class="rounded-lg border p-5" :class="maintenanceNotices.length ? 'border-warning-border bg-warning-bg' : 'border-border bg-surface'">
                    <h2 id="status-heading" class="flex items-center gap-2 text-base font-semibold" :class="maintenanceNotices.length ? 'text-warning-fg' : 'text-text'">
                        <Icon :name="maintenanceNotices.length ? 'exclamation' : 'checkCircle'" size="sm" :class="maintenanceNotices.length ? 'text-warning-fg' : 'text-success-fg'" />
                        {{ maintenanceNotices.length ? 'Under maintenance' : 'System status' }}
                    </h2>
                    <ul v-if="maintenanceNotices.length" class="mt-2 space-y-2 text-sm text-text">
                        <li v-for="notice in maintenanceNotices" :key="notice.id">
                            <Link :href="`/applications/${notice.id}`" class="font-medium underline">{{ notice.name }}</Link>
                            <span v-if="notice.message"> — {{ notice.message }}</span>
                            <span v-if="notice.since" class="block text-xs text-text-muted">
                                Since <time :datetime="notice.since">{{ formatDateTime(notice.since) }}</time>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-text-muted">All systems are running normally.</p>
                </section>
            </aside>
        </div>
    </div>

    <Modal v-if="whatsNew" :open="whatsNewOpen" title="What's New in IMIS" size="lg" @close="dismissWhatsNew">
        <ReleaseNotes :release="whatsNew" :limit="8" />

        <template #footer>
            <Link href="/whats-new" class="mr-auto self-center text-sm font-medium text-link hover:text-primary-hover">
                All release notes
            </Link>
            <Button data-autofocus @click="dismissWhatsNew">Got it</Button>
        </template>
    </Modal>
</template>
