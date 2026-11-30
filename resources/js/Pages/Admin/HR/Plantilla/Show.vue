<script setup>
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import CellFacts from '@cscro8/ui/Components/UI/CellFacts.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PersonCell from '@cscro8/ui/Components/UI/PersonCell.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import HelperText from '@cscro8/ui/Components/Forms/HelperText.vue';
import RecordModal from '../../../../Components/Admin/RecordModal.vue';
import { plantillaItemDefaults, plantillaItemFields, plantillaItemNullable } from '../../../../Components/HR/plantillaFields';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatCalendarDate } from '../../../../Utils/datetime';
import { formatPeso } from '../../../../Utils/money';
import { splitPositionTitle } from '../../../../Utils/positionTitle';

defineOptions({ layout: AdminLayout });

/**
 * HR-4: one plantilla item — its details, who holds it, and everyone who
 * has (each period of service). HR appoints, records step increments and
 * vacancies, corrects or removes a period, and abolishes or restores the
 * item. Never on their own appointment.
 */
const props = defineProps({
    item: { type: Object, required: true },
    history: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
    itemForm: { type: Object, default: null },
    appointForm: { type: Object, default: null },
    pastEmployees: { type: Array, default: null },
    appointmentOptions: { type: Object, required: true },
});

const base = computed(() => `/admin/hr/plantilla/${props.item.id}`);
const heading = computed(() => splitPositionTitle(props.item.position_title));
const tones = { filled: 'active', vacant: 'warning', abolished: 'logged_out' };
const editOpen = ref(false);

// One modal for every action; `mode` picks the fields and the request.
const mode = ref(null);
const target = ref(null);
const form = useForm({});

const titles = {
    appoint: 'Appoint to this item',
    past: 'Record a past period',
    step: 'Step increment',
    vacate: 'Vacate the item',
    correct: 'Correct this period',
    abolish: 'Abolish the item',
};

const open = (next, row = null) => {
    target.value = row;
    const today = new Date().toISOString().slice(0, 10);
    const values = {
        appoint: { employee_id: '', step: 1, status: 'permanent', nature: 'original', date_from: '', salary_override: '', remarks: '' },
        past: { employee_id: '', step: 1, status: 'permanent', nature: 'original', date_from: '', date_to: '', end_reason: '', salary_override: '', remarks: '' },
        step: { step: Math.min(8, (row?.step ?? 1) + 1), date_from: '', salary_override: '', remarks: '' },
        vacate: { date_to: '', end_reason: '' },
        correct: row && {
            // An incomplete link has blanks; HR fills them in here.
            step: row.step ?? '', status: row.status ?? '', nature: row.nature ?? '', date_from: row.date_from ?? '',
            date_to: row.date_to ?? '', end_reason: row.end_reason ?? '', salary_override: row.salary_override ?? '', remarks: row.remarks ?? '',
        },
        abolish: { abolished_on: today, abolition_authority: '' },
    }[next];

    // Fields left over from another action are ignored by that action's endpoint.
    form.defaults(values);
    form.reset();
    form.clearErrors();
    mode.value = next;
};

const close = () => (mode.value = null);

const submit = () => {
    const options = { preserveScroll: true, onSuccess: close };
    const appointment = target.value ? `${base.value}/appointments/${target.value.id}` : null;
    const blankToNull = (data) => Object.fromEntries(Object.entries(data).map(([key, value]) => [key, value === '' ? null : value]));

    ({
        appoint: () => form.transform(blankToNull).post(`${base.value}/appointments`, options),
        past: () => form.transform(blankToNull).post(`${base.value}/appointments/past`, options),
        step: () => form.transform(blankToNull).post(`${appointment}/step-increment`, options),
        vacate: () => form.patch(`${appointment}/vacate`, options),
        correct: () => form.transform(blankToNull).put(appointment, options),
        abolish: () => form.transform(blankToNull).patch(`${base.value}/abolish`, options),
    })[mode.value]();
};

const restore = async () => {
    if (await confirm({ title: 'Restore this item?', text: 'It becomes an active, vacant item again.', confirmText: 'Restore' })) {
        router.patch(`${base.value}/restore`, {}, { preserveScroll: true });
    }
};

const remove = async (row) => {
    if (await confirm({
        title: 'Remove this period?',
        text: 'Only for a period recorded by mistake. If it ended their previous period (a promotion or a step increment), that one is reopened.',
        tone: 'danger',
        confirmText: 'Remove',
    })) {
        router.delete(`${base.value}/appointments/${row.id}`, { preserveScroll: true });
    }
};

const period = (row) => `${row.date_from ? formatCalendarDate(row.date_from) : 'Start not set'} – ${row.date_to ? formatCalendarDate(row.date_to) : 'present'}`;
const holderColumns = computed(() => [
    { key: 'name', label: 'Employee' },
    { key: 'period', label: 'Period', value: (row) => period(row) },
    { key: 'pay', label: 'Step & salary', sortable: false, export: false },
    ...(props.canManage ? [{ key: 'actions', label: '', sortable: false, export: false, align: 'right' }] : []),
    { key: 'status_label', label: 'Status', hidden: true, value: (row) => row.status_label ?? '' },
    { key: 'nature_label', label: 'Nature', hidden: true, value: (row) => row.nature_label ?? '' },
    { key: 'step', label: 'Step', hidden: true, value: (row) => String(row.step ?? '') },
    { key: 'monthly_salary', label: 'Monthly salary', hidden: true, value: (row) => String(row.monthly_salary ?? '') },
]);
const steps = Array.from({ length: 8 }, (_, index) => ({ value: index + 1, label: `Step ${index + 1}` }));
const field = 'mt-1 block w-full';
</script>

<template>
    <Head :title="`Item ${item.item_number || item.position_title}`" />

    <PageHeader
        :title="heading.main"
        :description="heading.aside"
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'Plantilla', href: '/admin/hr/plantilla' }, { label: item.item_number || 'No item no.' }]"
    >
        <template v-if="canManage" #actions>
            <Button v-if="appointForm" variant="success" @click="open('appoint')"><Icon name="plus" size="sm" />Appoint</Button>
            <Button v-if="pastEmployees" variant="secondary" @click="open('past')"><Icon name="plus" size="sm" />Record past period</Button>
            <Button variant="secondary" @click="editOpen = true"><Icon name="pencil" size="sm" />Edit item</Button>
            <Button v-if="item.status === 'vacant'" variant="danger" @click="open('abolish')">Abolish</Button>
            <Button v-if="item.abolished" variant="secondary" @click="restore">Restore</Button>
        </template>
    </PageHeader>

    <div class="space-y-3">
        <Card title="Item" icon="grid">
            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-text-muted">Item number</dt><dd class="mt-0.5 font-medium text-text">{{ item.item_number || 'Not yet assigned' }}</dd></div>
                <div><dt class="text-text-muted">Salary grade</dt><dd class="mt-0.5 font-medium text-text">{{ item.salary_grade ? `SG ${item.salary_grade}` : 'Not set' }}</dd></div>
                <div><dt class="text-text-muted">Level</dt><dd class="mt-0.5 font-medium text-text">{{ item.level_label || '—' }}</dd></div>
                <div><dt class="text-text-muted">Place of assignment</dt><dd class="mt-0.5 font-medium text-text">{{ item.office || '—' }}</dd></div>
                <div>
                    <dt class="text-text-muted">Status</dt>
                    <dd class="mt-0.5"><StatusBadge :status="tones[item.status]" :label="item.status" /></dd>
                </div>
                <div>
                    <dt class="text-text-muted">Incumbent</dt>
                    <dd class="mt-0.5 font-medium text-text">
                        <Link v-if="item.holder" :href="`/admin/hr/employees/${item.holder.employee_id}`" class="text-link hover:underline">{{ item.holder.name }}</Link>
                        <template v-else>—</template>
                        <div v-if="item.holder && !item.holder.missing.length" class="text-xs font-normal text-text-muted">
                            Step {{ item.holder.step }} · {{ item.holder.status_label }} since {{ formatCalendarDate(item.holder.since) }}
                        </div>
                        <div v-else-if="item.holder" class="text-xs font-normal text-warning-fg">
                            Incomplete link: missing {{ item.holder.missing.join(', ') }}. Use Correct below to complete it.
                        </div>
                        <div v-if="item.serving?.elsewhere" class="text-xs font-normal text-info-fg">
                            Serving at {{ item.serving.office }}<template v-if="item.serving.since"> since {{ formatCalendarDate(item.serving.since) }}</template>
                            <template v-if="item.serving.kind"> ({{ item.serving.kind }}<template v-if="item.serving.order_number"> {{ item.serving.order_number }}</template>)</template>
                        </div>
                    </dd>
                </div>
                <div>
                    <dt class="text-text-muted">Monthly salary</dt>
                    <dd class="mt-0.5 font-medium tabular-nums text-text">{{ formatPeso(item.monthly_salary) }}</dd>
                </div>
                <div><dt class="text-text-muted">Authority</dt><dd class="mt-0.5 text-text">{{ item.authority || '—' }}</dd></div>
                <div v-if="item.abolished" class="sm:col-span-2">
                    <dt class="text-text-muted">Abolished</dt>
                    <dd class="mt-0.5 text-text">{{ formatCalendarDate(item.abolished_on) }}<template v-if="item.abolition_authority"> · {{ item.abolition_authority }}</template></dd>
                </div>
                <div v-if="item.remarks" class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-text-muted">Remarks</dt><dd class="mt-0.5 whitespace-pre-line text-text">{{ item.remarks }}</dd>
                </div>
            </dl>
        </Card>

        <Card title="Holders" icon="users" description="Every period of service on this item, newest first.">
            <DataTable :columns="holderColumns" :page-size-select="false" :rows="history" :caption="`Holders of ${item.item_number}`" :export-name="`imis-plantilla-holders-${item.item_number}`" :numbered="false" :searchable="false" empty-text="Nobody has held this item yet.">
                <template #cell-name="{ row }">
                    <PersonCell :name="row.name" :photo-url="row.photo_url" :href="`/admin/hr/employees/${row.employee_id}`" :subtitle="row.status_label ? `${row.status_label} · ${row.nature_label}` : row.nature_label">
                        <StatusBadge v-if="row.current" status="active" label="Current" class="mt-1" />
                        <div v-if="row.missing.length" class="text-xs text-warning-fg">Incomplete: missing {{ row.missing.join(', ') }}</div>
                    </PersonCell>
                </template>
                <template #cell-period="{ row }">
                    <span class="whitespace-nowrap">{{ period(row) }}</span>
                    <div v-if="row.end_reason" class="text-xs text-text-muted">{{ row.end_reason }}</div>
                </template>
                <template #cell-pay="{ row }">
                    <CellFacts class="tabular-nums" :facts="[{ label: 'Step', value: row.step ?? '—' }, { label: 'Monthly salary', value: formatPeso(row.monthly_salary), note: row.salary_override !== null ? 'Override' : null }]" />
                </template>
                <template #cell-actions="{ row }">
                    <div v-if="row.can_manage" class="flex flex-wrap justify-end gap-x-3 gap-y-1 whitespace-nowrap">
                        <Button v-if="row.current && !row.missing.length && row.step < 8" size="sm" variant="link" @click="open('step', row)">Step increment</Button>
                        <Button v-if="row.current" size="sm" variant="link" @click="open('vacate', row)">Vacate</Button>
                        <Button size="sm" variant="link" @click="open('correct', row)">Correct</Button>
                        <ActionButton icon="trash" tone="danger" :label="`Remove ${row.name}'s period`" @click="remove(row)" />
                    </div>
                    <div v-else-if="row.can_correct" class="flex flex-wrap items-center justify-end gap-3 whitespace-nowrap">
                        <span class="text-xs text-text-muted">Your own</span>
                        <Button size="sm" variant="link" @click="open('correct', row)">Correct</Button>
                    </div>
                    <span v-else class="text-xs text-text-muted">Your own</span>
                </template>
            </DataTable>
        </Card>
    </div>

    <Modal :open="mode !== null" :title="titles[mode] ?? ''" :tone="mode === 'abolish' ? 'danger' : mode === 'appoint' ? 'success' : 'primary'" size="lg" @close="close">
        <form id="plantilla-action-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
            <template v-if="mode === 'appoint'">
                <div class="sm:col-span-2">
                    <InputLabel for="appoint-employee" required>Employee</InputLabel>
                    <Select id="appoint-employee" v-model="form.employee_id" :class="field" :options="appointForm.employees" placeholder="— Select —" required :invalid="!!form.errors.employee_id" />
                    <HelperText for="appoint-employee">
                        <template v-if="appointForm.matches">
                            {{ appointForm.matches === 1 ? '1 employee has' : `${appointForm.matches} employees have` }} “{{ item.position_title }}” as their position; they're listed first.
                        </template>
                        <template v-else>No employee has “{{ item.position_title }}” as their position yet; everyone's current title is shown.</template>
                    </HelperText>
                    <HelperText for="appoint-employee">If they hold another item now (a promotion or transfer), that period ends the day before. Their position title and employment status follow this item.</HelperText>
                    <InputError :message="form.errors.employee_id" />
                </div>
            </template>

            <div v-if="mode === 'past'" class="sm:col-span-2">
                <InputLabel for="past-employee" required>Employee</InputLabel>
                <Select id="past-employee" v-model="form.employee_id" :class="field" :options="pastEmployees" placeholder="— Select —" required :invalid="!!form.errors.employee_id" />
                <HelperText for="past-employee">For service on this item that has already ended, such as an earlier promotion or a period before the current holder. It only adds a line to their Service Record: their current item, position title, status and office don't change.</HelperText>
                <InputError :message="form.errors.employee_id" />
            </div>

            <p v-if="mode === 'correct' && target && !target.can_manage" class="rounded-md border border-warning-border bg-warning-bg px-3 py-2 text-sm text-text sm:col-span-2">
                This is your own record. Correct it only where the data is wrong; the change is logged as a correction of your own record.
            </p>
            <template v-if="mode === 'appoint' || mode === 'correct' || mode === 'past'">
                <div>
                    <InputLabel for="action-status" required>Status</InputLabel>
                    <Select id="action-status" v-model="form.status" :class="field" :options="appointmentOptions.statusOptions" required :invalid="!!form.errors.status" />
                    <InputError :message="form.errors.status" />
                </div>
                <div>
                    <InputLabel for="action-nature" required>Nature</InputLabel>
                    <Select
                        id="action-nature"
                        v-model="form.nature"
                        :class="field"
                        :options="mode === 'correct' || mode === 'past' ? appointmentOptions.allNatureOptions : appointmentOptions.natureOptions"
                        required
                        :invalid="!!form.errors.nature"
                    />
                    <InputError :message="form.errors.nature" />
                </div>
            </template>

            <template v-if="mode === 'appoint' || mode === 'step' || mode === 'correct' || mode === 'past'">
                <div>
                    <InputLabel for="action-step" required>{{ mode === 'step' ? 'New step' : 'Step' }}</InputLabel>
                    <Select id="action-step" v-model="form.step" :class="field" :options="steps" required :invalid="!!form.errors.step" />
                    <InputError :message="form.errors.step" />
                </div>
                <div>
                    <TextInput id="action-from" v-model="form.date_from" type="date" :label="mode === 'correct' || mode === 'past' ? 'From' : 'Effective date'" required :error="form.errors.date_from" />
                </div>
                <div class="sm:col-span-2">
                    <TextInput id="action-salary-override" v-model="form.salary_override" type="number" step="0.01" min="0" label="Monthly salary override (optional)" :invalid="!!form.errors.salary_override" />
                    <HelperText for="action-salary-override">Leave blank to follow the salary schedule. Set it when the schedule has no amount for this grade and step, or an agreed rate applies. Payroll and the Service Record use it.</HelperText>
                    <InputError :message="form.errors.salary_override" />
                </div>
            </template>

            <template v-if="mode === 'correct' || mode === 'vacate' || mode === 'past'">
                <div>
                    <TextInput id="action-to" v-model="form.date_to" type="date" label="Last day" :required="mode === 'vacate' || mode === 'past'" :error="form.errors.date_to" />
                </div>
                <div>
                    <TextInput id="action-reason" v-model="form.end_reason" label="Reason (e.g. Retirement, Resignation)" :required="mode === 'vacate' || mode === 'past'" :error="form.errors.end_reason" />
                </div>
            </template>

            <template v-if="mode === 'abolish'">
                <div>
                    <TextInput id="abolish-on" v-model="form.abolished_on" type="date" label="Date abolished" required :error="form.errors.abolished_on" />
                </div>
                <div>
                    <TextInput id="abolish-authority" v-model="form.abolition_authority" label="Authority" :error="form.errors.abolition_authority" />
                </div>
            </template>

            <div v-if="mode && mode !== 'vacate' && mode !== 'abolish'" class="sm:col-span-2">
                <InputLabel for="action-remarks">Remarks</InputLabel>
                <Textarea id="action-remarks" v-model="form.remarks" class="mt-1" :invalid="!!form.errors.remarks" />
                <InputError :message="form.errors.remarks" />
            </div>
        </form>

        <template #footer>
            <Button variant="secondary" @click="close" icon="close">Cancel</Button>
            <Button type="submit" form="plantilla-action-form" :variant="mode === 'abolish' ? 'danger' : 'primary'" :loading="form.processing">
                {{ { appoint: 'Appoint', past: 'Record period', step: 'Record increment', vacate: 'Vacate', correct: 'Save', abolish: 'Abolish' }[mode] ?? 'Save' }}
            </Button>
        </template>
    </Modal>

    <RecordModal
        v-if="canManage"
        :open="editOpen"
        noun="Plantilla Item"
        :record="{ ...item, name: item.item_number || item.position_title }"
        :fields="plantillaItemFields(itemForm)"
        :defaults="plantillaItemDefaults"
        :nullable="plantillaItemNullable"
        store-url="/admin/hr/plantilla"
        :update-url="(record) => `/admin/hr/plantilla/${record.id}`"
        @close="editOpen = false"
    />
</template>
