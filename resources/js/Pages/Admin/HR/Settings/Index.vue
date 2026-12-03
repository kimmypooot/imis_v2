<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import SettingsGroupForm from '../../../../Components/Settings/SettingsGroupForm.vue';
import SettingHistory from '../../../../Components/Settings/SettingHistory.vue';
import { formatCalendarDate } from '../../../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * HR → HR Settings: the Human Resources settings group for HRD
 * (`hr_settings.manage`): who signs printed documents, SALN and DTR
 * switches, and when "Needs your attention" reminders turn red. System
 * Settings leaves this group out, so this is the only place to change them.
 * Beside the form: what the saved reminder settings mean this month, and
 * the latest changes.
 */
const props = defineProps({
    group: { type: Object, required: true },
    // { urgent_after_days, dtr_due_day, dtr_due_basis, dtr_due (Y-m-d), dtr_month }
    reminders: { type: Object, required: true },
    // [{ id, setting, from, to, by, at }], newest first.
    history: { type: Array, default: () => [] },
});

const ordinal = (n) => {
    const tens = n % 100;
    if (tens >= 11 && tens <= 13) return `${n}th`;
    return `${n}${{ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] ?? 'th'}`;
};

const dtrDue = computed(() => formatCalendarDate(props.reminders.dtr_due));

</script>

<template>
    <Head title="HR Settings" />

    <PageHeader
        title="HR Settings"
        description="Who signs HR documents, SALN and DTR options, and when reminders turn red. Change these when the policy changes."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'HR Settings' }]"
    />

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <SettingsGroupForm :group="group" can-update action="/admin/hr/settings" />
        </div>

        <aside class="min-w-0 space-y-3" aria-label="About these settings">
            <Card title="Reminders this month" icon="bell" description="What staff see in “Needs your attention” with the saved settings.">
                <ul class="space-y-4 text-sm">
                    <li class="flex gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-danger-bg text-danger-fg" aria-hidden="true"><Icon name="clock" size="sm" /></span>
                        <span class="min-w-0 text-text">
                            Anything waiting <strong>{{ reminders.urgent_after_days }} {{ reminders.urgent_after_days === 1 ? 'day' : 'days' }}</strong> or more turns red and moves to the top.
                            <span class="block text-xs text-text-muted">Leave and payslips to approve, DTR days, PDS, L&amp;D, corrections, SALNs, payrolls, items sent back.</span>
                        </span>
                    </li>
                    <li class="flex gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-success-bg text-success-fg" aria-hidden="true"><Icon name="pencil" size="sm" /></span>
                        <span class="min-w-0 text-text">
                            {{ reminders.dtr_month }} DTR is due <strong>{{ dtrDue }}</strong>, the {{ ordinal(reminders.dtr_due_day) }} {{ reminders.dtr_due_basis === 'working' ? 'working day' : 'calendar day' }}.
                            <span class="block text-xs text-text-muted">After that, unsigned DTRs show as Overdue.{{ reminders.dtr_due_basis === 'working' ? ' Weekends and holidays are skipped.' : '' }}</span>
                        </span>
                    </li>
                    <li class="flex gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-warning-bg text-warning-fg" aria-hidden="true"><Icon name="calendar" size="sm" /></span>
                        <span class="min-w-0 text-text">
                            A leave starting today or tomorrow is always red for its approver.
                            <span class="block text-xs text-text-muted">This one isn't a setting.</span>
                        </span>
                    </li>
                </ul>
            </Card>

            <SettingHistory :history="history" />
        </aside>
    </div>
</template>
