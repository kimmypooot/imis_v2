<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PortalLayout from '../../../Layouts/PortalLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import PortalCard from '../../../Components/Portal/PortalCard.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Dropdown from '@cscro8/ui/Components/UI/Dropdown.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';

defineOptions({ layout: PortalLayout });

const props = defineProps({
    applications: { type: Array, required: true },
});

// State
const search = ref('');
const selectedCategory = ref('all');
const selectedStatus = ref('all');
const showOnlyAccessible = ref(false);
const viewMode = ref('grid'); // 'grid' | 'list'
const isFilterOpen = ref(false);

// Debounced search
let searchDebounce = null;
const debouncedSearch = ref('');

watch(search, (value) => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        debouncedSearch.value = value;
    }, 200);
});

// Computed
const categories = computed(() => {
    const cats = new Set(props.applications.map(a => a.category).filter(Boolean));
    return ['all', ...Array.from(cats).sort()];
});

const filteredApplications = computed(() => {
    let result = props.applications;

    // Search filter
    const needle = debouncedSearch.value.trim().toLowerCase();
    if (needle) {
        result = result.filter(app =>
            [app.name, app.short_name, app.description, app.category].some(
                text => String(text ?? '').toLowerCase().includes(needle)
            )
        );
    }

    // Category filter
    if (selectedCategory.value !== 'all') {
        result = result.filter(app => app.category === selectedCategory.value);
    }

    // Status filter
    if (selectedStatus.value !== 'all') {
        result = result.filter(app => {
            if (selectedStatus.value === 'maintenance') return app.under_maintenance;
            if (selectedStatus.value === 'featured') return app.featured;
            if (selectedStatus.value === 'accessible') return !!app.url;
            if (selectedStatus.value === 'requires-access') return app.requires_access && !app.role;
            return true;
        });
    }

    // Accessible only
    if (showOnlyAccessible.value) {
        result = result.filter(app => !!app.url);
    }

    return result;
});

const stats = computed(() => ({
    total: props.applications.length,
    featured: props.applications.filter(a => a.featured).length,
    maintenance: props.applications.filter(a => a.under_maintenance).length,
    accessible: props.applications.filter(a => !!a.url).length,
    requiresAccess: props.applications.filter(a => a.requires_access && !a.role).length,
}));

// Keyboard shortcuts
onMounted(() => {
    const handleKeydown = (e) => {
        // Cmd/Ctrl + K to focus search
        if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
            e.preventDefault();
            document.getElementById('app-search')?.focus();
        }
        // Escape to clear search
        if (e.key === 'Escape') {
            if (document.activeElement?.id === 'app-search') {
                search.value = '';
                document.activeElement.blur();
            }
        }
    };
    document.addEventListener('keydown', handleKeydown);
    return () => document.removeEventListener('keydown', handleKeydown);
});

// Clear all filters
const clearFilters = () => {
    search.value = '';
    selectedCategory.value = 'all';
    selectedStatus.value = 'all';
    showOnlyAccessible.value = false;
};

// Toggle view mode
const setViewMode = (mode) => {
    viewMode.value = mode;
};

const statusOptions = [
    { value: 'all', label: 'All systems' },
    { value: 'accessible', label: 'Accessible to me' },
    { value: 'maintenance', label: 'Under maintenance' },
    { value: 'featured', label: 'Featured' },
    { value: 'requires-access', label: 'Requires access' },
];
</script>

<template>
    <Head title="Systems" />

    <PageHeader
        title="Systems"
        description="CSC RO VIII ITG systems you can access."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Systems' }]"
    >
        <template #actions>
            <Button
                v-if="search || selectedCategory !== 'all' || selectedStatus !== 'all' || showOnlyAccessible"
                variant="ghost"
                size="sm"
                @click="clearFilters"
                class="hidden sm:inline-flex"
            >
                <Icon name="funnel" size="sm" />
                Clear filters
            </Button>
            <Dropdown align="end" class="hidden sm:block">
                <template #trigger>
                    <Button variant="outline" size="sm" :icon="viewMode === 'grid' ? 'grid' : 'list'">
                        {{ viewMode === 'grid' ? 'Grid' : 'List' }}
                    </Button>
                </template>
                <template #content>
                    <button @click="setViewMode('grid')" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-text hover:bg-surface-muted" :class="{ 'font-medium': viewMode === 'grid' }">
                        <Icon name="grid" size="sm" />
                        Grid view
                    </button>
                    <button @click="setViewMode('list')" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-text hover:bg-surface-muted" :class="{ 'font-medium': viewMode === 'list' }">
                        <Icon name="list" size="sm" />
                        List view
                    </button>
                </template>
            </Dropdown>
        </template>
    </PageHeader>

    <!-- Stats Bar -->
    <div class="mb-4 flex flex-wrap items-center gap-1.5 overflow-x-auto pb-1" role="status" aria-label="System statistics">
        <div class="flex items-center gap-1 rounded-md bg-surface-muted px-2.5 py-1 text-xs font-medium text-text-muted whitespace-nowrap">
            <Icon name="grid" size="xs" />
            <span>{{ stats.total }} systems</span>
        </div>
        <div v-if="stats.featured" class="flex items-center gap-1 rounded-md bg-info-bg px-2.5 py-1 text-xs font-medium text-link whitespace-nowrap">
            <Icon name="star" size="xs" />
            <span>{{ stats.featured }} featured</span>
        </div>
        <div v-if="stats.maintenance" class="flex items-center gap-1 rounded-md bg-warning-bg px-2.5 py-1 text-xs font-medium text-warning-fg whitespace-nowrap">
            <Icon name="wrench" size="xs" />
            <span>{{ stats.maintenance }} maintenance</span>
        </div>
        <div v-if="stats.requiresAccess" class="flex items-center gap-1 rounded-md bg-danger-bg px-2.5 py-1 text-xs font-medium text-danger-fg whitespace-nowrap">
            <Icon name="lock" size="xs" />
            <span>{{ stats.requiresAccess }} request access</span>
        </div>
        <div class="flex items-center gap-1 rounded-md bg-success-bg px-2.5 py-1 text-xs font-medium text-success-fg whitespace-nowrap">
            <Icon name="check-circle" size="xs" />
            <span>{{ stats.accessible }} accessible</span>
        </div>
    </div>

    <!-- Search & Filters -->
    <div class="mb-4 stagger" :class="{ 'max-h-0 opacity-0 overflow-hidden': !isFilterOpen && !search && selectedCategory === 'all' && selectedStatus === 'all' && !showOnlyAccessible }">
        <div class="grid gap-3 sm:grid-cols-[1fr_auto_auto]">
            <!-- Search -->
            <div class="relative min-w-0">
                <label for="app-search" class="sr-only">Search systems</label>
                <Icon name="search" size="sm" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-text-muted" />
                <TextInput
                    id="app-search"
                    v-model="search"
                    placeholder="Search systems by name, description, or category…"
                    class="pr-3 pl-9"
                    autocomplete="off"
                    @focus="isFilterOpen = true"
                />
            </div>

            <!-- Category Filter -->
            <Select
                v-model="selectedCategory"
                :options="categories.map(c => ({ value: c, label: c === 'all' ? 'All categories' : c }))"
                class="w-full sm:w-48"
                placeholder="Category"
                @focus="isFilterOpen = true"
            >
                <template #trigger="{ open }">
                    <div class="relative flex cursor-pointer items-center gap-2 rounded-md border border-border bg-surface px-3 py-2 text-sm text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring min-w-0" :class="{ 'border-primary': open }">
                        <Icon name="tag" size="sm" class="text-text-muted shrink-0" />
                        <span class="min-w-0">{{ selectedCategory === 'all' ? 'Category' : selectedCategory }}</span>
                        <Icon :name="open ? 'chevronUp' : 'chevronDown'" size="sm" class="text-text-muted ml-auto shrink-0" />
                    </div>
                </template>
            </Select>

            <!-- Status Filter -->
            <Select
                v-model="selectedStatus"
                :options="statusOptions"
                class="w-full sm:w-52"
                placeholder="Status"
                @focus="isFilterOpen = true"
            >
                <template #trigger="{ open }">
                    <div class="relative flex cursor-pointer items-center gap-2 rounded-md border border-border bg-surface px-3 py-2 text-sm text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring min-w-0" :class="{ 'border-primary': open }">
                        <Icon name="funnel" size="sm" class="text-text-muted shrink-0" />
                        <span class="min-w-0">{{ statusOptions.find(o => o.value === selectedStatus)?.label || 'Status' }}</span>
                        <Icon :name="open ? 'chevronUp' : 'chevronDown'" size="sm" class="text-text-muted ml-auto shrink-0" />
                    </div>
                </template>
            </Select>
        </div>

        <!-- Additional Filters Row -->
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <Checkbox v-model="showOnlyAccessible" />
                <span class="text-sm text-text">Show only systems I can access</span>
            </label>

            <div v-if="search || selectedCategory !== 'all' || selectedStatus !== 'all' || showOnlyAccessible" class="flex items-center gap-2 text-sm text-text-muted">
                <span>{{ filteredApplications.length }} of {{ props.applications.length }} systems</span>
                <Button variant="ghost" size="sm" @click="clearFilters">
                    <Icon name="rotate-ccw" size="xs" />
                    Clear
                </Button>
            </div>
        </div>
    </div>

    <!-- View Mode Toggle (Mobile) -->
    <div class="mb-4 flex items-center justify-end sm:hidden">
        <div class="inline-flex rounded-md border border-border bg-surface p-1" role="group" aria-label="View mode">
            <button
                @click="setViewMode('grid')"
                :class="[
                    'p-2 rounded transition-colors',
                    viewMode === 'grid' ? 'bg-primary text-white' : 'text-text hover:bg-surface-muted'
                ]"
                :aria-pressed="viewMode === 'grid'"
                aria-label="Grid view"
            >
                <Icon name="grid" size="sm" />
            </button>
            <button
                @click="setViewMode('list')"
                :class="[
                    'p-2 rounded transition-colors',
                    viewMode === 'list' ? 'bg-primary text-white' : 'text-text hover:bg-surface-muted'
                ]"
                :aria-pressed="viewMode === 'list'"
                aria-label="List view"
            >
                <Icon name="list" size="sm" />
            </button>
        </div>
    </div>

    <!-- Applications Grid/List -->
    <div v-if="filteredApplications.length" :class="[
        'stagger',
        viewMode === 'grid' ? 'grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' : 'space-y-2.5'
    ]" role="list" aria-label="Systems">
        <PortalCard
            v-for="application in filteredApplications"
            :key="application.id"
            :href="`/applications/${application.id}`"
            :icon="application.icon || 'grid'"
            :title="application.name"
            :subtitle="application.short_name"
            :description="application.description"
            :featured="application.featured"
            :maintenance="application.under_maintenance"
            :class="viewMode === 'list' ? 'gap-4 p-3' : ''"
        >
            <template #default>
                <!-- The PortalCard renders as a link, so we add status badges inside -->
                <div v-if="application.under_maintenance || application.featured || application.requires_access || application.external" class="mt-2 flex flex-wrap items-center gap-1.5">
                    <Badge v-if="application.under_maintenance" tone="warning" size="sm">
                        <Icon name="wrench" size="xs" class="me-0.5" />
                        Maintenance
                    </Badge>
                    <Badge v-else-if="application.featured" tone="info" size="sm">
                        <Icon name="star" size="xs" class="me-0.5" />
                        Featured
                    </Badge>
                    <Badge v-if="application.requires_access && !application.role" tone="danger" size="sm">
                        <Icon name="lock" size="xs" class="me-0.5" />
                        Request access
                    </Badge>
                    <Badge v-if="application.external" tone="success" size="sm">
                        <Icon name="external-link" size="xs" class="me-0.5" />
                        External
                    </Badge>
                    <span v-if="application.category" class="px-2 py-0.5 text-[0.625rem] font-medium uppercase tracking-wide text-text-muted bg-surface-muted rounded">
                        {{ application.category }}
                    </span>
                </div>

                <!-- Access indicator for list view -->
                <div v-if="viewMode === 'list' && application.role" class="flex items-center gap-2 text-xs text-text-muted">
                    <Icon name="user-check" size="xs" />
                    <span>Your role: {{ application.role }}</span>
                </div>
            </template>
        </PortalCard>
    </div>

    <!-- Empty State -->
    <EmptyState
        v-else
        icon="grid"
        :title="props.applications.length ? 'No system matches your filters' : 'No systems available'"
        :description="props.applications.length
            ? 'Try adjusting your search or filters.'
            : 'Systems registered in the directory will appear here.'"
    >
        <template v-if="props.applications.length" #actions>
            <Button variant="secondary" @click="clearFilters">
                <Icon name="rotate-ccw" size="sm" />
                Clear all filters
            </Button>
        </template>
    </EmptyState>

    <!-- Keyboard Shortcut Hint -->
    <div class="mt-6 hidden sm:block text-center text-xs text-text-muted">
        <kbd class="px-2 py-0.5 rounded bg-surface-muted border border-border font-mono">⌘</kbd>
        <span class="mx-1">+</span>
        <kbd class="px-2 py-0.5 rounded bg-surface-muted border border-border font-mono">K</kbd>
        <span class="ml-2">to focus search</span>
    </div>
</template>