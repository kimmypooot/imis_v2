<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useUnsavedChanges } from '@cscro8/ui/Composables/useUnsavedChanges.js';
import FilterButtons from '@cscro8/ui/Components/UI/FilterButtons.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatDateTime } from '../../Utils/datetime';
import { useLivePreview } from '../../Composables/useLivePreview';

/**
 * Email Templates → Notifications: the title and message of each bell
 * notification. The same wording shows under the bell and, for those who
 * chose email, as the email's subject and text. Pick a group, then a
 * notification; the preview shows both with sample values as you type.
 */
const props = defineProps({
    notifications: { type: Array, required: true },
    groups: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
});

const group = ref(props.groups[0]);
const groupOptions = computed(() => props.groups.map((name) => ({
    value: name,
    label: name,
    count: props.notifications.filter((item) => item.group === name).length,
})));
const inGroup = computed(() => props.notifications.filter((item) => item.group === group.value));

const selectedKey = ref(inGroup.value[0]?.key);
const selected = computed(() => props.notifications.find((item) => item.key === selectedKey.value));
watch(group, () => {
    selectedKey.value = inGroup.value[0]?.key;
});

const form = useForm({ title: '', message: '' });
useUnsavedChanges(form, { message: 'Your changes to this notification are not saved yet. If you leave now, they will be lost.' });
const load = () => {
    if (!selected.value) {
        return;
    }
    form.defaults({ title: selected.value.current.title, message: selected.value.current.message });
    form.reset();
    form.clearErrors();
};
watch(selected, load, { immediate: true });

const url = (suffix = '') => `/admin/notification-templates/${selectedKey.value}${suffix}`;
const save = () => form.put(url(), { preserveScroll: true, onSuccess: () => load() });
const restore = async () => {
    if (await confirm({ title: 'Put back the default wording?', text: 'Your changes to this notification are discarded.', confirmText: 'Put back default', tone: 'danger' })) {
        router.delete(url(), { preserveScroll: true, onSuccess: () => load() });
    }
};
const sendTest = () => router.post(url('/test'), {}, { preserveScroll: true });

const { preview, loading: previewLoading, failed: previewFailed } = useLivePreview(
    () => url('/preview'),
    () => ({ title: form.title, message: form.message }),
);

// Written in braces; built here because "}}" inside a template expression ends it.
const braced = (placeholder) => `{${placeholder}}`;

// Placeholder chips go into the field last clicked in, at the cursor.
const fieldIds = { 'notification-title': 'title', 'notification-message': 'message' };
const lastFieldId = ref('notification-message');
const rememberField = (event) => {
    if (fieldIds[event.target.id]) {
        lastFieldId.value = event.target.id;
    }
};
const insert = (placeholder) => {
    const element = document.getElementById(lastFieldId.value);
    const field = fieldIds[lastFieldId.value];
    const text = form[field] ?? '';
    const start = element?.selectionStart ?? text.length;
    const end = element?.selectionEnd ?? text.length;
    form[field] = `${text.slice(0, start)}${braced(placeholder)}${text.slice(end)}`;
};
const sampleOf = (placeholder) => selected.value?.sample?.[placeholder];
</script>

<template>
    <div class="space-y-3">
        <FilterButtons v-model="group" variant="pills" label="Module" :options="groupOptions" />

        <div class="grid items-start gap-3 xl:grid-cols-[16rem_minmax(0,1fr)_minmax(0,1fr)]">
            <nav :aria-label="`${group} notifications`" class="space-y-1.5">
                <button
                    v-for="item in inGroup"
                    :key="item.key"
                    type="button"
                    class="flex w-full items-start justify-between gap-2 rounded-lg border px-3 py-2.5 text-left transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                    :class="item.key === selectedKey ? 'border-primary bg-info-bg' : 'border-border bg-surface hover:border-border-strong'"
                    :aria-current="item.key === selectedKey ? 'true' : undefined"
                    @click="selectedKey = item.key"
                >
                    <span class="text-sm font-medium text-text">{{ item.label }}</span>
                    <Badge v-if="item.current.edited" tone="info" class="shrink-0">Edited</Badge>
                </button>
            </nav>

            <Card v-if="selected" :title="selected.label" icon="bell" :description="selected.description">
                <form class="space-y-5" @submit.prevent="save" @focusin="rememberField">
                    <p v-if="!canUpdate" class="rounded-md border border-border bg-surface-muted px-3 py-2 text-sm text-text-muted">
                        You can view this notification but not change it.
                    </p>

                    <fieldset :disabled="!canUpdate" class="space-y-5">
                        <div>
                            <TextInput id="notification-title" v-model="form.title" label="Title" required :invalid="!!form.errors.title" />
                            <div class="mt-1 flex justify-between gap-3 text-xs text-text-muted">
                                <span>The bold line under the bell, and the email's subject.</span>
                                <span class="shrink-0 tabular-nums">{{ form.title.length }}/200</span>
                            </div>
                            <InputError :message="form.errors.title" />
                        </div>

                        <FormGroup id="notification-message" label="Message" :error="form.errors.message">
                            <Textarea id="notification-message" v-model="form.message" :rows="5" :invalid="!!form.errors.message" />
                            <div class="mt-1 flex justify-between gap-3 text-xs text-text-muted">
                                <span>Under the title in the bell, and the start of the email.</span>
                                <span class="shrink-0 tabular-nums">{{ form.message.length }}/1000</span>
                            </div>
                        </FormGroup>
                    </fieldset>

                    <div class="rounded-md bg-surface-muted p-3">
                        <p class="text-xs font-semibold text-text">Placeholders</p>
                        <p class="mb-2 text-xs text-text-muted">
                            {{ canUpdate ? 'Select one to insert it where you last clicked.' : 'Replaced with real values when the notification is sent.' }}
                            Some hold a whole phrase that can be empty, such as remarks or a signature note.
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="placeholder in selected.placeholders"
                                :key="placeholder"
                                type="button"
                                class="rounded-sm border border-border bg-surface px-1.5 py-0.5 font-mono text-xs text-text hover:border-primary hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring disabled:cursor-default disabled:hover:border-border disabled:hover:text-text"
                                :disabled="!canUpdate"
                                :title="sampleOf(placeholder) ? `For example: ${sampleOf(placeholder)}` : (sampleOf(placeholder) === '' ? 'Often empty' : undefined)"
                                @click="insert(placeholder)"
                            >
                                {{ braced(placeholder) }}
                            </button>
                        </div>
                    </div>

                    <div v-if="canUpdate" class="flex flex-wrap items-center gap-2 border-t border-border pt-4">
                        <Button type="submit" :loading="form.processing" :disabled="!form.isDirty" icon="check">Save changes</Button>
                        <Button variant="outline" @click="sendTest">
                            <Icon name="envelope" size="sm" />
                            Send me a test
                        </Button>
                        <Button v-if="selected.current.edited" variant="ghost" @click="restore">Put back default</Button>
                        <span v-if="form.isDirty" class="ml-auto flex items-center gap-1.5 text-xs text-warning-fg">
                            <span class="h-1.5 w-1.5 rounded-full bg-warning" aria-hidden="true" />
                            Unsaved changes
                        </span>
                    </div>
                    <p v-if="selected.updatedBy" class="text-xs text-text-muted">
                        Last changed by {{ selected.updatedBy }}, {{ formatDateTime(selected.updatedAt) }}.
                    </p>
                </form>
            </Card>

            <Card v-if="selected" title="Preview" icon="eye" description="With sample values. It updates as you type." class="xl:sticky xl:top-4">
                <template #actions>
                    <span v-if="previewLoading" class="flex items-center gap-1.5 text-xs text-text-muted" role="status">
                        <Icon name="refresh" size="sm" class="animate-spin" />
                        Updating
                    </span>
                </template>

                <p v-if="previewFailed" class="mb-3 rounded-md border border-danger-border bg-danger-bg px-3 py-2 text-sm text-danger-fg">
                    The preview could not be loaded. Check your connection and try again.
                </p>

                <div v-if="preview" class="space-y-4" :class="previewLoading ? 'opacity-60' : ''">
                    <section aria-label="Under the bell">
                        <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-text-muted">Under the bell</p>
                        <div class="flex gap-3 rounded-lg border border-border bg-surface p-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-info-bg text-link" aria-hidden="true">
                                <Icon name="bell" size="sm" />
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-text">{{ preview.bell.title }}</p>
                                <p class="text-sm text-text-muted">{{ preview.bell.message }}</p>
                                <p class="mt-1 text-xs text-text-muted">Just now</p>
                            </div>
                        </div>
                    </section>

                    <section aria-label="Email">
                        <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-text-muted">Email (for those who turned it on)</p>
                        <div class="overflow-hidden rounded-lg border border-border">
                            <div class="border-b border-border bg-surface px-4 py-3">
                                <p class="truncate text-sm font-semibold text-text">{{ preview.subject }}</p>
                                <p class="truncate text-xs text-text-muted">
                                    <span class="font-medium text-text">{{ preview.from.name }}</span> &lt;{{ preview.from.address }}&gt;
                                </p>
                            </div>
                            <iframe :srcdoc="preview.html" sandbox="" title="Email preview" class="block h-[34rem] w-full border-0 bg-white" />
                        </div>
                    </section>
                </div>
                <div v-else-if="!previewFailed" class="h-96 animate-pulse rounded-lg bg-surface-muted" role="status" aria-label="Loading preview" />
            </Card>
        </div>
    </div>
</template>
