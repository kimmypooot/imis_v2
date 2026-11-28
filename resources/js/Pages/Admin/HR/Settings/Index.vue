<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import SettingsGroupForm from '../../../../Components/Settings/SettingsGroupForm.vue';

defineOptions({ layout: AdminLayout });

/**
 * HR → HR Settings: the Human Resources settings group for HRD
 * (`hr_settings.manage`): who signs printed documents, SALN and DTR
 * switches, and when "Needs your attention" reminders turn red. System
 * Settings leaves this group out, so this is the only place to change them.
 */
defineProps({
    group: { type: Object, required: true },
});
</script>

<template>
    <Head title="HR Settings" />

    <PageHeader
        title="HR Settings"
        description="Who signs HR documents, SALN and DTR options, and when reminders turn red. Change these when the policy changes."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'HR Settings' }]"
    />

    <div class="max-w-3xl">
        <SettingsGroupForm :group="group" can-update action="/admin/hr/settings" />
    </div>
</template>
