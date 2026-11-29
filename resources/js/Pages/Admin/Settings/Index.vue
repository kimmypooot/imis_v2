<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import SettingsGroupForm from '../../../Components/Settings/SettingsGroupForm.vue';
import SettingHistory from '../../../Components/Settings/SettingHistory.vue';
import LeaveCreditsDangerZone from '../../../Components/Settings/LeaveCreditsDangerZone.vue';
import TestDataResetDangerZone from '../../../Components/Settings/TestDataResetDangerZone.vue';

defineOptions({ layout: AdminLayout });

/**
 * System Settings: every settings group but Human Resources (HR → HR
 * Settings), one form each. Beside them, a column that stays in view: links
 * to each section and the latest changes from the audit log.
 */
defineProps({
    groups: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
    // [{ id, setting, group, from, to, by, at }], newest first.
    history: { type: Array, default: () => [] },
    leaveCreditsPurge: { type: Object, default: null },
    testDataReset: { type: Object, default: null },
});

const sectionId = (key) => `settings-${key}`;
</script>

<template>
    <Head title="System settings" />

    <PageHeader
        title="System Settings"
        description="Portal display, contact, privacy, security, notification, backup, log-retention and Executive Dashboard settings. HR settings are in Human Resources → HR Settings. Server configuration and credentials are managed outside the application and never appear here."
        :breadcrumbs="[{ label: 'Home', href: '/admin' }, { label: 'System Settings' }]"
    />

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <Alert v-if="!canUpdate" tone="info">You can view these settings but not change them.</Alert>

            <div v-for="group in groups" :id="sectionId(group.key)" :key="group.key" class="scroll-mt-6">
                <SettingsGroupForm :group="group" :can-update="canUpdate" />
            </div>

            <EmptyState
                v-if="!groups.length"
                icon="cog"
                title="No settings defined"
                description="Settings are created by running the settings seeder (php artisan db:seed --class=SettingSeeder)."
            />

            <div v-if="leaveCreditsPurge || testDataReset" id="settings-danger-zone" class="scroll-mt-6 space-y-3">
                <LeaveCreditsDangerZone v-if="leaveCreditsPurge" :entries="leaveCreditsPurge.entries" :phrase="leaveCreditsPurge.phrase" />
                <TestDataResetDangerZone v-if="testDataReset" :categories="testDataReset.categories" :phrase="testDataReset.phrase" />
            </div>
        </div>

        <aside class="min-w-0 space-y-3 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto" aria-label="About these settings">
            <Card v-if="groups.length" title="On this page" icon="cog">
                <nav aria-label="Settings sections">
                    <ul class="-mx-2 space-y-0.5 text-sm">
                        <li v-for="group in groups" :key="group.key">
                            <a
                                :href="`#${sectionId(group.key)}`"
                                class="block rounded-md px-2 py-1.5 text-text transition-colors hover:bg-surface-muted hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                            >
                                {{ group.label }}
                            </a>
                        </li>
                        <li v-if="leaveCreditsPurge || testDataReset">
                            <a
                                href="#settings-danger-zone"
                                class="block rounded-md px-2 py-1.5 text-danger-fg transition-colors hover:bg-danger-bg focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                            >
                                Danger zone
                            </a>
                        </li>
                    </ul>
                </nav>
            </Card>

            <SettingHistory :history="history" show-group />
        </aside>
    </div>
</template>
