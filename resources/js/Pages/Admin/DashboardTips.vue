<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatDateTime } from '../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * Admin → Dashboard Tips: the built-in tips on the dashboard's Tip card
 * (DashboardTips). Each shows only to the people it applies to; the office
 * may reword one or switch it off. People close tips they don't need.
 */
defineProps({
    tips: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
});

const editing = ref(null);
const form = useForm({ title: '', body: '', enabled: true });

const edit = (tip) => {
    editing.value = tip.key;
    form.defaults({ title: tip.title, body: tip.body, enabled: tip.enabled });
    form.reset();
    form.clearErrors();
};

const save = (tip) => form.put(`/admin/dashboard-tips/${tip.key}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });

const toggle = (tip, enabled) => router.put(`/admin/dashboard-tips/${tip.key}`, { title: tip.title, body: tip.body, enabled }, { preserveScroll: true });

const reset = async (tip) => {
    if (await confirm({ title: 'Put back the default tip?', text: `"${tip.default.title}" will be shown again, in its original wording.`, confirmText: 'Put back' })) {
        router.delete(`/admin/dashboard-tips/${tip.key}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
    }
};
</script>

<template>
    <Head title="Dashboard Tips" />

    <PageHeader
        title="Dashboard Tips"
        description="Short pointers on the dashboard's Tip card, one at a time. Each tip shows only to the people it applies to, and a tip someone closes never comes back for them."
        :breadcrumbs="[{ label: 'Home', href: '/admin' }, { label: 'System' }, { label: 'Dashboard Tips' }]"
    />

    <Card :title="`Tips (${tips.length})`" icon="lightBulb">
        <ul class="divide-y divide-border">
            <li v-for="tip in tips" :key="tip.key" class="py-4 first:pt-0 last:pb-0">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <div class="min-w-0 flex-1" :class="{ 'opacity-60': !tip.enabled }">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-text">
                            {{ tip.title }}
                            <Badge v-if="tip.edited" tone="info">Reworded</Badge>
                            <Badge v-if="!tip.enabled" tone="neutral">Off</Badge>
                        </p>
                        <p class="mt-0.5 text-sm text-text-muted">{{ tip.body }}</p>
                        <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-text-muted">
                            <span class="inline-flex items-center gap-1"><Icon name="userGroup" size="xs" />{{ tip.audience }}</span>
                            <span v-if="tip.href" class="inline-flex items-center gap-1"><Icon name="arrowRight" size="xs" />{{ tip.href }}</span>
                            <span v-if="tip.updated_at">Changed {{ formatDateTime(tip.updated_at) }}</span>
                        </p>
                    </div>
                    <div v-if="canUpdate" class="flex shrink-0 items-center gap-2">
                        <Switch :id="`tip-${tip.key}`" :model-value="tip.enabled" :label="tip.enabled ? 'Shown' : 'Off'" @update:model-value="(value) => toggle(tip, value)" />
                        <Button variant="outline" size="sm" icon="pencil" @click="edit(tip)">Reword</Button>
                    </div>
                </div>

                <form v-if="editing === tip.key" class="mt-4 space-y-3 rounded-lg border border-border bg-surface-muted/40 p-4" @submit.prevent="save(tip)">
                    <div>
                        <TextInput :id="`tip-title-${tip.key}`" v-model="form.title" label="Title" required maxlength="80" :invalid="!!form.errors.title" />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div>
                        <label :for="`tip-body-${tip.key}`" class="mb-1 block text-sm font-medium text-text">Text</label>
                        <Textarea :id="`tip-body-${tip.key}`" v-model="form.body" :rows="3" :maxlength="300" :invalid="!!form.errors.body" />
                        <InputError :message="form.errors.body" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button type="submit" :loading="form.processing">Save</Button>
                        <Button variant="ghost" @click="editing = null">Cancel</Button>
                        <Button v-if="tip.edited || !tip.enabled" variant="ghost" class="ml-auto" @click="reset(tip)">Put back default</Button>
                    </div>
                </form>
            </li>
        </ul>
    </Card>
</template>
