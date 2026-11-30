<script setup>
import { computed, ref } from 'vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PortalLayout from '../../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import AnnouncementBody from '../../../Components/Announcements/AnnouncementBody.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import { formatDate } from '../../../Utils/datetime';
import { parseAnnouncement } from '../../../Utils/announcementMarkup';

/**
 * One live announcement: the article (summary as the lead, then the body)
 * beside an "On this page" list when the body has sections, and a short
 * list of other announcements to read next.
 */
defineOptions({ layout: PortalLayout });

const props = defineProps({
    announcement: { type: Object, required: true },
    more: { type: Array, default: () => [] },
});

const print = () => window.print();

const headings = computed(() => parseAnnouncement(props.announcement.body).headings);

const copied = ref(false);
let copiedTimer = null;

const copyLink = async () => {
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
        window.clearTimeout(copiedTimer);
        copiedTimer = window.setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard blocked (insecure origin or permission): the address bar still has the link.
    }
};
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
                    <div class="flex shrink-0 items-center gap-1 print:hidden">
                        <Tooltip :label="copied ? 'Link copied' : 'Copy link'">
                            <button
                                type="button"
                                class="rounded-md p-2 hover:bg-surface hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                :class="copied ? 'text-success-fg' : 'text-text-muted'"
                                aria-label="Copy a link to this announcement"
                                @click="copyLink"
                            >
                                <Icon :name="copied ? 'check' : 'copy'" size="sm" />
                            </button>
                        </Tooltip>
                        <Tooltip label="Print">
                            <button
                                type="button"
                                class="rounded-md p-2 text-text-muted hover:bg-surface hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                                aria-label="Print this announcement"
                                @click="print"
                            >
                                <Icon name="printer" size="sm" />
                            </button>
                        </Tooltip>
                    </div>
                    <span class="sr-only" aria-live="polite">{{ copied ? 'Link copied' : '' }}</span>
                </div>
            </header>

            <div class="px-5 py-6 sm:px-8 sm:py-8">
                <p v-if="announcement.summary" class="mb-6 border-b border-border pb-6 text-lg leading-relaxed font-medium text-pretty text-text">{{ announcement.summary }}</p>
                <div class="max-w-prose">
                    <AnnouncementBody :body="announcement.body" />
                </div>
            </div>
        </article>

        <aside class="space-y-3 lg:col-span-4 print:hidden" aria-labelledby="more-announcements-heading">
            <nav v-if="headings.length > 1" class="rounded-xl border border-border bg-surface p-5" aria-labelledby="on-this-page-heading">
                <h2 id="on-this-page-heading" class="text-sm font-semibold text-text">On this page</h2>
                <ol class="mt-3 space-y-1 text-sm">
                    <li v-for="heading in headings" :key="heading.id" :class="{ 'pl-4': heading.level === 3 }">
                        <a :href="`#${heading.id}`" class="block rounded-md px-2 py-1 text-text-muted hover:bg-surface-muted hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">{{ heading.text }}</a>
                    </li>
                </ol>
            </nav>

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
