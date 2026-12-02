<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import Tabs from '@cscro8/ui/Components/UI/Tabs.vue';
import { openTab, tabsFor } from '../../Utils/statusTabs';
import LdTrainingFields from './LdTrainingFields.vue';

/**
 * HR-3b bulk add (ldms's "Add Training for Multiple Employees"): one
 * training for everyone who attended. Records are approved at once;
 * anyone who already has it is skipped and named in the result. People are
 * listed in a tab per employment status; those ticked in any tab are added
 * together.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
    employees: { type: Array, required: true /** [{ id, name, position, unit, status_key }] */ },
    /** One per employment status, in the usual order: [{ key, label }]. */
    statusTabs: { type: Array, required: true },
    /** The status tab to open on (the page's open tab). */
    initialTab: { type: String, default: 'permanent' },
    typeOptions: { type: Array, required: true },
    modalityOptions: { type: Array, required: true },
});

const emit = defineEmits(['close']);

const blank = {
    title: '', date_from: '', date_to: '', hours: '', ld_type: '', ld_type_other: '', modality: '',
    sponsor: '', venue: '', resource_speaker: '', employee_ids: [],
};

const form = useForm({ ...blank });
const search = ref('');
const tabs = computed(() => tabsFor(props.statusTabs, props.employees));
const tab = ref('permanent');
// How many are ticked in each tab, so a tab you are not looking at still shows its selection.
const pickedIn = (key) => props.employees.filter((employee) => employee.status_key === key && form.employee_ids.includes(employee.id)).length;
const pickedByTab = computed(() => tabs.value.map((item) => ({ label: item.label, count: pickedIn(item.key) })).filter((item) => item.count > 0));

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        search.value = '';
        tab.value = openTab(tabs.value, props.initialTab);
        form.defaults({ ...blank, employee_ids: [] });
        form.reset();
        form.clearErrors();
    },
);

const visible = computed(() => {
    const term = search.value.trim().toLowerCase();
    const inTab = props.employees.filter((employee) => employee.status_key === tab.value);

    return term ? inTab.filter((e) => [e.name, e.position, e.unit].some((text) => (text ?? '').toLowerCase().includes(term))) : inTab;
});

const allVisibleSelected = computed(() => visible.value.length > 0 && visible.value.every((employee) => form.employee_ids.includes(employee.id)));

const selectAll = (checked) => {
    const ids = visible.value.map((employee) => employee.id);
    form.employee_ids = checked ? [...new Set([...form.employee_ids, ...ids])] : form.employee_ids.filter((id) => !ids.includes(id));
};

const submit = () => form.post('/admin/hr/learning-development/bulk', { preserveScroll: true, onSuccess: () => emit('close') });

const peopleError = computed(() => form.errors.employee_ids ?? Object.entries(form.errors).find(([key]) => key.startsWith('employee_ids.'))?.[1]);
</script>

<template>
    <Modal :open="open" title="Add a training for several employees" icon="users" tone="success" size="xl" @close="emit('close')">
        <form id="ld-bulk-form" class="grid gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]" @submit.prevent="submit">
            <fieldset class="grid min-w-0 content-start gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-semibold text-text sm:col-span-2">Training</legend>
                <LdTrainingFields :form="form" :type-options="typeOptions" :modality-options="modalityOptions" id-prefix="ld-bulk" />
            </fieldset>

            <fieldset class="min-w-0">
                <legend class="mb-2 text-sm font-semibold text-text">Who attended</legend>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-sm font-medium text-text">
                        <input
                            type="checkbox"
                            :checked="allVisibleSelected"
                            class="h-4 w-4 rounded-sm border-border-strong text-link focus:ring-2 focus:ring-focus-ring"
                            @change="selectAll($event.target.checked)"
                        />
                        Select all{{ search ? ' shown' : '' }}
                    </label>
                    <label class="sr-only" for="ld-bulk-search">Search employees</label>
                    <input
                        id="ld-bulk-search"
                        v-model="search"
                        type="search"
                        placeholder="Search name, office, position…"
                        class="form-control w-full px-3 py-1.5 sm:w-56"
                    />
                </div>

                <Tabs v-model="tab" :tabs="tabs" class="mt-3">
                    <template v-for="item in tabs" :key="item.key" #[item.key]>
                        <ul v-if="item.key === tab" class="max-h-80 divide-y divide-border overflow-y-auto rounded-md border border-border">
                            <li v-for="employee in visible" :key="employee.id">
                                <label class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-surface-muted">
                                    <input
                                        v-model="form.employee_ids"
                                        type="checkbox"
                                        :value="employee.id"
                                        class="h-4 w-4 rounded-sm border-border-strong text-link focus:ring-2 focus:ring-focus-ring"
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-text">{{ employee.name }}</span>
                                        <span class="block truncate text-xs text-text-muted">{{ [employee.position, employee.unit].filter(Boolean).join(' · ') || '—' }}</span>
                                    </span>
                                </label>
                            </li>
                            <li v-if="visible.length === 0" class="px-3"><EmptyState inline icon="search" title="No employees match" /></li>
                        </ul>
                    </template>
                </Tabs>
                <InputError :message="peopleError" />
                <p class="mt-2 text-xs text-text-muted">Anyone who already has this training (same title and start date) is skipped.</p>
            </fieldset>
        </form>

        <template #footer>
            <span class="mr-auto text-sm text-text-muted" role="status">
                {{ form.employee_ids.length }} of {{ employees.length }} selected<template v-if="pickedByTab.length > 1"> ({{ pickedByTab.map((item) => `${item.count} ${item.label}`).join(', ') }})</template>
            </span>
            <Button variant="secondary" @click="emit('close')" icon="close">Cancel</Button>
            <Button type="submit" form="ld-bulk-form" variant="success" :loading="form.processing" :disabled="form.employee_ids.length === 0">
                Add to {{ form.employee_ids.length }} {{ form.employee_ids.length === 1 ? 'employee' : 'employees' }}
            </Button>
        </template>
    </Modal>
</template>
