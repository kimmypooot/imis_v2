<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import RecordSummary from '../../Components/HR/RecordSummary.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmployeeDetails from '../../Components/HR/EmployeeDetails.vue';
import AssignmentTimeline from '../../Components/HR/AssignmentTimeline.vue';
import PlantillaHistory from '../../Components/HR/PlantillaHistory.vue';
import MySignatureCard from '../../Components/HR/MySignatureCard.vue';

defineOptions({ layout: PortalLayout });

/**
 * HR-1 self-service: your own employee record, read-only. Corrections are
 * requested on My Corrections and decided by HR.
 */
const props = defineProps({
    employee: { type: Object, default: null },
    loyaltyLwop: { type: Object, default: null },
    // HR-1b: your movements between offices (read-only).
    assignments: { type: Object, default: null },
    // HR-4: the plantilla items you've held.
    plantilla: { type: Array, default: null },
    // Your saved e-signature image, if any.
    signatureUrl: { type: String, default: null },
});

const summary = computed(() => (props.employee ? [
    { icon: 'user', label: 'Position', value: props.employee.user.position },
    { icon: 'building', label: 'Office', value: props.employee.user.unit },
    { icon: 'shield', label: 'Employment status', value: props.employee.employment_status_label },
    { icon: 'clock', label: 'Years in the CSC', value: props.employee.csc_service?.label },
] : []));
</script>

<template>
    <Head title="My Employee Record" />

    <PageHeader
        title="My Employee Record"
        description="Your employment details as kept by HR. If something is wrong, ask HR to correct it."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My Employee Record' }]"
    >
        <template #actions>
            <Button href="/my/corrections" variant="outline" icon="clipboard">Request a correction</Button>
        </template>
    </PageHeader>

    <div v-if="employee" class="space-y-3">
        <RecordSummary :items="summary" />
        <EmployeeDetails :employee="employee" :loyalty-lwop="loyaltyLwop" />
        <PlantillaHistory v-if="plantilla" :periods="plantilla" />
        <AssignmentTimeline v-if="assignments" :assignments="assignments" />
        <MySignatureCard :url="signatureUrl" />
    </div>
    <Card v-else>
        <EmptyState
            icon="clipboard"
            title="No employee record yet"
            description="HR hasn't set up your employee record. Contact the Human Resource Division if you think this is a mistake."
        />
    </Card>
</template>
