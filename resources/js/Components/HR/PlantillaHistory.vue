<script setup>
import { Link } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import { formatCalendarDate } from '../../Utils/datetime';
import { formatPeso } from '../../Utils/money';
import PositionTitle from './PositionTitle.vue';

/**
 * HR-4: the plantilla items someone has held, newest first — item,
 * position, grade and step, status, nature, period and monthly salary.
 * Shared by the HR record page and "My Employee Record". `linkItems`
 * links item numbers to the plantilla (for plantilla viewers).
 */
defineProps({
    periods: { type: Array, required: true },
    linkItems: { type: Boolean, default: false },
});

const period = (row) => `${row.date_from ? formatCalendarDate(row.date_from) : 'Start not set'} – ${row.date_to ? formatCalendarDate(row.date_to) : 'present'}`;
</script>

<template>
    <Card title="Plantilla" icon="grid" description="Positions held, with the salary in the schedule then in force.">
        <p v-if="periods.length === 0" class="text-sm text-text-muted">Not appointed to a plantilla item yet.</p>
        <div v-else class="table-card">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col" class="font-medium">Item</th>
                        <th scope="col" class="font-medium">Position</th>
                        <th scope="col" class="font-medium">SG / Step</th>
                        <th scope="col" class="font-medium">Status</th>
                        <th scope="col" class="font-medium">Period</th>
                        <th scope="col" class="text-right font-medium">Monthly salary</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in periods" :key="row.id">
                        <td class="align-top">
                            <Link v-if="linkItems" :href="`/admin/hr/plantilla/${row.item_id}`" class="font-medium text-link hover:underline">{{ row.item_number || 'No item no.' }}</Link>
                            <span v-else class="font-medium text-text">{{ row.item_number || 'No item no.' }}</span>
                        </td>
                        <td class="align-top text-text">
                            <PositionTitle :title="row.position_title" />
                            <div class="text-xs text-text-muted">{{ row.nature_label }}</div>
                        </td>
                        <td class="align-top tabular-nums text-text">{{ row.salary_grade ?? '—' }} / {{ row.step ?? '—' }}</td>
                        <td class="align-top">
                            <StatusBadge :status="row.current ? 'active' : 'logged_out'" :label="row.current ? `${row.status_label ?? 'Incomplete'} · Current` : row.status_label ?? 'Incomplete'" />
                        </td>
                        <td class="align-top text-text">
                            <span class="whitespace-nowrap">{{ period(row) }}</span>
                            <div v-if="row.end_reason" class="text-xs text-text-muted">{{ row.end_reason }}</div>
                        </td>
                        <td class="text-right align-top tabular-nums text-text">{{ formatPeso(row.monthly_salary) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>
