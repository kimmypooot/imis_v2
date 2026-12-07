<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PasswordChangeForm from './PasswordChangeForm.vue';
import { useSignOut } from '../../Composables/useSignOut';

/**
 * The password that must be changed before IMIS can be used: signed in
 * with the legacy IMIS default (12345), set by a Super Administrator, or
 * expired. It opens over the dashboard, behind a
 * blur, and can't be dismissed; signing out is the only other way out.
 * The server holds every other page and action until the password is
 * changed (EnsurePasswordIsCurrent), so this is the face of that rule.
 */
const page = usePage();
const change = computed(() => page.props.passwordChange);
// Opened after mounting, so the Modal sets up its focus trap; the Change
// Password page already is the form.
const mounted = ref(false);
onMounted(() => (mounted.value = true));
const open = computed(() => mounted.value && !!change.value && page.component !== 'Account/Password');

const messages = {
    admin: 'An administrator set your password. Choose a new one of your own before you continue; use the one you were given as your current password.',
    expired: 'Your password is more than {days} days old. Choose a new one before you continue.',
};
const legacy = computed(() => change.value?.reason === 'legacy');
const message = computed(() => (messages[change.value?.reason] ?? '').replace('{days}', change.value?.expiryDays ?? ''));

watch(
    open,
    async (isOpen) => {
        if (isOpen) {
            await nextTick();
            document.getElementById(legacy.value ? 'required-password-new' : 'required-password-current')?.focus();
        }
    },
    { immediate: true },
);

const { signOut: startSignOut } = useSignOut();
const signOut = () => startSignOut(page.props.auth.user);
</script>

<template>
    <Modal :open="open" :dismissible="false" :title="legacy ? 'Secure your account' : 'Change your password'" tone="primary" icon="lock" size="md">
        <Alert v-if="legacy" tone="warning" title="Notice" icon="shield" class="mb-5">
            <p class="text-justify">
                You are currently using the <strong class="font-semibold text-text">default password</strong>. For security reasons, you
                <strong class="font-semibold text-text">must change it</strong> to prevent any
                <strong class="font-semibold text-text">unauthorized access</strong> to your account.
            </p>
        </Alert>
        <div v-else class="mb-5 flex gap-3 rounded-md border border-warning-border bg-warning-bg p-3 text-sm text-text">
            <Icon name="shield" size="sm" class="mt-0.5 shrink-0 text-warning-fg" />
            <p>{{ message }}</p>
        </div>

        <PasswordChangeForm id-prefix="required-password" :requirements="change?.requirements ?? []" submit-label="Change password and continue" :known-password="legacy ? '12345' : ''" stacked>
            <template #actions>
                <Button variant="secondary" icon="logout" class="w-full justify-center" @click="signOut">Sign out</Button>
            </template>
        </PasswordChangeForm>
    </Modal>
</template>
