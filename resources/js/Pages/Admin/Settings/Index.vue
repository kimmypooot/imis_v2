<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import SettingsGroupForm from '../../../Components/Settings/SettingsGroupForm.vue';
import LeaveCreditsDangerZone from '../../../Components/Settings/LeaveCreditsDangerZone.vue';
import TestDataResetDangerZone from '../../../Components/Settings/TestDataResetDangerZone.vue';

defineOptions({ layout: AdminLayout });

defineProps({
    groups: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
    leaveCreditsPurge: { type: Object, default: null },
    testDataReset: { type: Object, default: null },
});
</script>

<template>
    <Head title="System settings" />

    <PageHeader
        title="System Settings"
        description="Portal display, contact, privacy, security, notification, backup, log-retention and Executive Dashboard settings. HR settings are in Human Resources → HR Settings. Server configuration and credentials are managed outside the application and never appear here."
        :breadcrumbs="[{ label: 'Home', href: '/admin' }, { label: 'System Settings' }]"
    />

    <div class="max-w-3xl space-y-6">
        <Alert v-if="!canUpdate" tone="info">You can view these settings but not change them.</Alert>

        <SettingsGroupForm v-for="group in groups" :key="group.key" :group="group" :can-update="canUpdate" />

        <EmptyState
            v-if="!groups.length"
            icon="cog"
            title="No settings defined"
            description="Settings are created by running the settings seeder (php artisan db:seed --class=SettingSeeder)."
        />

        <LeaveCreditsDangerZone v-if="leaveCreditsPurge" :entries="leaveCreditsPurge.entries" :phrase="leaveCreditsPurge.phrase" />
        <TestDataResetDangerZone v-if="testDataReset" :categories="testDataReset.categories" :phrase="testDataReset.phrase" />
    </div>
</template>
