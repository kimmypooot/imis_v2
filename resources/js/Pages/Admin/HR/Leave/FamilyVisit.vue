<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';

defineOptions({ layout: AdminLayout });

/**
 * Who is eligible for the Family Visit Privilege (CESB Resolution No. 815,
 * s. 2010, as amended): two working days a month, not carried over, for
 * officials of Director II and above whose work station is far from home.
 * HRD switch each person on or off; it takes effect at once.
 */
const props = defineProps({
    employees: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const show = ref('eligible');
const shown = computed(() => (show.value === 'eligible' ? props.employees.filter((employee) => employee.eligible) : props.employees));
const eligibleCount = computed(() => props.employees.filter((employee) => employee.eligible).length);

const toggle = (employee, eligible) =>
    router.put(`/admin/hr/leave/family-visit/${employee.id}`, { eligible }, { preserveScroll: true, preserveState: true });

const columns = [
    { key: 'name', label: 'Employee' },
    { key: 'position', label: 'Position' },
    { key: 'office', label: 'Office' },
    { key: 'eligible', label: 'Eligible', value: (row) => (row.eligible ? 'Eligible' : 'Not eligible') },
];
</script>

<template>
    <Head title="Family Visit Privilege" />

    <PageHeader title="Family Visit Privilege" :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Family Visit Privilege' }]" />

    <Card title="Who is eligible" icon="users" description="Two working days a month, not carried over, for officials of Director II and above whose work station is 50 km or more from home (or reached by sea or air). Switch a person off if their office is within that distance.">
        <template #actions>
            <label class="sr-only" for="fv-show">Show</label>
            <select id="fv-show" v-model="show" class="filter-control">
                <option value="eligible">Eligible only ({{ eligibleCount }})</option>
                <option value="all">Everyone ({{ employees.length }})</option>
            </select>
        </template>
        <DataTable :columns="columns" :rows="shown" row-key="id" caption="Family Visit Privilege eligibility" export-name="imis-family-visit" empty-text="No one is marked eligible yet. Choose Everyone to mark someone.">
            <template #cell-name="{ row }">
                <PersonCell :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/employees/${row.id}/leave`" />
            </template>
            <template #cell-eligible="{ row }">
                <Switch v-if="canManage" :id="`fv-${row.id}`" :model-value="row.eligible" :label="row.eligible ? 'Eligible' : 'Not eligible'" @update:model-value="toggle(row, $event)" />
                <StatusBadge v-else :status="row.eligible ? 'active' : 'draft'" :label="row.eligible ? 'Eligible' : 'Not eligible'" />
            </template>
        </DataTable>
    </Card>
</template>
