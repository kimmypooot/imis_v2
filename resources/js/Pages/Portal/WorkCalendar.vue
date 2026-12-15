<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import WorkCalendarView from '../../Components/HR/WorkCalendarView.vue';

defineOptions({ layout: PortalLayout });

/** Everyone's view of the work calendar: which weeks are 10-hour (CWW) or 8-hour days. Read-only; HRD keeps it. */
defineProps({
    year: { type: Number, required: true },
    weeks: { type: Array, required: true },
});
</script>

<template>
    <Head title="Work Calendar" />

    <PageHeader
        title="Work Calendar"
        description="Which weeks are 10-hour compressed workweek days and which are 8-hour days, as in Annex A of CSC OM No. 26, s. 2026. HRD keeps this calendar; you can only view it."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My DTR', href: '/my/dtr' }, { label: 'Work Calendar' }]"
    />

    <WorkCalendarView :year="year" :weeks="weeks" url="/my/work-calendar" />
</template>
