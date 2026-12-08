<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Swimlane from '../../Components/Portal/Swimlane.vue';

defineOptions({ layout: PortalLayout });

defineProps({
    groups: { type: Array, required: true },
});

const slug = (title) => `flow-${title.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
</script>

<template>
    <Head title="HR process flows" />

    <PageHeader
        title="HR process flows"
        description="How each HR request or record moves, and who acts at each step. Read each chart left to right; the row shows who does it."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'User Guide', href: '/guide' }, { label: 'HR process flows' }]"
    />

    <div class="space-y-8">
        <nav aria-label="Sections" class="flex flex-wrap gap-2 print:hidden">
            <a v-for="group in groups" :key="group.title" :href="`#${slug(group.title)}`" class="rounded-full border border-border bg-surface px-3 py-1 text-sm text-link hover:bg-surface-muted">{{ group.title }}</a>
        </nav>

        <section v-for="group in groups" :id="slug(group.title)" :key="group.title" class="scroll-mt-20 space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ group.title }}</h2>
            <div v-for="flow in group.flows" :key="flow.title" class="space-y-2">
                <h3 class="text-sm font-semibold text-text">{{ flow.title }}</h3>
                <Swimlane :title="flow.title" :steps="flow.steps" />
                <p v-if="flow.note" class="text-sm text-text-muted">{{ flow.note }}</p>
            </div>
        </section>
    </div>
</template>
