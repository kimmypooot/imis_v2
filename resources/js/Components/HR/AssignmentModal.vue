<script setup>
import UploadProgress from '../Forms/UploadProgress.vue';
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import InputLabel from '@cscro8/ui/Components/Forms/InputLabel.vue';
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';
import HelperText from '@cscro8/ui/Components/Forms/HelperText.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { formatDateTime } from '../../Utils/datetime';

/**
 * HR-1b: record or correct one movement (reassignment, detail,
 * designation, return to mother unit), with its order and an optional
 * scan (filed in the 201 file as an Office Order). Edits go as POST +
 * _method=PUT so a scan can ride along. `entry` null = recording.
 *
 * A designation can head the office, as Officer-in-Charge or Caretaker (a
 * concurrent capacity): it may hand the office's staff over to the
 * designee as their immediate supervisor, and give them back their
 * previous supervisors when it ends.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
    entry: { type: Object, default: null },
    url: { type: String, required: true /** collection URL; entry id is appended for edits */ },
    currentOfficeId: { type: Number, default: null },
    kindOptions: { type: Array, required: true },
    capacityOptions: { type: Array, required: true /** HeadCapacity::options() */ },
    officeOptions: { type: Array, required: true },
    scanKilobytes: { type: Number, required: true },
});

const emit = defineEmits(['close']);

const blank = {
    kind: 'reassignment', head_capacity: '', from_unit_id: '', to_unit_id: '', effective_date: '', end_date: '',
    order_number: '', order_date: '', remarks: '', scan: null,
    hand_over_supervision: true, restore_supervision: true,
};

const form = useForm({ ...blank });
const editing = computed(() => props.entry !== null);
const hasEndDate = computed(() => ['detail', 'designation'].includes(form.kind));
// Heading the office = a capacity is chosen (Officer-in-Charge, Caretaker or Head).
const asHead = computed(() => form.kind === 'designation' && !!form.head_capacity);
const capacityChoices = computed(() => [
    { value: '', label: 'Serves in the office (not its head)' },
    ...props.capacityOptions.map((option) => ({ value: option.value, label: option.label })),
]);
const handedAt = computed(() => props.entry?.supervision_handed_at ?? null);
const restoredAt = computed(() => props.entry?.supervision_restored_at ?? null);

watch(
    () => [props.open, props.entry?.id],
    ([open]) => {
        if (!open) return;
        const source = props.entry ?? { from_unit_id: props.currentOfficeId };
        form.defaults(Object.fromEntries(Object.keys(blank).map((key) => [key, key === 'scan' ? null : (source[key] ?? blank[key])])));
        form.reset();
        form.clearErrors();
    },
);

// A return goes back to the mother unit: the office they're in now.
watch(
    () => form.kind,
    (kind) => {
        if (kind === 'return' && !editing.value && props.currentOfficeId) form.to_unit_id = props.currentOfficeId;
    },
);

const hint = computed(
    () =>
        ({
            reassignment: "Moves the person's office to the new one when it takes effect (today, or on a future date).",
            detail: 'Temporary. The person stays under their mother unit; a later "Return to mother unit" ends it.',
            designation: "The person's office doesn't change. As Officer-in-Charge or Caretaker, they also see that office's staff records while it runs (with the Supervisor role).",
            return: 'Ends any detail still running on this date.',
        })[form.kind],
);

const submit = () => {
    const options = { preserveScroll: true, forceFormData: true, onSuccess: () => emit('close') };
    const data = (values) => ({
        ...values,
        end_date: hasEndDate.value ? values.end_date : '',
        as_head: asHead.value,
        head_capacity: asHead.value ? values.head_capacity : '',
        hand_over_supervision: asHead.value && values.hand_over_supervision,
        restore_supervision: asHead.value && values.restore_supervision,
        ...(editing.value ? { _method: 'put' } : {}),
    });

    form.transform(data).post(editing.value ? `${props.url}/${props.entry.id}` : props.url, options);
};

const field = 'mt-1 block w-full';
</script>

<template>
    <Modal
        :open="open"
        :title="editing ? 'Correct movement' : 'Record movement'"
        :icon="editing ? 'pencil' : 'plus'"
        :tone="editing ? 'primary' : 'success'"
        size="lg"
        @close="emit('close')"
    >
        <form id="assignment-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
            <div class="sm:col-span-2">
                <InputLabel for="assignment-kind" required>Kind</InputLabel>
                <Select id="assignment-kind" v-model="form.kind" :class="field" :options="kindOptions" required :invalid="!!form.errors.kind" />
                <HelperText for="assignment-kind">{{ hint }}</HelperText>
                <InputError :message="form.errors.kind" />
            </div>

            <fieldset v-if="form.kind === 'designation'" class="space-y-2 rounded-md border border-border p-3 sm:col-span-2">
                <legend class="px-1 text-sm font-medium text-text">Capacity</legend>
                <Select
                    id="assignment-capacity"
                    v-model="form.head_capacity"
                    :class="field"
                    :options="capacityChoices"
                    aria-label="Capacity"
                    aria-describedby="assignment-capacity-hint"
                    :invalid="!!form.errors.head_capacity"
                />
                <p id="assignment-capacity-hint" class="text-xs text-text-muted">
                    As the order says. Officer-in-Charge and Caretaker head a second office in a concurrent capacity; Head is for an office that is part of the person's one place of assignment (e.g. the Tacloban and Palo field offices in Leyte).
                </p>
                <InputError :message="form.errors.head_capacity" />
                <template v-if="asHead">
                    <Checkbox
                        v-if="!handedAt"
                        id="assignment-hand-over"
                        v-model="form.hand_over_supervision"
                        label="Make them the immediate supervisor of this office's staff when it takes effect"
                    />
                    <p v-else class="text-sm text-text-muted">The office's staff were handed over to them on {{ formatDateTime(handedAt) }}.</p>
                    <Checkbox
                        v-if="!restoredAt"
                        id="assignment-restore"
                        v-model="form.restore_supervision"
                        label="When it ends, give the staff back their previous supervisors"
                    />
                    <p v-else class="text-sm text-text-muted">Previous supervisors were given back on {{ formatDateTime(restoredAt) }}.</p>
                    <p class="text-xs text-text-muted">
                        Only staff whose supervisor is still this person are given back, so changes HR made in the meantime stay. Leave already filed keeps its approver.
                    </p>
                </template>
                <InputError :message="form.errors.as_head" />
            </fieldset>

            <div v-if="form.kind !== 'designation'">
                <InputLabel for="assignment-from">From office</InputLabel>
                <Select id="assignment-from" v-model="form.from_unit_id" :class="field" :options="officeOptions" placeholder="— Current office —" :invalid="!!form.errors.from_unit_id" />
                <InputError :message="form.errors.from_unit_id" />
            </div>
            <div :class="form.kind === 'designation' ? 'sm:col-span-2' : ''">
                <InputLabel for="assignment-to" required>
                    {{ form.kind === 'designation' ? 'Designated to' : form.kind === 'return' ? 'Mother unit' : 'To office' }}</InputLabel>
                <Select id="assignment-to" v-model="form.to_unit_id" :class="field" :options="officeOptions" placeholder="— Select —" required :invalid="!!form.errors.to_unit_id" />
                <InputError :message="form.errors.to_unit_id" />
            </div>

            <div>
                <TextInput id="assignment-effective" v-model="form.effective_date" type="date" label="Effective date" required :error="form.errors.effective_date" />
            </div>
            <div v-if="hasEndDate">
                <TextInput
                    id="assignment-end"
                    v-model="form.end_date"
                    type="date"
                    :label="asHead ? 'End date (blank = until further notice)' : 'End date (if known)'"
                    :error="form.errors.end_date"
                />
            </div>

            <div>
                <TextInput id="assignment-order-number" v-model="form.order_number" label="Office/Special Order No." :error="form.errors.order_number" />
            </div>
            <div>
                <TextInput id="assignment-order-date" v-model="form.order_date" type="date" label="Order date" :error="form.errors.order_date" />
            </div>

            <div class="sm:col-span-2">
                <InputLabel for="assignment-remarks">Remarks</InputLabel>
                <Textarea id="assignment-remarks" v-model="form.remarks" class="mt-1" :invalid="!!form.errors.remarks" />
                <InputError :message="form.errors.remarks" />
            </div>

            <div class="sm:col-span-2">
                <InputLabel for="assignment-scan">Scanned order (optional)</InputLabel>
                <p v-if="entry?.has_scan" class="mt-1 text-sm text-text">A scan is already filed. Choosing a file adds the new one to the 201 file and links it here.</p>
                <FileInput
                    id="assignment-scan"
                    v-model="form.scan"
                    class="mt-1"
                    accept="application/pdf,image/jpeg,image/png"
                    :max-size-mb="Math.round(scanKilobytes / 1024)"
                    :invalid="!!form.errors.scan"
                    :hint="`PDF, JPG or PNG, up to ${Math.round(scanKilobytes / 1024)} MB. Filed in the 201 file as an Office Order.`"
                />
                <InputError :message="form.errors.scan" />
            </div>
        </form>

        <template #footer>
            <UploadProgress :form="form" :when="!!form.scan" class="mr-auto" />
            <Button variant="secondary" @click="emit('close')" icon="close">Cancel</Button>
            <Button type="submit" form="assignment-form" :variant="editing ? 'primary' : 'success'" :loading="form.processing">
                {{ editing ? 'Save changes' : 'Record movement' }}
            </Button>
        </template>
    </Modal>
</template>
