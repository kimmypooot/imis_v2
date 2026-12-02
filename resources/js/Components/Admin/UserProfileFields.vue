<script setup>
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import { computed, watch } from 'vue';

/**
 * The legacy Add/Edit User profile fields, shared by both modals. Binds
 * straight to the parent's Inertia form (`form.first_name`, …) so errors
 * come back on the same keys.
 */
const props = defineProps({
    form: { type: Object, required: true },
    officeOptions: { type: Array, required: true },
    idPrefix: { type: String, required: true },
    // Division Chief / Field Director: the labels, and whether this viewer may set it.
    designationOptions: { type: Array, default: () => [] },
    canDesignate: { type: Boolean, default: false },
    // Atty., Dr., … — shown in front of the name, never part of it.
    honorificOptions: { type: Array, default: () => [] },
    plantillaItemOptions: { type: Array, default: () => [] },
    canAppoint: { type: Boolean, default: false },
    // Employment status: [{ value, label, plantilla }]. Plantilla staff pick the item they hold; the rest give a designation.
    employmentStatusOptions: { type: Array, default: () => [] },
    // Editing: the status is kept on the employee record, so it is shown but not changed here.
    statusLocked: { type: Boolean, default: false },
});

// The designation the chosen office takes (RSU → Division Chief, field/satellite → Field Director).
const officeDesignation = computed(() => {
    const office = props.officeOptions
        .flatMap((group) => group.options ?? [group])
        .find((option) => String(option.value) === String(props.form.organizational_unit_id));

    return props.designationOptions.find((option) => option.value === office?.designation) ?? null;
});

// Another type of office: the designation no longer fits.
watch(officeDesignation, (designation) => {
    if (props.form.office_designation && props.form.office_designation !== designation?.value) {
        props.form.office_designation = '';
    }
});

const honorifics = computed(() => [{ value: '', label: 'None' }, ...props.honorificOptions.map((title) => ({ value: title, label: title }))]);

// Vacant items, plus the one this person holds now.
const itemOptions = computed(() => [
    { value: '', label: '— Not set —' },
    ...props.plantillaItemOptions
        .filter((item) => item.vacant || item.value === props.form.plantilla_item_id)
        .map(({ value, label }) => ({ value, label })),
]);

const statusItems = computed(() => [{ value: '', label: '— Not set —' }, ...props.employmentStatusOptions.map(({ value, label }) => ({ value, label }))]);

// Casual, contractual, Job Order and Contract of Service staff hold no plantilla item: they give a designation instead.
const nonPlantilla = computed(() => props.employmentStatusOptions.find((option) => option.value === props.form.employment_status)?.plantilla === false);

watch(nonPlantilla, (isNonPlantilla) => {
    if (props.statusLocked) return;
    if (isNonPlantilla) props.form.plantilla_item_id = '';
    else props.form.designation = '';
});

const statusHelp = computed(() => {
    if (props.statusLocked) return 'Kept on the employee record (Human Resources → Employees).';
    if (!props.canAppoint) return 'Setting the status is part of the appointment (needs plantilla.manage).';

    return 'Casual, contractual, Job Order and Contract of Service staff hold no plantilla item: give a designation instead.';
});

const positionHelp = computed(() => {
    if (!props.canAppoint) return 'Changing the position is a plantilla appointment (needs plantilla.manage).';
    if (!props.form.plantilla_item_id && props.form.position) return `Current title "${props.form.position}" is not linked to an item. Pick one to link it.`;

    return null;
});

const sexOptions = [
    { value: '', label: 'Prefer not to say' },
    { value: 'male', label: 'Male' },
    { value: 'female', label: 'Female' },
];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-[6.5rem_1fr_1fr_1fr_6rem]">
        <FormGroup :id="`${idPrefix}-honorific`" label="Title" :error="form.errors.honorific">
            <Select :id="`${idPrefix}-honorific`" v-model="form.honorific" :options="honorifics" />
        </FormGroup>
        <div>
            <TextInput :id="`${idPrefix}-first_name`" v-model="form.first_name" label="First name" required :error="form.errors.first_name" />
        </div>
        <div>
            <TextInput :id="`${idPrefix}-middle_name`" v-model="form.middle_name" label="Middle name" :error="form.errors.middle_name" />
        </div>
        <div>
            <TextInput :id="`${idPrefix}-last_name`" v-model="form.last_name" label="Last name" required :error="form.errors.last_name" />
        </div>
        <div>
            <TextInput :id="`${idPrefix}-name_extension`" v-model="form.name_extension" label="Ext. (Jr.)" :error="form.errors.name_extension" />
        </div>
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <TextInput :id="`${idPrefix}-email`" v-model="form.email" type="email" label="Email" required :error="form.errors.email" />
        </div>
        <FormGroup :id="`${idPrefix}-sex`" label="Sex" :error="form.errors.sex">
            <Select :id="`${idPrefix}-sex`" v-model="form.sex" :options="sexOptions" />
        </FormGroup>
        <div>
            <TextInput :id="`${idPrefix}-birthday`" v-model="form.birthday" type="date" label="Birthday" :error="form.errors.birthday" />
        </div>
        <div v-if="employmentStatusOptions.length">
            <!-- The explanation sits in an info icon beside the label, not under the field. -->
            <div class="flex items-center gap-1.5">
                <InputLabel :for="`${idPrefix}-status`">Employment status</InputLabel>
                <Tooltip :label="statusHelp">
                    <button
                        type="button"
                        class="rounded-full text-text-muted hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                        :aria-label="`About the employment status: ${statusHelp}`"
                    >
                        <Icon name="info" size="sm" />
                    </button>
                </Tooltip>
            </div>
            <div class="mt-1">
                <Select :id="`${idPrefix}-status`" v-model="form.employment_status" :options="statusItems" :disabled="!canAppoint || statusLocked" />
            </div>
            <InputError :message="form.errors.employment_status" :for="`${idPrefix}-status`" />
        </div>
        <div v-if="nonPlantilla">
            <TextInput
                :id="`${idPrefix}-designation`"
                v-model="form.designation"
                label="Designation"
                placeholder="e.g. Driver"
                :disabled="statusLocked"
                :error="form.errors.designation"
            />
            <p v-if="statusLocked" class="mt-1 text-xs text-text-muted">Recorded with their contract on the Non-Plantilla page.</p>
        </div>
        <FormGroup
            v-else
            :id="`${idPrefix}-position`"
            label="Position (plantilla item)"
            :error="form.errors.plantilla_item_id"
            :helper-text="positionHelp"
        >
            <Select :id="`${idPrefix}-position`" v-model="form.plantilla_item_id" :options="itemOptions" :disabled="!canAppoint" />
        </FormGroup>
        <FormGroup :id="`${idPrefix}-office`" label="Division / Office" :error="form.errors.organizational_unit_id" class="sm:col-span-2">
            <Select
                :id="`${idPrefix}-office`"
                v-model="form.organizational_unit_id"
                :options="[{ value: '', label: '— Not set —' }, ...officeOptions]"
            />
        </FormGroup>
        <FormGroup
            v-if="officeDesignation"
            :id="`${idPrefix}-designation`"
            label="Designation"
            :error="form.errors.office_designation"
            :helper-text="`The ${officeDesignation.label} is overall admin of the office's systems. One per office.`"
            class="sm:col-span-2"
        >
            <Select
                :id="`${idPrefix}-designation`"
                v-model="form.office_designation"
                :options="[{ value: '', label: '— None —' }, officeDesignation]"
                :disabled="!canDesignate"
            />
        </FormGroup>
    </div>
</template>
