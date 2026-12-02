<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';

defineOptions({ layout: AdminLayout });

/**
 * HR-8: everyone in service, with how many recurring items and running
 * loans their pay profile has. Automatic items (PERA, GSIS, PhilHealth,
 * Pag-IBIG) apply without being listed.
 */
const props = defineProps({
    employees: { type: Array, required: true },
    statusOptions: { type: Array, required: true },
});

// Everyone in service is listed, whatever their appointment; the status tells them apart.
const status = ref('');
const shown = computed(() => (status.value ? props.employees.filter((employee) => employee.status_key === status.value) : props.employees));

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'status', label: 'Employment status' },
    { key: 'position', label: 'Position', value: (row) => row.position ?? '' },
    { key: 'items', label: 'Recurring items', align: 'right' },
    { key: 'loans', label: 'Running loans', align: 'right' },
    { key: 'actions', label: '', sortable: false, export: false },
];
</script>

<template>
    <Head title="Pay Profiles" />

    <PageHeader
        title="Pay Profiles"
        description="Each person's recurring allowances and deductions, and their loans. Automatic items apply to everyone without being listed."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Payroll', href: '/admin/hr/payroll' }, { label: 'Pay Profiles' }]"
    />

    <Card title="Staff in service" icon="users">
        <template #actions>
            <label class="sr-only" for="pay-profile-status">Employment status</label>
            <select id="pay-profile-status" v-model="status" class="filter-control">
                <option value="">All statuses</option>
                <option v-for="option in statusOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
        </template>
        <DataTable :columns="columns" :rows="shown" caption="Pay profiles" export-name="imis-pay-profiles" empty-text="No staff in service.">
            <template #cell-name="{ row }">
                <PersonCell :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/payroll/profiles/${row.id}`" />
            </template>
            <template #cell-status="{ row }">{{ row.status }}</template>
            <template #cell-position="{ row }">{{ row.position || '—' }}</template>
            <template #cell-items="{ row }"><span class="tabular-nums">{{ row.items }}</span></template>
            <template #cell-loans="{ row }"><span class="tabular-nums">{{ row.loans }}</span></template>
            <template #cell-actions="{ row }">
                <ActionButton icon="eye" tone="neutral" :label="`Open the pay profile of ${row.name}`" :href="`/admin/hr/payroll/profiles/${row.id}`" />
            </template>
        </DataTable>
    </Card>
</template>
