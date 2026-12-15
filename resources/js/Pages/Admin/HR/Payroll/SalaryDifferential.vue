<script setup>
import { watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';

defineOptions({ layout: AdminLayout });

/**
 * HR-8: a salary differential payroll. HRD pick who and which months; the
 * amounts come from the finalized payrolls and the plantilla, and the draft
 * then goes to Accounting like the monthly one.
 */
const props = defineProps({
    employees: { type: Array, required: true },
    promotions: { type: Object, default: () => ({}) },
    releaseMonth: { type: String, required: true },
    lastPaidMonth: { type: String, default: null },
});

const blank = () => ({ employee_id: '', from: props.lastPaidMonth ?? '', to: props.lastPaidMonth ?? '' });
const form = useForm({ release_month: props.releaseMonth, remarks: '', rows: [blank()] });

const promotionOf = (row) => props.promotions[row.employee_id] ?? null;
const formatDay = (date) => new Date(`${date}T00:00:00`).toLocaleDateString('en-PH', { day: 'numeric', month: 'long', year: 'numeric' });

// The differential starts in the month of the promotion and runs to the last month paid.
watch(() => form.rows.map((row) => row.employee_id), (ids, before) => {
    ids.forEach((id, index) => {
        const promotion = id !== before?.[index] ? props.promotions[id] : null;
        if (promotion) {
            form.rows[index].from = promotion.month;
            form.rows[index].to = props.lastPaidMonth ?? promotion.month;
        }
    });
});

const add = () => form.rows.push(blank());
const remove = (index) => form.rows.splice(index, 1);
const submit = () => form.post('/admin/hr/payroll/differentials');
</script>

<template>
    <Head title="Salary differential" />

    <PageHeader
        title="Salary differential"
        description="For a promotion or step increase that took effect before it was paid."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Payroll', href: '/admin/hr/payroll' }, { label: 'Salary differential' }]"
    />

    <form class="space-y-3" @submit.prevent="submit">
        <Alert tone="info" title="How it is worked out">
            For each month, the basic salary now due from the plantilla less the basic already paid in that month's finalized payroll. GSIS and PhilHealth change with it; PERA was given in full each month and is not paid again. It is a payroll of its own and goes to Accounting for withholding tax.
        </Alert>

        <Card title="Who and which months" icon="database">
            <div class="space-y-3">
                <div v-for="(row, index) in form.rows" :key="index" class="flex flex-wrap items-end gap-3">
                    <div class="w-72">
                        <label :for="`diff-employee-${index}`" class="mb-1 block text-xs font-medium text-text-muted">Employee</label>
                        <Select :id="`diff-employee-${index}`" v-model="row.employee_id" :options="[{ value: '', label: 'Choose…' }, ...employees.map((employee) => ({ ...employee, label: promotions[employee.value] ? `${employee.label} (promoted ${promotions[employee.value].date})` : employee.label }))]" />
                    </div>
                    <div class="w-44">
                        <label :for="`diff-from-${index}`" class="mb-1 block text-xs font-medium text-text-muted">From</label>
                        <TextInput :id="`diff-from-${index}`" v-model="row.from" type="month" />
                    </div>
                    <div class="w-44">
                        <label :for="`diff-to-${index}`" class="mb-1 block text-xs font-medium text-text-muted">To</label>
                        <TextInput :id="`diff-to-${index}`" v-model="row.to" type="month" />
                    </div>
                    <p v-if="promotionOf(row)" class="basis-full text-xs text-text-muted">
                        Promoted on {{ formatDay(promotionOf(row).date) }}: the days from that date are paid at the new rate, so the first month holds only the remaining days.
                    </p>
                    <Button v-if="form.rows.length > 1" variant="secondary" size="sm" icon="trash" @click="remove(index)">Remove<span class="sr-only"> row {{ index + 1 }}</span></Button>
                </div>
                <InputError :message="form.errors.rows ?? form.errors['rows.0.employee_id'] ?? form.errors['rows.0.to']" />
                <Button variant="secondary" size="sm" @click="add"><Icon name="plus" size="sm" />Add employee</Button>
            </div>
        </Card>

        <Card title="Release" icon="calendar">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="diff-release" class="mb-1 block text-xs font-medium text-text-muted">Released with the payroll of</label>
                    <TextInput id="diff-release" v-model="form.release_month" type="month" />
                    <InputError :message="form.errors.release_month" />
                </div>
                <div>
                    <label for="diff-remarks" class="mb-1 block text-xs font-medium text-text-muted">Remarks (optional)</label>
                    <Textarea id="diff-remarks" v-model="form.remarks" rows="2" />
                </div>
            </div>
        </Card>

        <div class="flex justify-end gap-2">
            <Button variant="secondary" href="/admin/hr/payroll" icon="close">Cancel</Button>
            <Button type="submit" variant="success" :loading="form.processing">Draft salary differential</Button>
        </div>
    </form>
</template>
