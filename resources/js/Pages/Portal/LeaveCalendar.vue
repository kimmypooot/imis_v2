<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import BusyRegion from '@cscro8/ui/Components/UI/BusyRegion.vue';
import { useBusy } from '../../Composables/useBusy';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import LeaveDetailsModal from '../../Components/HR/LeaveDetailsModal.vue';
import { formatCalendarDate } from '../../Utils/datetime';
import { leaveDates, leaveStatusTones } from '../../Components/HR/leaveStatus';

defineOptions({ layout: PortalLayout });

/**
 * HR-6c: your leave and the holidays, a month at a time (legacy
 * leave/calendar.php), plus co-workers in your division who've filed
 * leave (who is out, not the type of leave). Yours is green, theirs blue;
 * leave still under review or returned is outlined. Pick a day to list
 * everyone out that day.
 */
const props = defineProps({
    month: { type: String, required: true },
    leave: { type: Array, required: true },
    colleagues: { type: Array, required: true },
    division: { type: String, default: null },
    // The head of HRD, a Director IV / III and a Super Administrator see every office.
    seesEveryone: { type: Boolean, default: false },
    holidays: { type: Array, required: true },
});

const MAX_COLLEAGUES_PER_DAY = 2;

const [year, monthNumber] = props.month.split('-').map(Number);
const first = new Date(year, monthNumber - 1, 1);
const title = first.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
const pad = (n) => String(n).padStart(2, '0');
const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const { busy, handlers } = useBusy();
const shift = (by) => {
    const target = new Date(year, monthNumber - 1 + by, 1);
    router.get('/my/leave/calendar', { month: `${target.getFullYear()}-${pad(target.getMonth() + 1)}` }, { preserveScroll: true, ...handlers });
};

// Weeks from Sunday (Gregorian), with days outside the month left blank.
const weeks = computed(() => {
    const cells = [];
    const lead = first.getDay();
    for (let i = 0; i < lead; i++) cells.push(null);
    const last = new Date(year, monthNumber, 0).getDate();
    for (let day = 1; day <= last; day++) cells.push(new Date(year, monthNumber - 1, day));
    while (cells.length % 7) cells.push(null);
    return Array.from({ length: cells.length / 7 }, (_, index) => cells.slice(index * 7, index * 7 + 7));
});

const showDivision = ref(true);

const leaveOn = (date) => props.leave.filter((item) => (item.dates?.length ? item.dates.includes(iso(date)) : item.date_from <= iso(date) && item.date_to >= iso(date)));
// Co-workers' days already skip weekends and non-working holidays (server side).
// Filters for those who see every office: office, name, and approved-or-all.
const view = ref('month');
const officeFilter = ref('');
const search = ref('');
const pendingOnly = ref(false);
const offices = computed(() => [...new Set(props.colleagues.map((item) => item.office).filter(Boolean))].sort((a, b) => a.localeCompare(b)));
const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();
    return props.colleagues.filter((item) => (!officeFilter.value || item.office === officeFilter.value)
        && (!term || item.name.toLowerCase().includes(term))
        && (!pendingOnly.value || item.status !== 'approved'));
});
const colleaguesByDate = computed(() => {
    const map = {};
    for (const item of filtered.value) {
        for (const date of item.dates) (map[date] ??= []).push(item);
    }
    for (const list of Object.values(map)) list.sort((a, b) => a.name.localeCompare(b.name));
    return map;
});
const colleaguesOn = (date) => (showDivision.value ? colleaguesByDate.value[iso(date)] ?? [] : []);
const holidayOn = (date) => props.holidays.find((holiday) => holiday.date === iso(date));
const today = iso(new Date());

// Month days as ISO strings, and the timeline: one row per person under their office.
const monthDays = computed(() => Array.from({ length: new Date(year, monthNumber, 0).getDate() }, (_, index) => iso(new Date(year, monthNumber - 1, index + 1))));
const isWeekend = (day) => [0, 6].includes(new Date(`${day}T00:00:00`).getDay());
const timeline = computed(() => {
    const people = new Map();
    for (const item of filtered.value) {
        const key = item.employee_id ?? item.name;
        if (!people.has(key)) people.set(key, { key, name: item.name, surname: item.surname, office: item.office || 'No office', byDate: {} });
        for (const date of item.dates) people.get(key).byDate[date] = item;
    }
    const groups = {};
    for (const person of [...people.values()].sort((a, b) => a.surname.localeCompare(b.surname))) (groups[person.office] ??= []).push(person);
    return Object.entries(groups).sort(([a], [b]) => a.localeCompare(b)).map(([office, rows]) => ({ office, rows }));
});
const outOn = (day) => colleaguesByDate.value[day]?.length ?? 0;
const heat = (count) => (count >= 6 ? 'bg-primary/40' : count >= 3 ? 'bg-primary/25' : count > 0 ? 'bg-primary/10' : '');

const selected = ref(props.month === today.slice(0, 7) ? today : null);
const selectedColleagues = computed(() => (selected.value ? colleaguesByDate.value[selected.value] ?? [] : []));

const pending = (item) => item.status !== 'approved';
const colleagueLabel = (item) => `${item.name}${item.type_name ? ' — ' + item.type_name : ''} (${pending(item) ? 'filed, not yet approved' : 'approved'})`;

// The application open in the details modal; anyone may open a colleague's (HR and Top Management in full, co-workers a limited view).
const details = ref(null);
</script>

<template>
    <Head title="Leave Calendar" />

    <PageHeader title="Leave Calendar" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My Leave', href: '/my/leave' }, { label: 'Leave Calendar' }]">
        <template #actions>
            <Checkbox v-if="division || seesEveryone" id="cal-division" v-model="showDivision" :label="seesEveryone ? 'Show everyone' : 'Show my division'" />
            <div v-if="seesEveryone" class="inline-flex overflow-hidden rounded-md border border-border text-sm" role="group" aria-label="Calendar view">
                <button type="button" class="px-3 py-1.5" :class="view === 'month' ? 'bg-primary text-white' : 'bg-surface text-text'" :aria-pressed="view === 'month'" @click="view = 'month'">Month</button>
                <button type="button" class="px-3 py-1.5" :class="view === 'timeline' ? 'bg-primary text-white' : 'bg-surface text-text'" :aria-pressed="view === 'timeline'" @click="view = 'timeline'">By office</button>
            </div>
            <Button variant="secondary" @click="shift(-1)" aria-label="Previous month">‹</Button>
            <Button variant="secondary" @click="shift(1)" aria-label="Next month">›</Button>
            <Link href="/my/leave/apply" class="inline-flex items-center gap-2 rounded-md bg-success px-4 py-2 text-sm font-medium text-white hover:brightness-95">
                <Icon name="plus" size="sm" />File leave
            </Link>
        </template>
    </PageHeader>

    <BusyRegion :busy="busy">
        <Card v-if="seesEveryone" class="mb-3">
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-56">
                    <label for="cal-office" class="mb-1 block text-xs font-medium text-text-muted">Office</label>
                    <Select id="cal-office" v-model="officeFilter" :options="[{ value: '', label: 'All offices' }, ...offices.map((name) => ({ value: name, label: name }))]" />
                </div>
                <div class="w-56">
                    <label for="cal-search" class="mb-1 block text-xs font-medium text-text-muted">Employee</label>
                    <TextInput id="cal-search" v-model="search" type="search" placeholder="Search by name" />
                </div>
                <Checkbox id="cal-pending" v-model="pendingOnly" label="Awaiting decision only" />
                <p class="ml-auto text-xs text-text-muted" role="status">{{ filtered.length }} leave application(s) this month</p>
            </div>
        </Card>
        <Card v-if="seesEveryone && view === 'timeline'" :title="title" icon="calendar">
            <p v-if="!timeline.length" class="text-sm text-text-muted">No one matches these filters this month.</p>
            <div v-else class="overflow-x-auto">
                <table class="border-collapse text-xs">
                    <caption class="sr-only">Who is on leave each day of {{ title }}, by office</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 min-w-44 bg-surface px-2 py-1 text-left font-medium text-text-muted">Employee</th>
                            <th v-for="day in monthDays" :key="day" scope="col" class="w-6 min-w-6 px-0 py-1 text-center font-medium" :class="[isWeekend(day) ? 'bg-surface-muted text-text-muted' : 'text-text', day === today ? 'text-link' : '']">{{ Number(day.slice(8)) }}</th>
                        </tr>
                        <tr>
                            <th scope="row" class="sticky left-0 z-10 bg-surface px-2 py-1 text-left font-medium text-text-muted">Out</th>
                            <td v-for="day in monthDays" :key="day" class="px-0 py-1 text-center font-medium text-text" :class="heat(outOn(day))">{{ outOn(day) || '' }}</td>
                        </tr>
                    </thead>
                    <tbody v-for="group in timeline" :key="group.office">
                        <tr><th :colspan="monthDays.length + 1" scope="colgroup" class="sticky left-0 bg-surface-muted px-2 py-1 text-left font-semibold text-text">{{ group.office }} <span class="font-normal text-text-muted">({{ group.rows.length }})</span></th></tr>
                        <tr v-for="person in group.rows" :key="person.key">
                            <th scope="row" class="sticky left-0 z-10 truncate bg-surface px-2 py-1 text-left font-normal text-text">{{ person.name }}</th>
                            <td v-for="day in monthDays" :key="day" class="h-6 border border-border p-0" :class="isWeekend(day) ? 'bg-surface-muted' : ''">
                                <button
                                    v-if="person.byDate[day]"
                                    type="button"
                                    class="block h-full w-full text-2xs"
                                    :class="person.byDate[day].status === 'approved' ? 'bg-primary text-white' : 'border border-primary bg-surface text-link'"
                                    :aria-label="colleagueLabel({ ...person.byDate[day], name: `${person.name}, ${formatCalendarDate(day)}` })"
                                    :title="colleagueLabel(person.byDate[day])"
                                    @click="details = person.byDate[day].id"
                                >{{ person.byDate[day].type_code }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-text-muted">Solid: approved. Outlined: awaiting decision. Click a cell for the application.</p>
        </Card>
        <Card v-else :title="title" icon="calendar">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[42rem] table-fixed border-collapse text-sm">
                <caption class="sr-only">Your leave, your division's leave and holidays, {{ title }}</caption>
                <thead>
                    <tr>
                        <th v-for="day in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="day" scope="col" class="border-b border-border py-2 text-center text-xs font-medium text-text-muted">{{ day }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(week, index) in weeks" :key="index">
                        <td
                            v-for="(date, column) in week"
                            :key="column"
                            class="h-24 border border-border p-1 align-top"
                            :class="[
                                date && (date.getDay() === 0 || date.getDay() === 6) ? 'bg-surface-muted' : '',
                                date && iso(date) === today ? 'ring-2 ring-inset ring-primary' : '',
                                date && iso(date) === selected ? 'bg-primary/5' : '',
                            ]"
                        >
                            <template v-if="date">
                                <button
                                    type="button"
                                    class="w-full rounded-sm px-0.5 text-left text-xs font-semibold text-text hover:bg-surface-muted focus:outline-none focus:ring-2 focus:ring-focus-ring"
                                    :aria-label="`${formatCalendarDate(iso(date))}: show who is on leave`"
                                    :aria-pressed="iso(date) === selected"
                                    @click="selected = iso(date)"
                                >
                                    {{ date.getDate() }}
                                </button>
                                <Tooltip v-if="holidayOn(date)" :label="holidayOn(date).name" class="mt-0.5 w-full">
                                    <div class="min-w-0 flex-1 truncate rounded-sm bg-info-bg px-1 text-2xs text-info-fg">{{ holidayOn(date).name }}</div>
                                </Tooltip>
                                <Tooltip v-for="item in leaveOn(date)" :key="item.id" :label="`${item.name} (${pending(item) ? 'not yet approved' : 'approved'})`" class="mt-0.5 w-full">
                                    <Link
                                        :href="`/leave/applications/${item.id}`"
                                        class="block min-w-0 flex-1 truncate rounded-sm px-1 text-2xs"
                                        :class="pending(item) ? 'border border-warning text-warning-fg' : 'bg-success text-white'"
                                        :aria-label="`${item.name} (${pending(item) ? 'not yet approved' : 'approved'})`"
                                    >
                                        {{ item.code }}<template v-if="item.is_half_day"> ½ {{ item.half_day_period }}</template>
                                    </Link>
                                </Tooltip>
                                <Tooltip v-for="item in colleaguesOn(date).slice(0, MAX_COLLEAGUES_PER_DAY)" :key="`c${item.id}`" :label="colleagueLabel(item)" class="mt-0.5 w-full">
                                    <button
                                        type="button"
                                        class="block min-w-0 flex-1 truncate rounded-sm px-1 text-left text-2xs"
                                        :class="pending(item) ? 'border border-primary text-link' : 'bg-primary text-white'"
                                        :aria-label="colleagueLabel(item)"
                                        @click="details = item.id"
                                    >
                                        {{ item.surname }}<template v-if="item.type_code"> · {{ item.type_code }}</template><template v-if="item.is_half_day"> ½</template>
                                    </button>
                                </Tooltip>
                                <button
                                    v-if="colleaguesOn(date).length > MAX_COLLEAGUES_PER_DAY"
                                    type="button"
                                    class="mt-0.5 text-2xs font-medium text-link hover:underline"
                                    @click="selected = iso(date)"
                                >
                                    +{{ colleaguesOn(date).length - MAX_COLLEAGUES_PER_DAY }} more
                                </button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-text-muted">
            Green: your leave. <template v-if="seesEveryone">Blue: colleagues in every office. </template><template v-else-if="division">Blue: co-workers in {{ division }}. </template>Click one for details. Outlined: under review or returned. Light blue: holiday.
        </p>
    </Card>
    </BusyRegion>

    <Card v-if="(division || seesEveryone) && showDivision && selected" class="mt-3" icon="users" :title="`${seesEveryone ? 'Everyone' : 'Your division'} on ${formatCalendarDate(selected)}`">
        <p v-if="!selectedColleagues.length" class="text-sm text-text-muted">No one else {{ seesEveryone ? 'in any office' : `in ${division}` }} has filed leave for this day.</p>
        <ul v-else class="divide-y divide-border">
            <li v-for="item in selectedColleagues" :key="item.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                <div>
                    <div class="font-medium text-text">
                        <button type="button" class="text-link hover:underline" @click="details = item.id">{{ item.name }}</button><span v-if="seesEveryone && item.office" class="ml-2 text-xs font-normal text-text-muted">{{ item.office }}</span></div>
                    <div class="text-xs text-text-muted"><template v-if="item.type_name">{{ item.type_name }} · </template>{{ leaveDates(item, formatCalendarDate) }}</div>
                </div>
                <StatusBadge :status="leaveStatusTones[item.status]" :label="item.status_label" />
            </li>
        </ul>
    </Card>

    <LeaveDetailsModal :open="details !== null" :url="details ? `/my/leave/calendar/${details}` : null" @close="details = null" />
</template>
