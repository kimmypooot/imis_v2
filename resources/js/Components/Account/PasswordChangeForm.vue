<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PasswordInput from '@cscro8/ui/Components/Forms/PasswordInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import PasswordRequirements from '@cscro8/ui/Components/Forms/PasswordRequirements.vue';

/**
 * Changing one's own password: the current one, a new one with a live
 * strength hint and the policy's requirements, and its confirmation.
 * Used by the Change Password page and the required-change dialog; the
 * server's rules (System Settings → Security) remain the authority.
 */
const props = defineProps({
    requirements: { type: Array, default: () => [] },
    /** Prefix for the field ids, so the page and the dialog never clash. */
    idPrefix: { type: String, default: 'password-change' },
    submitLabel: { type: String, default: 'Update password' },
    /** Full-width buttons, one per row (the required-change dialog). */
    stacked: { type: Boolean, default: false },
    /** A current password already known (the legacy default just signed in with): its field is hidden. */
    knownPassword: { type: String, default: '' },
});

const emit = defineEmits(['saved']);

const form = useForm({
    current_password: props.knownPassword,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.put('/account/password', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('saved');
        },
        onError: () => form.reset('current_password'),
    });
};

/** A live, advisory strength hint while typing, nudging toward longer, more varied passwords. */
const strength = computed(() => {
    const value = form.password;
    if (!value) {
        return { score: 0, label: '', bar: 'bg-border', text: 'text-text-muted' };
    }

    let score = 0;
    if (value.length >= 8) score++;
    if (value.length >= 12) score++;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
    if (/\d/.test(value)) score++;
    if (/[^A-Za-z0-9]/.test(value)) score++;
    score = Math.min(4, Math.max(1, score - (value.length < 8 ? 1 : 0)));

    return [
        null,
        { score, label: 'Weak', bar: 'bg-danger', text: 'text-danger-fg' },
        { score, label: 'Fair', bar: 'bg-warning', text: 'text-warning-fg' },
        { score, label: 'Good', bar: 'bg-info', text: 'text-info-fg' },
        { score, label: 'Strong', bar: 'bg-success', text: 'text-success-fg' },
    ][score];
});

const confirmState = computed(() => {
    if (!form.password_confirmation) return null;

    return form.password_confirmation === form.password ? 'match' : 'mismatch';
});

const id = (name) => `${props.idPrefix}-${name}`;
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit">
        <!-- Shown again if the server refuses the known one, so the error is not lost. -->
        <div v-if="!knownPassword || form.errors.current_password">
            <PasswordInput
                :id="id('current')"
                v-model="form.current_password"
                label="Current password"
                icon="key"
                autocomplete="current-password"
                required
                :error="form.errors.current_password"
            />
        </div>

        <hr v-if="!knownPassword" class="border-border" />

        <div>
            <PasswordInput
                :id="id('new')"
                v-model="form.password"
                label="New password"
                icon="lock"
                autocomplete="new-password"
                required
                :invalid="!!form.errors.password"
            />

            <!-- Strength meter: four segments filling with the score. -->
            <div v-if="form.password" class="mt-3" aria-live="polite">
                <div class="flex gap-1" aria-hidden="true">
                    <span
                        v-for="segment in 4"
                        :key="segment"
                        class="h-1.5 flex-1 rounded-full transition-colors duration-300"
                        :class="segment <= strength.score ? strength.bar : 'bg-border'"
                    />
                </div>
                <p class="mt-1 text-xs">
                    <span class="text-text-muted">Strength: </span>
                    <span class="font-semibold" :class="strength.text">{{ strength.label }}</span>
                </p>
            </div>

            <PasswordRequirements :id="id('helper')" :requirements="requirements" :password="form.password" :current-password="form.current_password" />
            <InputError :message="form.errors.password" />
        </div>

        <div>
            <PasswordInput
                :id="id('confirmation')"
                v-model="form.password_confirmation"
                label="Confirm new password"
                icon="check"
                autocomplete="new-password"
                required
                :invalid="confirmState === 'mismatch'"
            />
            <p v-if="confirmState" class="mt-2 flex items-center gap-1.5 text-xs" :class="confirmState === 'match' ? 'text-success-fg' : 'text-danger-fg'" role="status">
                <Icon :name="confirmState === 'match' ? 'check' : 'exclamation'" size="xs" />
                {{ confirmState === 'match' ? 'Passwords match' : 'Passwords do not match yet' }}
            </p>
        </div>

        <div class="border-t border-border pt-6" :class="stacked ? 'grid gap-3' : 'flex flex-wrap items-center gap-4'">
            <Button
                type="submit"
                :class="{ 'w-full justify-center': stacked }"
                :loading="form.processing"
                :disabled="!form.current_password || !form.password || confirmState === 'mismatch'"
                icon="check"
            >
                {{ submitLabel }}
            </Button>
            <p v-if="form.recentlySuccessful" class="flex items-center gap-1.5 text-xs text-success-fg" role="status">
                <Icon name="check" size="xs" />
                Password updated
            </p>
            <slot name="actions" />
        </div>
    </form>
</template>
