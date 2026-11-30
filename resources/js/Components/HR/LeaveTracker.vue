<script setup>
import { Link } from '@inertiajs/vue3';
import ApprovalTrail from '@cscro8/ui/Components/UI/ApprovalTrail.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { formatCalendarDate } from '../../Utils/datetime';
import { leaveDates, leaveStatusTones } from './leaveStatus';

/**
 * Where each leave application under way stands: filed, the supervisor, HR,
 * the head, the decision (the same trail as the application's own page).
 * A returned one offers its correction.
 */
defineProps({
    applications: { type: Array, required: true },
});
</script>

<template>
    <ul class="divide-y divide-border">
        <li v-for="application in applications" :key="application.id" class="py-4 first:pt-0 last:pb-0">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <Link :href="`/leave/applications/${application.id}`" class="font-medium text-link hover:underline">
                        {{ application.type_name }} · {{ application.reference_number }}
                    </Link>
                    <p class="text-xs text-text-muted">{{ leaveDates(application, formatCalendarDate) }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <StatusBadge :status="leaveStatusTones[application.status]" :label="application.status_label" />
                    <Button v-if="application.status === 'returned'" size="sm" variant="secondary" :href="`/my/leave/apply?resubmit=${application.id}`" icon="pencil">Correct</Button>
                </div>
            </div>
            <ApprovalTrail :trail="application.trail" :label="`Progress of ${application.reference_number}`" />
        </li>
    </ul>
</template>
