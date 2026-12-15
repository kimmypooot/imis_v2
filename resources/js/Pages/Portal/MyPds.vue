<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PdsEditor from '../../Components/HR/Pds/PdsEditor.vue';
import PdsPhotoCard from '../../Components/HR/Pds/PdsPhotoCard.vue';

defineOptions({ layout: PortalLayout });

/**
 * HR-2 self-service: your own Personal Data Sheet (CS Form No. 212,
 * Revised 2026) — fill it in and print it; it is signed and sworn
 * to on paper. Needs an employee record from HR first.
 */
defineProps({
    schema: { type: Object, default: null },
    pds: { type: Object, default: null },
    photoUrl: { type: String, default: null },
    ld: { type: Object, default: null },
});
</script>

<template>
    <Head title="My Personal Data Sheet" />

    <PageHeader
        title="My Personal Data Sheet"
        description="CS Form No. 212 (Revised 2026). Keep it complete and current. Indicate N/A if not applicable, and don't abbreviate. Misrepresentation may lead to administrative or criminal cases."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'My Personal Data Sheet' }]"
    >
        <template v-if="pds" #actions>
            <a
                href="/my/pds/print"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-2 rounded-md border border-border bg-surface px-4 py-2 text-sm font-medium text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
            >
                <Icon name="printer" size="sm" />Print<span class="sr-only"> (opens in a new tab)</span>
            </a>
        </template>
    </PageHeader>

    <div v-if="pds" class="space-y-3">
        <PdsEditor :schema="schema" :pds="pds" url="/my/pds" manage-links :ld="ld">
            <template #photo>
                <PdsPhotoCard :photo-url="photoUrl" url="/my/pds/photo" />
            </template>
        </PdsEditor>
    </div>
    <EmptyState
        v-else
        icon="clipboard"
        title="Your employee record isn't set up yet"
        description="HR needs to set up your employee record before you can fill in your Personal Data Sheet. Contact the Human Resource Division."
    />

</template>
