<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import AccountLayout from '../../Layouts/AccountLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import PasswordChangeForm from '../../Components/Account/PasswordChangeForm.vue';

defineOptions({ layout: [PortalLayout, AccountLayout] });

defineProps({
    requirements: { type: Array, default: () => [] },
    // Sent here by password expiry (System Settings → Security).
    expired: { type: Boolean, default: false },
    expiryDays: { type: Number, default: 0 },
    // Sent here because a Super Administrator set their password.
    setByAdmin: { type: Boolean, default: false },
});

const tips = [
    { icon: 'key', text: 'Use a passphrase: several unrelated words are long and easy to remember.' },
    { icon: 'shield', text: 'Never reuse a password from another site or service.' },
    { icon: 'eye', text: 'IMIS staff will never ask you for your password, by email or in person.' },
];
</script>

<template>
    <Head title="Change password" />

    <PageHeader
        title="Change password"
        description="Choose a new password for your IMIS account."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Change password' }]"
    />

    <div class="max-w-5xl">
        <Alert v-if="setByAdmin" tone="warning" class="mb-3">
            An administrator set your password. Choose a new one of your own to continue using IMIS; use the one you were given as your current password.
        </Alert>
        <Alert v-else-if="expired" tone="warning" class="mb-3">
            Your password is more than {{ expiryDays }} days old. Choose a new one to continue using IMIS.
        </Alert>

        <div class="grid gap-3 xl:grid-cols-[minmax(0,1fr)_17rem]">
            <Card title="Update your password" icon="lock" description="You'll stay signed in on this device.">
                <PasswordChangeForm id-prefix="account-password" :requirements="requirements" />
            </Card>

            <!-- Side guidance: the brand-tinted tips panel. -->
            <aside class="self-start rounded-lg border border-info-border bg-info-bg p-6" aria-label="Password tips">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-link">
                    <Icon name="shield" size="sm" />
                    Staying secure
                </h2>
                <ul class="mt-4 space-y-4">
                    <li v-for="tip in tips" :key="tip.text" class="flex gap-3 text-sm leading-relaxed text-text-muted">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-surface text-link" aria-hidden="true">
                            <Icon :name="tip.icon" size="xs" />
                        </span>
                        {{ tip.text }}
                    </li>
                </ul>
            </aside>
        </div>
    </div>
</template>
