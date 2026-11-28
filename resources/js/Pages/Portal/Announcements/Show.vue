<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PortalLayout from '../../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import AnnouncementBody from '../../../Components/Announcements/AnnouncementBody.vue';
import { formatDate } from '../../../Utils/datetime';

/**
 * One live announcement: the article (summary as the lead, then the body)
 * beside a short list of other announcements to read next.
 */
defineOptions({ layout: PortalLayout });

defineProps({
    announcement: { type: Object, required: true },
    more: { type: Array, default: () => [] },
});

const print = () => window.print();
</script>

<template>
    <Head :title="announcement.title" />

    <PageHeader
        title="Announcement"
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Announcements', href: '/announcements' }, { label: announcement.title }]"
    />

    <div class="grid gap-6 lg:grid-cols-12">
        <article class="overflow-hidden rounded-xl border border-border bg-surface lg:col-span-8 print:border-0">
            <header class="border-b border-border px-5 py-6 sm:px-8" :class="announcement.featured ? 'bg-info-bg/40' : 'bg-surface-muted/50'">
                <div class="flex items-start gap-4">
                    <span class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-full sm:flex print:hidden" :class="announcement.featured ? 'bg-primary text-white' : 'bg-info-bg text-link'" aria-hidden="true">
                        <Icon name="megaphone" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div v-if="announcement.featured" class="mb-2"><Badge tone="info">Featured</Badge></div>
                        <h2 class="text-2xl leading-tight font-semibold text-balance text-text">{{ announcement.title }}</h2>
                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-text-muted">
                            <span class="inline-flex items-center gap-1.5"><Icon name="calendar" size="sm" /><time :datetime="announcement.publish_at">{{ formatDate(announcement.publish_at) }}</time></span>
                            <span v-if="announcement.author" class="inline-flex items-center gap-1.5"><Icon name="user" size="sm" />{{ announcement.author }}</span>
                            <span class="inline-flex items-center gap-1.5"><Icon name="clock" size="sm" />{{ announcement.reading_minutes }} min read</span>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 rounded-md p-2 text-text-muted hover:bg-surface hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring print:hidden"
                        aria-label="Print this announcement"
                        title="Print"
                        @click="print"
                    >
                        <Icon name="printer" size="sm" />
                    </button>
                </div>
            </header>

            <div class="px-5 py-6 sm:px-8 sm:py-8">
                <p v-if="announcement.summary" class="mb-6 text-lg leading-relaxed font-medium text-text">{{ announcement.summary }}</p>
                <div class="max-w-prose">
                    <AnnouncementBody :body="announcement.body" />
                </div>
            </div>
        </article>

        <aside class="space-y-4 lg:col-span-4 print:hidden" aria-labelledby="more-announcements-heading">
            <section class="rounded-xl border border-border bg-surface p-5">
                <h2 id="more-announcements-heading" class="text-sm font-semibold text-text">More announcements</h2>
                <ul v-if="more.length" class="mt-3 divide-y divide-border">
                    <li v-for="other in more" :key="other.id">
                        <Link :href="`/announcements/${other.slug}`" class="group block rounded-sm py-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                            <span class="block text-sm font-medium text-text group-hover:text-link">{{ other.title }}</span>
                            <span v-if="other.excerpt" class="mt-1 line-clamp-2 block text-xs leading-5 text-text-muted">{{ other.excerpt }}</span>
                            <time :datetime="other.publish_at" class="mt-1 block text-2xs text-text-muted">{{ formatDate(other.publish_at) }}</time>
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else inline icon="megaphone" title="No other announcements right now" class="mt-3" />
                <Link href="/announcements" class="mt-3 inline-flex items-center gap-1.5 rounded-sm text-sm font-medium text-link hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                    <Icon name="arrowLeft" size="sm" />All announcements
                </Link>
            </section>
        </aside>
    </div>
</template>
