<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import { formatDate } from '../../Utils/datetime';

/**
 * Listing card for a live announcement (announcements index): the summary
 * and an excerpt of the body, with who posted it and a rough reading time.
 * The full body lives on the detail page. `large` is for featured ones.
 */
const props = defineProps({
    announcement: {
        type: Object,
        required: true,
    },
    large: {
        type: Boolean,
        default: false,
    },
});

// Published within the last week.
const isNew = computed(() => props.announcement.publish_at && Date.now() - new Date(props.announcement.publish_at).getTime() < 7 * 86400000);
</script>

<template>
    <Link
        :href="`/announcements/${announcement.slug}`"
        class="group flex h-full flex-col rounded-xl border p-5 transition duration-200 hover:-translate-y-0.5 hover:border-primary/50 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring motion-reduce:transition-none motion-reduce:hover:translate-y-0"
        :class="announcement.featured ? 'border-info-border bg-info-bg/40' : 'border-border bg-surface'"
    >
        <span class="flex items-center gap-3">
            <span
                class="flex shrink-0 items-center justify-center rounded-full"
                :class="[announcement.featured ? 'bg-primary text-white' : 'bg-info-bg text-link', large ? 'h-11 w-11' : 'h-9 w-9']"
                aria-hidden="true"
            >
                <Icon name="megaphone" :size="large ? 'md' : 'sm'" />
            </span>
            <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-muted">
                <Badge v-if="announcement.featured" tone="info">Featured</Badge>
                <Badge v-if="isNew" tone="success">New</Badge>
                <span class="inline-flex items-center gap-1">
                    <Icon name="calendar" size="xs" />
                    <time :datetime="announcement.publish_at">{{ formatDate(announcement.publish_at) }}</time>
                </span>
            </span>
        </span>

        <span class="block flex-1">
            <span class="mt-3 block font-semibold text-text group-hover:text-link" :class="large ? 'text-xl leading-snug' : 'text-base'">
                {{ announcement.title }}
            </span>
            <span v-if="announcement.summary" class="mt-1.5 block text-sm font-medium text-text-muted">
                {{ announcement.summary }}
            </span>
            <span v-if="announcement.excerpt" class="mt-2 block break-words text-sm leading-6 text-text" :class="large ? 'line-clamp-4' : 'line-clamp-3'">
                {{ announcement.excerpt }}
            </span>
        </span>

        <span class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border pt-3 text-xs text-text-muted">
            <span v-if="announcement.author" class="inline-flex items-center gap-1"><Icon name="user" size="xs" />{{ announcement.author }}</span>
            <span class="inline-flex items-center gap-1"><Icon name="clock" size="xs" />{{ announcement.reading_minutes }} min read</span>
            <span class="ml-auto inline-flex items-center gap-1 font-medium text-link">
                Read more
                <Icon name="arrowRight" size="xs" class="transition-transform group-hover:translate-x-0.5" />
            </span>
        </span>
    </Link>
</template>
