<script setup>
import { computed, ref } from 'vue';
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import FilterButtons from '@cscro8/ui/Components/UI/FilterButtons.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { dayGroup, formatDateTime, timeAgo } from '../../Utils/datetime';
import { notificationIcon } from '../../Utils/notificationKinds';

defineOptions({ layout: PortalLayout });

/**
 * Your notifications (the top-bar bell). Opening one marks it read and
 * takes you to what it's about; each can also be marked read or unread on
 * the spot. Loads 30 at a time as you scroll (Inertia::scroll), grouped by
 * day, filtered on the server by kind and to unread.
 */
const props = defineProps({
    // Paginated: { data: [{ id, kind, kind_label, title, message, read, created_at }] }.
    notifications: { type: Object, required: true },
    // The kinds you have notifications of: [{ key, label, count }].
    kinds: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
    unread: { type: Number, default: 0 },
});

// Marked read/unread here since the page loaded: id → read.
const toggled = ref({});
const isRead = (notification) => toggled.value[notification.id] ?? notification.read;

const toggleRead = (notification) => {
    const next = !isRead(notification);
    toggled.value = { ...toggled.value, [notification.id]: next };
    router.patch(`/notifications/${notification.id}/read`, {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['unread'],
        onError: () => {
            toggled.value = { ...toggled.value, [notification.id]: !next };
        },
    });
};

const readAll = () => router.post('/notifications/read-all', {}, { preserveScroll: true });

// Filters live in the address (?kind=leave&unread=1), so they survive a refresh.
const applyFilters = (changes) => {
    const next = { ...props.filters, ...changes };
    router.get('/notifications', { kind: next.kind || undefined, unread: next.unread ? 1 : undefined }, { preserveScroll: true, replace: true });
};

const readFilter = computed({
    get: () => (props.filters.unread ? 'unread' : 'all'),
    set: (value) => applyFilters({ unread: value === 'unread' }),
});
const kindFilter = computed({
    get: () => props.filters.kind ?? 'all',
    set: (value) => applyFilters({ kind: value === 'all' ? null : value }),
});
const kindOptions = computed(() => [
    { value: 'all', label: 'All kinds' },
    ...props.kinds.map((kind) => ({ value: kind.key, label: kind.label, count: kind.count })),
]);
const filtered = computed(() => Boolean(props.filters.kind || props.filters.unread));

const order = ['Today', 'Yesterday', 'This week', 'Earlier'];
const groups = computed(() =>
    order
        .map((label) => ({ label, items: props.notifications.data.filter((notification) => dayGroup(notification.created_at) === label) }))
        .filter((group) => group.items.length),
);
</script>

<template>
    <Head title="Notifications" />

    <PageHeader
        title="Notifications"
        description="Updates on your requests and anything waiting for your action."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Notifications' }]"
    >
        <template #actions>
            <Button v-if="unread" variant="secondary" @click="readAll"><Icon name="check" size="sm" />Mark all as read</Button>
            <Button variant="outline" href="/account/notifications"><Icon name="cog" size="sm" />Settings</Button>
        </template>
    </PageHeader>

    <div v-if="notifications.data.length || filtered" class="max-w-4xl space-y-6">
        <div class="flex flex-wrap items-center gap-3">
            <FilterButtons v-model="readFilter" variant="pills" label="Read or unread" :options="[{ value: 'all', label: 'All' }, { value: 'unread', label: 'Unread', count: unread }]" />
            <FilterButtons v-if="kinds.length > 1" v-model="kindFilter" variant="pills" label="Kind of notification" :options="kindOptions" />
        </div>

        <InfiniteScroll v-if="notifications.data.length" data="notifications" class="space-y-6">
            <section v-for="group in groups" :key="group.label" :aria-label="group.label">
                <h2 class="mb-2 px-1 text-2xs font-semibold tracking-wide text-text-muted uppercase">{{ group.label }}</h2>
                <ul class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface">
                    <li v-for="notification in group.items" :key="notification.id" class="flex items-stretch" :class="isRead(notification) ? '' : 'bg-info-bg/40'">
                        <a
                            :href="`/notifications/${notification.id}`"
                            class="group flex min-w-0 flex-1 items-start gap-4 p-4 transition-colors hover:bg-surface-muted focus:outline-none focus-visible:bg-surface-muted focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus-ring"
                        >
                            <span
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
                                :class="isRead(notification) ? 'bg-surface-muted text-text-muted' : 'bg-info-bg text-link'"
                                aria-hidden="true"
                            >
                                <Icon :name="notificationIcon(notification.kind)" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span v-if="notification.kind_label" class="block text-2xs font-semibold tracking-wide text-text-muted uppercase">{{ notification.kind_label }}</span>
                                <span class="block text-sm text-text" :class="isRead(notification) ? '' : 'font-semibold'">
                                    {{ notification.title }}<span v-if="!isRead(notification)" class="sr-only"> (unread)</span>
                                </span>
                                <span v-if="notification.message" class="mt-0.5 block text-sm leading-relaxed text-text-muted">{{ notification.message }}</span>
                            </span>
                            <time :datetime="notification.created_at" :title="formatDateTime(notification.created_at)" class="shrink-0 text-xs text-text-muted">{{ timeAgo(notification.created_at) }}</time>
                        </a>
                        <button
                            type="button"
                            class="flex w-12 shrink-0 items-center justify-center text-text-muted transition-colors hover:bg-surface-muted hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus-ring"
                            :title="isRead(notification) ? 'Mark as unread' : 'Mark as read'"
                            @click="toggleRead(notification)"
                        >
                            <span v-if="!isRead(notification)" class="h-2.5 w-2.5 rounded-full bg-primary" aria-hidden="true" />
                            <Icon v-else name="check" size="sm" />
                            <span class="sr-only">{{ isRead(notification) ? 'Mark as unread' : 'Mark as read' }}: {{ notification.title }}</span>
                        </button>
                    </li>
                </ul>
            </section>
        </InfiniteScroll>

        <Card v-else>
            <EmptyState icon="check" :title="filters.unread ? 'You\'re all caught up' : 'Nothing here'" description="No notifications match these filters.">
                <template #action>
                    <button type="button" class="text-sm font-medium text-link hover:underline" @click="applyFilters({ kind: null, unread: false })">Show all notifications</button>
                </template>
            </EmptyState>
        </Card>

        <p class="text-center text-xs text-text-muted">
            Want some by email too? <Link href="/account/notifications" class="text-link hover:underline">Choose in notification settings</Link>.
            Read notifications are cleared after a few months.
        </p>
    </div>

    <Card v-else>
        <EmptyState icon="bell" title="No notifications" description="Updates on your requests, and anything waiting for your action, will show here." />
    </Card>
</template>
