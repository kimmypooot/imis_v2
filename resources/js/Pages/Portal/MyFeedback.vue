<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import AccountLayout from '../../Layouts/AccountLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import FilterTiles from '@cscro8/ui/Components/UI/FilterTiles.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { formatDateTime } from '../../Utils/datetime';

defineOptions({ layout: [PortalLayout, AccountLayout] });

/**
 * What you have sent through "Send feedback", with its status and any
 * replies from the administrators. Only your own, never private notes.
 */
const props = defineProps({
    feedback: { type: Array, required: true },
});

const statusTones = { new: 'info', in_review: 'warning', applied: 'success', resolved: 'success', closed: 'neutral' };

const filter = ref('all');

// One draft per entry; the error shows under the one being sent.
const drafts = ref({});
const sending = ref(null);
const form = useForm({ body: '' });
const send = (item) => {
    sending.value = item.id;
    form.body = drafts.value[item.id] ?? '';
    form.post(`/my/feedback/${item.id}/replies`, { preserveScroll: true, onSuccess: () => delete drafts.value[item.id] });
};
const answered = (item) => item.replies.some((reply) => !reply.mine);

const count = (predicate) => props.feedback.filter(predicate).length;
const stats = computed(() => [
    { key: 'all', label: 'Sent', value: props.feedback.length, icon: 'chat', tone: 'primary' },
    { key: 'open', label: 'Open', value: count((item) => ['new', 'in_review'].includes(item.status)), icon: 'clock', tone: 'warning' },
    { key: 'replied', label: 'Replied', value: count(answered), icon: 'envelope', tone: 'primary' },
    { key: 'done', label: 'Resolved', value: count((item) => ['applied', 'resolved', 'closed'].includes(item.status)), icon: 'check', tone: 'success' },
]);

const matches = {
    all: () => true,
    open: (item) => ['new', 'in_review'].includes(item.status),
    replied: answered,
    done: (item) => ['applied', 'resolved', 'closed'].includes(item.status),
};
const visible = computed(() => props.feedback.filter(matches[filter.value]));

const initial = (name) => (name || '?').trim().charAt(0).toUpperCase();
</script>

<template>
    <Head title="My Feedback" />

    <PageHeader
        title="My Feedback"
        description="Problems, suggestions and comments you sent, and the replies to them."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My Feedback' }]"
    />

    <div v-if="feedback.length" class="space-y-3">
        <!-- Summary tiles double as filters. -->
        <FilterTiles v-model="filter" label="Filter feedback" :options="stats.map((stat) => ({ value: stat.key, label: stat.label, count: stat.value, icon: stat.icon, tone: stat.tone }))" />

        <TransitionGroup v-if="visible.length" tag="div" class="space-y-6" enter-active-class="transition duration-200" enter-from-class="translate-y-1 opacity-0">
            <Card
                v-for="item in visible"
                :id="`feedback-${item.id}`"
                :key="item.id"
                class="scroll-mt-20"
            >
                <template #header>
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-text">{{ item.subject }}</h2>
                        <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-text-muted">
                            <Badge tone="neutral">{{ item.type_label }}</Badge>
                            <span class="inline-flex items-center gap-1">
                                <Icon name="clock" size="xs" />
                                Sent <time :datetime="item.created_at">{{ formatDateTime(item.created_at) }}</time>
                            </span>
                        </p>
                    </div>
                </template>
                <template #actions>
                    <Badge :tone="statusTones[item.status]">{{ item.status_label }}</Badge>
                </template>

                <p class="rounded-md bg-surface-muted p-4 text-sm leading-relaxed whitespace-pre-line text-text">{{ item.message }}</p>

                <div class="mt-6 border-t border-border pt-5">
                    <ul v-if="item.replies.length" class="space-y-4" :aria-label="`Replies to ${item.subject}`">
                        <li v-for="reply in item.replies" :key="reply.id" class="flex gap-3.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white" aria-hidden="true">
                                {{ initial(reply.author) }}
                            </span>
                            <div class="min-w-0 flex-1 rounded-lg rounded-tl-none border border-info-border bg-info-bg p-4">
                                <p class="flex flex-wrap items-baseline gap-x-2 text-xs text-text-muted">
                                    <span class="font-semibold text-text">{{ reply.author }}</span>
                                    <time :datetime="reply.created_at">{{ formatDateTime(reply.created_at) }}</time>
                                </p>
                                <p class="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-text">{{ reply.body }}</p>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="flex items-center gap-2 text-xs text-text-muted">
                        <Icon name="clock" size="xs" />
                        No reply yet. We'll notify you under the bell when there is one.
                    </p>

                    <form v-if="item.status !== 'closed'" class="mt-4 space-y-2" @submit.prevent="send(item)">
                        <label :for="`answer-${item.id}`" class="block text-xs font-medium text-text-muted">Add a reply</label>
                        <Textarea :id="`answer-${item.id}`" v-model="drafts[item.id]" :rows="2" />
                        <InputError v-if="sending === item.id" :message="form.errors.body" />
                        <Button type="submit" size="sm" variant="secondary" :loading="form.processing && sending === item.id" :disabled="!drafts[item.id]?.trim()">Send reply</Button>
                    </form>
                </div>
            </Card>
        </TransitionGroup>

        <Card v-else>
            <EmptyState icon="funnel" title="Nothing matches this filter" description="Pick another tile above to see the rest of your feedback.">
                <template #action>
                    <button type="button" class="text-sm font-medium text-link hover:underline" @click="filter = 'all'">Show everything</button>
                </template>
            </EmptyState>
        </Card>
    </div>

    <Card v-else>
        <EmptyState
            icon="chat"
            title="Nothing sent yet"
            description="Open your account menu and choose Send feedback to share what works, what doesn't, and what you'd like to see."
        />
    </Card>
</template>
