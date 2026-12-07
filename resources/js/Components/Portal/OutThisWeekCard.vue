<script setup>
import { computed } from 'vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';

/**
 * Dashboard card: who in the person's own division is on approved leave in the
 * next 7 days. Only names and dates, never the type of leave or the reason
 * (RA 10173); the full calendar stays where it was.
 */
const props = defineProps({
    // { items: [{ name, photo_url, from, to, today, half_day }], division }
    data: { type: Object, required: true },
});

const LIMIT = 6;

const parse = (iso) => {
    const [year, month, day] = iso.split('-').map(Number);
    return new Date(year, month - 1, day);
};
const short = (iso) => parse(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });

/** "Dec 7", "Dec 7 – 9", or "Dec 30 – Jan 2" when it crosses a month. */
const range = (item) => {
    if (item.from === item.to) return short(item.from);
    const from = parse(item.from);
    const to = parse(item.to);

    return from.getMonth() === to.getMonth()
        ? `${short(item.from)} – ${to.getDate()}`
        : `${short(item.from)} – ${short(item.to)}`;
};

const shown = computed(() => props.data.items.slice(0, LIMIT));
const more = computed(() => props.data.items.length - LIMIT);
</script>

<template>
    <section aria-labelledby="out-this-week-heading" class="rounded-lg border border-border bg-surface p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 id="out-this-week-heading" class="text-base font-semibold text-text">Out this week</h2>
            <span v-if="data.division" class="truncate text-xs text-text-muted">{{ data.division }}</span>
        </div>

        <ul v-if="data.items.length" class="mt-3 space-y-3">
            <li v-for="item in shown" :key="`${item.name}-${item.from}`" class="flex items-center gap-3">
                <UserAvatar :name="item.name" :photo-url="item.photo_url" size="sm" highlight />
                <span class="min-w-0 flex-1 text-sm">
                    <span class="block truncate font-medium text-text">{{ item.name }}</span>
                    <span class="block text-xs text-text-muted">{{ range(item) }}<template v-if="item.half_day"> · half day</template></span>
                </span>
                <StatusBadge v-if="item.today" status="info" label="Today" />
            </li>
        </ul>
        <EmptyState v-else inline icon="calendar" title="No one in your division is on leave in the next 7 days" class="mt-3" />
        <p v-if="more > 0" class="mt-3 text-xs text-text-muted">and {{ more }} more this week</p>
    </section>
</template>
