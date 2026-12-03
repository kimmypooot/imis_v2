<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import InputError from '@cscro8/ui/Components/Forms/InputError.vue';

defineOptions({ layout: AdminLayout });

/**
 * DTR: the work arrangement calendar, laid out like Annex A of CSC OM No. 26,
 * s. 2026. Each week is 10-hour days (compressed workweek) or, when its
 * Friday is a holiday or work suspension, 8-hour days. The holidays decide
 * it; HRD can set a week by hand to follow a calendar from the Central Office.
 */
const props = defineProps({
    year: { type: Number, required: true },
    weeks: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const yearOptions = computed(() => Array.from({ length: 9 }, (_, index) => String(props.year - 4 + index)).map((value) => ({ value, label: value })));

const months = computed(() => MONTHS.map((name, index) => ({
    name,
    weeks: props.weeks.filter((week) => week.year === props.year && week.month === index + 1),
})).filter((month) => month.weeks.length));

const cell = {
    cww: { classes: 'bg-info-bg text-info-fg', label: 'CWW' },
    regular: { classes: 'bg-surface-muted text-text', label: 'Regular' },
    holiday: { classes: 'bg-warning-bg text-warning-fg', label: 'Holiday' },
    non_working: { classes: 'border border-dashed border-border text-text-muted', label: 'NWD' },
};

const editingWeek = ref(null);
const form = useForm({ week_start: '', arrangement: 'cww', reason: '' });
const open = (week) => {
    editingWeek.value = week.week_start;
    form.defaults({ week_start: week.week_start, arrangement: week.arrangement === 'cww' ? 'regular' : 'cww', reason: week.reason ?? '' }).reset();
    form.clearErrors();
};
const save = () => form.put('/admin/hr/dtr/work-calendar', { preserveScroll: true, onSuccess: () => { editingWeek.value = null; } });
const reset = (week) => router.delete(`/admin/hr/dtr/work-calendar/${week.week_start}`, { preserveScroll: true });
const goTo = (value) => router.get('/admin/hr/dtr/work-calendar', { year: value }, { preserveScroll: true });
</script>

<template>
    <Head title="Work calendar" />

    <PageHeader
        title="Work arrangement calendar"
        description="Which weeks are 10-hour compressed workweek days and which are 8-hour days, as in Annex A of CSC OM No. 26, s. 2026."
        :breadcrumbs="[{ label: 'Human Resources', href: '/admin/hr' }, { label: 'DTR Management', href: '/admin/hr/dtr' }, { label: 'Work calendar' }]"
    />

    <div class="space-y-3">
        <div class="flex flex-wrap items-end gap-3 rounded-md bg-surface-muted p-3">
            <div class="min-w-32">
                <label for="calendar-year" class="mb-1 block text-xs font-medium text-text-muted">Year</label>
                <Select id="calendar-year" :model-value="String(year)" :options="yearOptions" @update:model-value="goTo" />
            </div>
            <ul class="flex flex-wrap gap-2 pb-1 text-xs" aria-label="Legend">
                <li class="rounded-sm px-2 py-1" :class="cell.cww.classes">CWW: 10 hours, Monday to Thursday</li>
                <li class="rounded-sm px-2 py-1" :class="cell.regular.classes">Regular: 8 hours, reporting 7:00 to 9:00</li>
                <li class="rounded-sm px-2 py-1" :class="cell.holiday.classes">Holiday: no work</li>
                <li class="rounded-sm px-2 py-1" :class="cell.non_working.classes">NWD: compressed workweek non-working day</li>
            </ul>
        </div>

        <p class="text-sm text-text-muted">
            A week whose Friday is a holiday or work suspension is worked as 8-hour days from Monday to Thursday; any other week stays 10-hour.
            The weeks follow the holidays entered for {{ year }}; set a week by hand when the Central Office issues its own calendar or declares a suspension.
            Within-the-day suspensions don't change the arrangement.
        </p>

        <Card v-for="month in months" :key="month.name" :title="`${month.name} ${year}`" icon="calendar">
            <ul class="divide-y divide-border">
                <li v-for="week in month.weeks" :key="week.week_start" class="py-2">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="w-28 shrink-0 text-sm font-medium text-text">{{ week.label }}</span>
                        <ol class="grid min-w-0 flex-1 grid-cols-5 gap-1" :aria-label="`Week of ${week.label}`">
                            <li v-for="day in week.days" :key="day.date" class="min-w-0 rounded-sm px-2 py-1 text-center text-xs" :class="cell[day.kind].classes" :title="day.holiday || undefined">
                                <span class="block font-medium">{{ day.weekday }} {{ day.date.slice(8) }}</span>
                                <span class="block truncate">{{ day.kind === 'holiday' ? day.holiday : (day.hours ? `${day.hours} hrs` : cell[day.kind].label) }}</span>
                            </li>
                        </ol>
                        <div class="flex shrink-0 items-center gap-2">
                            <Badge :tone="week.arrangement === 'cww' ? 'info' : 'neutral'">{{ week.arrangement === 'cww' ? '10-hour week' : '8-hour week' }}</Badge>
                            <Badge v-if="week.source === 'set'" tone="warning">Set by HRD</Badge>
                            <Button v-if="canManage" type="button" size="sm" variant="secondary" @click="open(week)">Change</Button>
                            <Button v-if="canManage && week.source === 'set'" type="button" size="sm" variant="secondary" @click="reset(week)">Use holidays</Button>
                        </div>
                    </div>
                    <p v-if="week.reason" class="mt-1 text-xs text-text-muted">{{ week.reason }}</p>
                    <form v-if="editingWeek === week.week_start" class="mt-2 grid gap-3 rounded-md bg-surface-muted p-3 sm:grid-cols-3" @submit.prevent="save">
                        <div>
                            <label :for="`arr-${week.week_start}`" class="mb-1 block text-xs font-medium text-text-muted">Make this week</label>
                            <Select :id="`arr-${week.week_start}`" v-model="form.arrangement" :options="[{ value: 'cww', label: '10-hour days (CWW)' }, { value: 'regular', label: '8-hour days (regular)' }]" />
                            <InputError :message="form.errors.arrangement || form.errors.week_start" />
                        </div>
                        <TextInput :id="`reason-${week.week_start}`" v-model="form.reason" label="Reason (optional)" maxlength="160" :error="form.errors.reason" class="sm:col-span-2" />
                        <div class="flex gap-2 sm:col-span-3">
                            <Button type="submit" size="sm" :loading="form.processing">Save week</Button>
                            <Button type="button" size="sm" variant="secondary" @click="editingWeek = null">Cancel</Button>
                        </div>
                    </form>
                </li>
            </ul>
        </Card>
    </div>
</template>
