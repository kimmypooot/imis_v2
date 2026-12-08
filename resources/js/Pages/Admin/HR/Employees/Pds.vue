<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PdsEditor from '../../../../Components/HR/Pds/PdsEditor.vue';
import PdsPhotoCard from '../../../../Components/HR/Pds/PdsPhotoCard.vue';
import PdsImportDialog from '../../../../Components/HR/Pds/PdsImportDialog.vue';

defineOptions({ layout: AdminLayout });

/**
 * HR-2: an employee's PDS for HR — read-only with `pds.view`, editable
 * on their behalf with `pds.update`.
 * Opening it was logged.
 */
const props = defineProps({
    employee: { type: Object, required: true },
    schema: { type: Object, required: true },
    pds: { type: Object, required: true },
    canEdit: { type: Boolean, required: true },
    photoUrl: { type: String, default: null },
});

const importOpen = ref(false);
const base = computed(() => `/admin/hr/employees/${props.employee.id}/pds`);

const breadcrumbs = computed(() => [
    { label: 'Human Resources', href: '/admin/hr' },
    { label: 'Employees', href: '/admin/hr/employees' },
    { label: props.employee.name, href: `/admin/hr/employees/${props.employee.id}` },
    { label: 'Personal Data Sheet' },
]);
</script>

<template>
    <Head :title="`PDS — ${employee.name}`" />

    <PageHeader :title="`Personal Data Sheet — ${employee.name}`" :breadcrumbs="breadcrumbs">
        <template #actions>
            <a
                :href="`${base}/print`"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-2 rounded-md border border-border bg-surface px-4 py-2 text-sm font-medium text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
            >
                <Icon name="printer" size="sm" />Print<span class="sr-only"> (opens in a new tab)</span>
            </a>
            <button
                v-if="canEdit"
                type="button"
                class="inline-flex items-center gap-2 rounded-md border border-border bg-surface px-4 py-2 text-sm font-medium text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                @click="importOpen = true"
            >
                <Icon name="documentText" size="sm" />Import from Excel
            </button>
        </template>
    </PageHeader>

    <Alert tone="info" class="mb-3">
        Sensitive personal information under the Data Privacy Act. Your access to this PDS has been logged.
        <template v-if="canEdit"> Changes you make are saved on the employee's behalf and logged under your name.</template>
    </Alert>

    <div class="space-y-3">
        <PdsImportDialog v-if="canEdit" :open="importOpen" :url="base" @close="importOpen = false" />

        <PdsEditor :schema="schema" :pds="pds" :url="base" :readonly="!canEdit">
            <template #photo>
                <PdsPhotoCard :photo-url="photoUrl" :url="`${base}/photo`" :readonly="!canEdit" />
            </template>
        </PdsEditor>
    </div>
</template>
