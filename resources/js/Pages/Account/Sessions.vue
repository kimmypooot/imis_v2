<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import AccountLayout from '../../Layouts/AccountLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatDateTime, timeAgo } from '../../Utils/datetime';

defineOptions({ layout: [PortalLayout, AccountLayout] });

/**
 * Account → Where you're signed in. The person's own sessions, so a laptop
 * or a shared office PC that was never signed out can be ended from here.
 * Ending a session also ends "Keep me signed in" everywhere, so nothing
 * can sign itself back in.
 */
const props = defineProps({
    supported: { type: Boolean, default: true },
    sessions: { type: Array, default: () => [] },
    idleMinutes: { type: Number, default: 120 },
});

const others = computed(() => props.sessions.filter((session) => !session.is_current));

const end = async (session) => {
    const ok = await confirm({
        title: `End the ${session.browser} session?`,
        text: 'That browser is signed out right away. Anyone using it would need your password to get back in.',
        confirmText: 'End session',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(`/account/sessions/${session.key}`, { preserveScroll: true });
};

const endOthers = async () => {
    const ok = await confirm({
        title: 'Sign out everywhere else?',
        text: 'Every other browser and device is signed out right away, including any set to keep you signed in. This one stays signed in.',
        confirmText: 'Sign out others',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete('/account/sessions', { preserveScroll: true });
};
</script>

<template>
    <Head title="Where you're signed in" />

    <PageHeader
        title="Where you're signed in"
        description="The browsers and devices signed in to your account right now."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Where you\'re signed in' }]"
    />

    <div class="max-w-5xl space-y-3">
        <Alert v-if="!supported" tone="warning">
            Session details are not available on this server, so only the administrator can end sessions.
        </Alert>

        <Card
            v-else
            title="Your sessions"
            icon="desktop"
            :description="`A session that has been quiet for ${idleMinutes} minutes ends by itself and is not listed.`"
        >
            <template v-if="others.length" #actions>
                <Button variant="outline" size="sm" @click="endOthers">
                    <Icon name="logout" size="sm" />
                    Sign out everywhere else
                </Button>
            </template>

            <EmptyState v-if="!sessions.length" icon="desktop" title="No sessions found" description="Sign in again to see this browser here." />

            <ul v-else class="divide-y divide-border">
                <li v-for="session in sessions" :key="session.key" class="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-info-bg text-link" aria-hidden="true">
                        <Icon name="desktop" size="sm" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-text">
                            <span class="truncate" :title="session.user_agent ?? ''">{{ session.browser }}</span>
                            <Badge v-if="session.is_current" tone="success">This browser</Badge>
                        </p>
                        <p class="text-xs text-text-muted">
                            {{ session.ip_address ?? 'Unknown address' }}
                            ·
                            <template v-if="session.signed_in_at">
                                Signed in <time :datetime="session.signed_in_at">{{ formatDateTime(session.signed_in_at) }}</time>
                                ·
                            </template>
                            Last active {{ timeAgo(session.last_activity) }}
                        </p>
                    </div>
                    <Button v-if="!session.is_current" variant="outline" size="sm" @click="end(session)">
                        <Icon name="logout" size="sm" />
                        End session
                    </Button>
                </li>
            </ul>
        </Card>

        <p class="rounded-lg bg-surface-muted p-3 text-xs text-text-muted">
            Don't recognise a session? End it, then change your password. If you used a shared computer, ending its session here is the same as signing out there.
        </p>
    </div>
</template>
