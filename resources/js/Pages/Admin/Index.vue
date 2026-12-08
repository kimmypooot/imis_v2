<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import DashboardBanner from '../../Components/Admin/DashboardBanner.vue';
import SystemDashboard from '../../Components/Admin/SystemDashboard.vue';

import { useAuthorization } from '../../Composables/useAuthorization';

defineOptions({ layout: AdminLayout });

/**
 * The system administration command center. Every section is
 * permission-scoped on the server. Human Resources has its own dashboard
 * (Admin/HR/Dashboard).
 */
defineProps({
    // Deferred (AdminAttention): null until they arrive.
    attention: { type: Array, default: null },
    status: { type: Array, default: null },
    dashboard: { type: Object, required: true },
});

const { can, hasRole } = useAuthorization();
const roleLabel = computed(() => (hasRole('super-admin') ? 'Super Administrator' : 'Administrator'));
const quickActions = computed(() =>
    [
        { label: 'Manage Users', href: '/users', icon: 'users', permission: 'users.view' },
        { label: 'System Access', href: '/admin/system-access', icon: 'key', permission: 'applications.manage_access' },
        { label: 'Announcements', href: '/admin/announcements', icon: 'megaphone', permission: 'announcements.view' },
        { label: 'Backups', href: '/admin/backup', icon: 'database', permission: 'backups.create' },
        { label: 'Hub Links Sync', href: '/admin/hub-links', icon: 'refresh', permission: 'hub_links.sync' },
    ].filter((action) => can(action.permission)),
);

const refreshing = ref(false);
const refresh = () => {
    refreshing.value = true;
    router.reload({ only: ['dashboard', 'attention', 'status'], onFinish: () => (refreshing.value = false) });
};
</script>

<template>
    <Head title="Admin Dashboard" />

    <DashboardBanner
        :badge="roleLabel"
        :actions="quickActions"
        :generated-at="dashboard.generatedAt"
        :refreshing="refreshing"
        @refresh="refresh"
    />

    <SystemDashboard :dashboard="dashboard" :attention="attention" :status="status" />
</template>
