<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import BusyRegion from '@cscro8/ui/Components/UI/BusyRegion.vue';
import { useBusy } from '../../Composables/useBusy';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { formatCalendarDate } from '../../Utils/datetime';
import LeaveCard from '../../Components/HR/LeaveCard.vue';
import LeaveTracker from '../../Components/HR/LeaveTracker.vue';

defineOptions({ layout: PortalLayout });

/**
 * HR-6a self-service: your leave credits and leave card, read-only, with
 * shortcuts to everything else about leave (filing, tracking, the
 * calendar, monetization, flexible work).
 */
defineProps({
    hasRecord: { type: Boolean, required: true },
    year: { type: Number, default: null },
    years: { type: Array, default: () => [] },
    balances: { type: Array, default: () => [] },
    familyVisit: { type: Object, default: null },
    card: { type: Object, default: null },
    monthly: { type: Object, default: null },
    // Applications under way, newest first: the latest is tracked here.
    inProgress: { type: Array, default: () => [] },
    // Compensatory Time Off left: hours and the soonest expiry (null when none).
    cto: { type: Object, default: null },
    nextLeave: { type: Object, default: null },
});

const { busy, handlers } = useBusy();
const changeYear = (value) => router.get('/my/leave', { year: value }, { preserveScroll: true, ...handlers });

const shortcuts = [
    { label: 'My applications', href: '/my/leave/applications', icon: 'clipboard' },
    { label: 'Leave calendar', href: '/my/leave/calendar', icon: 'calendar' },
    { label: 'Monetization', href: '/my/leave/monetization', icon: 'database' },
    { label: 'Flexible work', href: '/my/flexible-work', icon: 'desktop' },
];
</script>

<template>
    <Head title="My Leave" />

    <PageHeader
        title="My Leave"
        description="Your leave days as HR keeps them. If something looks wrong, contact the Human Resource Division."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My Leave' }]"
    >
        <template v-if="hasRecord" #actions>
            <Button variant="success" href="/my/leave/apply"><Icon name="plus" size="sm" />File leave</Button>
        </template>
    </PageHeader>

    <div v-if="hasRecord">
        <BusyRegion :busy="busy">
            <LeaveCard plain :year="year" :years="years" :balances="balances" :family-visit="familyVisit" :card="card" :monthly="monthly" @year="changeYear">
                <p v-if="nextLeave" class="text-sm text-text">
                    Next approved leave:
                    <Link :href="`/leave/applications/${nextLeave.id}`" class="font-medium text-link hover:underline">{{ nextLeave.type_name }}, {{ nextLeave.dates_label }}</Link>
                </p>

                <nav aria-label="Leave shortcuts" class="flex flex-wrap gap-2">
                    <Button v-for="shortcut in shortcuts" :key="shortcut.href" variant="secondary" size="sm" :href="shortcut.href" :icon="shortcut.icon">{{ shortcut.label }}</Button>
                </nav>

                <Card v-if="inProgress.length" title="Your latest application" icon="activity">
                    <template #actions>
                        <Link href="/my/leave/applications" class="text-sm font-medium text-link hover:underline">
                            {{ inProgress.length > 1 ? `${inProgress.length - 1} more in progress` : 'All applications' }}
                        </Link>
                    </template>
                    <LeaveTracker :applications="inProgress.slice(0, 1)" />
                </Card>

                <Card v-if="cto" title="Compensatory Time Off" icon="clock">
                    <p class="text-sm text-text">
                        You have <strong class="tabular-nums">{{ cto.remaining }}</strong> ({{ cto.days }} day{{ cto.days === 1 ? '' : 's' }}) left.
                        Some of it expires on <strong>{{ formatCalendarDate(cto.expires_on) }}</strong>, so use it before then. To use it, file leave and choose Compensatory Time Off.
                    </p>
                </Card>
            </LeaveCard>
        </BusyRegion>
    </div>
    <Card v-else>
        <EmptyState
            icon="clipboard"
            title="No employee record yet"
            description="HR hasn't set up your employee record. Contact the Human Resource Division if you think this is a mistake."
        />
    </Card>
</template>
