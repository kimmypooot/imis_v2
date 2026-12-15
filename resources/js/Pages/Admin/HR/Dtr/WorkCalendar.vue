<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import WorkCalendarView from '../../../../Components/HR/WorkCalendarView.vue';

defineOptions({ layout: AdminLayout });

/** DTR: the work arrangement calendar HRD keeps (CSC OM No. 26, s. 2026). */
defineProps({
    year: { type: Number, required: true },
    weeks: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});
</script>

<template>
    <Head title="Work calendar" />

    <PageHeader
        title="Work arrangement calendar"
        description="Which weeks are 10-hour compressed workweek days and which are 8-hour days, as in Annex A of CSC OM No. 26, s. 2026."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'DTR Management', href: '/admin/hr/dtr' }, { label: 'Work calendar' }]"
    />

    <WorkCalendarView :year="year" :weeks="weeks" :can-manage="canManage" />
</template>
