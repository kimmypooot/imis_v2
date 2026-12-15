<script setup>
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import { ref, useId } from 'vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import LdRecordModal from '../LdRecordModal.vue';
import { Link } from '@inertiajs/vue3';
import { formatCalendarDate } from '../../../Utils/datetime';

/**
 * A PDS section kept in another module (Section VI comes from Learning &
 * Development): shown read-only, as it will print. `manageLink` shows the
 * way to where it's edited (only on the employee's own PDS).
 */
defineProps({
    section: { type: Object, required: true },
    rows: { type: Array, required: true },
    manageLink: { type: Boolean, default: false },
    // Entry form options: with them, the employee can add a training right here (it goes to the L&D log for HRD review).
    ld: { type: Object, default: null },
});

const adding = ref(false);

const id = useId();
</script>

<template>
    <section :aria-labelledby="`${id}-title`" class="rounded-lg border border-border p-4">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <h3 :id="`${id}-title`" class="text-sm font-semibold text-text">{{ section.label }}</h3>
                <p class="mt-0.5 text-xs text-text-muted">
                    Kept in {{ section.managed_by.label }}: your approved and pending trainings appear here automatically.
                </p>
            </div>
            <div v-if="manageLink" class="flex shrink-0 flex-col items-end gap-1.5">
                <Button v-if="ld" size="sm" icon="plus" @click="adding = true">Add training</Button>
                <Link :href="section.managed_by.url" class="text-sm font-medium text-link hover:underline">
                    Manage in {{ section.managed_by.label }} →
                </Link>
            </div>
        </div>

        <EmptyState v-if="rows.length === 0" inline icon="documentText" title="None yet" class="mt-4" />
        <div v-else class="table-card mt-4">
            <table class="data-table">
                <caption class="sr-only">{{ section.label }}</caption>
                <thead>
                    <tr>
                        <th scope="col" class="font-semibold">Title</th>
                        <th scope="col" class="font-semibold">Dates</th>
                        <th scope="col" class="text-right font-semibold">Hours</th>
                        <th scope="col" class="font-semibold">Type</th>
                        <th scope="col" class="font-semibold">Conducted/sponsored by</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id">
                        <td class="text-text">{{ row.title }}</td>
                        <td class="whitespace-nowrap text-text-muted">
                            {{ formatCalendarDate(row.date_from) }}<template v-if="row.date_to && row.date_to !== row.date_from"> – {{ formatCalendarDate(row.date_to) }}</template>
                        </td>
                        <td class="text-right text-text-muted tabular-nums">{{ row.hours }}</td>
                        <td class="text-text-muted">{{ row.ld_type || '—' }}</td>
                        <td class="text-text-muted">{{ row.sponsor || '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <LdRecordModal
            v-if="ld"
            :open="adding"
            :record="null"
            url="/my/learning-development"
            :type-options="ld.typeOptions"
            :modality-options="ld.modalityOptions"
            :certificate-kilobytes="ld.certificateKilobytes"
            @close="adding = false"
        />
    </section>
</template>
