<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { timeAgo } from '../../Utils/datetime';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Table from '@cscro8/ui/Components/UI/Table.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import Tabs from '@cscro8/ui/Components/UI/Tabs.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import Skeleton from '@cscro8/ui/Components/UI/Skeleton.vue';
import Spinner from '@cscro8/ui/Components/UI/Spinner.vue';
import ProgressBar from '@cscro8/ui/Components/UI/ProgressBar.vue';
import ProgressRing from '@cscro8/ui/Components/UI/ProgressRing.vue';
import UploadProgress from '../../Components/Forms/UploadProgress.vue';
import LoadingState from '@cscro8/ui/Components/UI/LoadingState.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Dropdown from '@cscro8/ui/Components/UI/Dropdown.vue';
import Tooltip from '@cscro8/ui/Components/UI/Tooltip.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import PasswordInput from '@cscro8/ui/Components/Forms/PasswordInput.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import Radio from '@cscro8/ui/Components/Forms/Radio.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import ConfirmDialog from '@cscro8/ui/Components/Feedback/ConfirmDialog.vue';
import { toast } from '@cscro8/ui/Composables/useDialog.js';

defineOptions({ layout: AdminLayout });

// Local-only demo state — nothing here reaches the server.
const demoText = ref('');
const demoPassword = ref('');
const demoChecked = ref(true);
const demoSwitch = ref(true);
const demoRadio = ref('a');
const demoSelect = ref('');
const demoFile = ref(null);
const buttonLoading = ref(false);
const modalOpen = ref(false);
const confirmOpen = ref(false);
const confirmProcessing = ref(false);

const buttonSaved = ref(false);
const buttonOpen = ref(false);

/** Saving… for a moment, then Saved, then back: what a form's processing and recentlySuccessful do. */
const toggleButtonLoading = () => {
    buttonLoading.value = true;
    setTimeout(() => {
        buttonLoading.value = false;
        buttonSaved.value = true;
        setTimeout(() => (buttonSaved.value = false), 1600);
    }, 1200);
};

const runConfirm = () => {
    confirmProcessing.value = true;
    setTimeout(() => {
        confirmProcessing.value = false;
        confirmOpen.value = false;
    }, 800);
};

/**
 * A pretend upload for the progress ring: the percentage climbs, the server
 * "reads" it for a moment, then it ends the way the button asked.
 */
const upload = ref({ progress: null, outcome: null, running: false });
let uploadTimer = null;

const simulateUpload = (outcome) => {
    clearInterval(uploadTimer);
    upload.value = { progress: { percentage: 0 }, outcome: null, running: true };

    uploadTimer = setInterval(() => {
        const percentage = Math.min(100, upload.value.progress.percentage + 4 + Math.random() * 8);
        upload.value.progress = { percentage };

        if (percentage >= 100) {
            clearInterval(uploadTimer);
            uploadTimer = setTimeout(() => {
                upload.value = { progress: null, outcome, running: false };
            }, 900);
        }
    }, 120);
};

onBeforeUnmount(() => {
    clearInterval(uploadTimer);
    clearTimeout(uploadTimer);
});

const demoTab = ref('one');
const demoTabs = [
    { key: 'one', label: 'Profile', icon: 'user' },
    { key: 'two', label: 'Activity', icon: 'clock', badge: 3 },
];

// A recent time, so the two-line cell shows a real "x ago".
const minutesAgo = (minutes) => new Date(Date.now() - minutes * 60000).toISOString();
const pickedPeople = ref([]);
const people = [
    { id: 1, name: 'Maria Santos', username: 'msantos', role: 'Administrator', active: true, at: minutesAgo(3) },
    { id: 2, name: 'Juan Dela Cruz', username: 'jdelacruz', role: 'HR Officer', active: false, at: minutesAgo(190) },
];
const personColumns = [
    { key: 'user', label: 'User', value: (row) => `${row.name} ${row.username}` },
    { key: 'role', label: 'Role' },
    { key: 'at', label: 'Last activity', value: (row) => row.at },
];

const demoRows = [
    { id: 1, name: 'Example record A', status: 'active' },
    { id: 2, name: 'Example record B', status: 'pending' },
];

// All four kinds at once, a moment apart, to compare them side by side.
const showAllToasts = () => {
    toast.success('Saved. This closes after 3 seconds.');
    window.setTimeout(() => toast.info('Here is something worth knowing. This closes after 4 seconds.'), 150);
    window.setTimeout(() => toast.warning('Double-check this before continuing. This closes after 6 seconds.'), 300);
    window.setTimeout(() => toast.error('Something went wrong. This stays until you close it.'), 450);
};
</script>

<template>
    <Head title="Design system" />

    <PageHeader
        title="Design system"
        description="Development reference only — not connected to real business data. Demonstrates every reusable component future modules should build with."
        :breadcrumbs="[{ label: 'Design system' }]"
    />

    <Alert tone="warning" title="Development reference" class="mb-6">
        This page exists to verify the component library, not as an application feature.
    </Alert>

    <div class="space-y-8">
        <Card title="Typography">
            <div class="space-y-2">
                <p class="text-xl font-semibold text-text">Page title — text-xl font-semibold</p>
                <p class="text-lg font-semibold text-text">Section heading — text-lg font-semibold</p>
                <p class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                    Subheading — text-sm font-semibold uppercase
                </p>
                <p class="text-sm text-text">Body text — text-sm text-text</p>
                <p class="text-sm text-text-muted">Supporting text — text-sm text-text-muted</p>
                <p class="text-xs text-text-muted">Helper/label text — text-xs text-text-muted</p>
                <p class="text-sm text-danger-fg">Error text — text-sm text-danger-fg</p>
            </div>
        </Card>

        <Card title="Colors">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <div class="h-12 rounded-md bg-primary"></div>
                    <p class="mt-1 text-xs text-text-muted">primary</p>
                </div>
                <div>
                    <div class="h-12 rounded-md bg-accent"></div>
                    <p class="mt-1 text-xs text-text-muted">accent</p>
                </div>
                <div>
                    <div class="h-12 rounded-md bg-success"></div>
                    <p class="mt-1 text-xs text-text-muted">success</p>
                </div>
                <div>
                    <div class="h-12 rounded-md bg-warning"></div>
                    <p class="mt-1 text-xs text-text-muted">warning</p>
                </div>
                <div>
                    <div class="h-12 rounded-md bg-danger"></div>
                    <p class="mt-1 text-xs text-text-muted">danger</p>
                </div>
                <div>
                    <div class="h-12 rounded-md bg-info"></div>
                    <p class="mt-1 text-xs text-text-muted">info</p>
                </div>
            </div>
        </Card>

        <Card title="Buttons">
            <div class="flex flex-wrap items-center gap-3">
                <Button variant="primary">Primary</Button>
                <Button variant="secondary">Secondary</Button>
                <Button variant="danger">Danger</Button>
                <Button variant="ghost">Ghost</Button>
                <Button variant="link">Link</Button>
                <Button disabled>Disabled</Button>
                <Button icon="check" :loading="buttonLoading" loading-text="Saving…" :success="buttonSaved" success-text="Saved" @click="toggleButtonLoading">
                    Save changes
                </Button>
                <Button variant="secondary" icon-right="chevronDown" :expanded="buttonOpen" @click="buttonOpen = !buttonOpen">
                    {{ buttonOpen ? 'Hide' : 'Show' }} details
                </Button>
                <Button variant="secondary" size="sm" :icon="buttonOpen ? 'close' : 'funnel'" @click="buttonOpen = !buttonOpen">
                    {{ buttonOpen ? 'Show everyone' : 'Filter' }}
                </Button>
                <Button variant="ghost" icon-only aria-label="Notifications">
                    <Icon name="info" />
                </Button>
            </div>
        </Card>

        <Card title="Form controls">
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="demo-text" v-model="demoText" label="Text input" />
                <PasswordInput id="demo-password" v-model="demoPassword" label="Password input" />

                <FormGroup id="demo-select" label="Select">
                    <Select
                        id="demo-select"
                        v-model="demoSelect"
                        placeholder="Choose one"
                        :options="[
                            { value: 'one', label: 'Option one' },
                            { value: 'two', label: 'Option two' },
                        ]"
                    />
                </FormGroup>

                <div class="space-y-2">
                    <Checkbox id="demo-checkbox" v-model="demoChecked" label="Checkbox" />
                    <Radio id="demo-radio-a" v-model="demoRadio" name="demo-radio" value="a" label="Radio A" />
                    <Radio id="demo-radio-b" v-model="demoRadio" name="demo-radio" value="b" label="Radio B" />
                </div>

                <FormGroup id="demo-file" label="File input">
                    <FileInput id="demo-file" accept=".pdf" :max-size-mb="5" @update:model-value="(file) => (demoFile = file)" />
                </FormGroup>
            </div>
        </Card>

        <Card title="Field states" description="TextInput and PasswordInput take error and helperText themselves; Select and Textarea sit in a FormGroup.">
            <div class="grid gap-4 md:grid-cols-2">
                <TextInput id="state-default" v-model="demoText" label="Default" helper-text="Helper text appears under the field." />
                <TextInput id="state-error" v-model="demoText" label="With error" error="This field is required." />
                <TextInput id="state-disabled" v-model="demoText" label="Disabled" disabled />
                <PasswordInput id="state-password" v-model="demoText" label="Password with error" error="Use at least 12 characters." />
            </div>
        </Card>

        <Card title="Usage" description="The shapes to copy.">
            <pre v-pre class="overflow-x-auto rounded-md bg-surface-muted p-4 text-xs leading-relaxed text-text"><code>&lt;Alert tone="warning" title="Heads up"&gt;Message&lt;/Alert&gt;

&lt;TextInput id="name" v-model="form.name" label="Name" :error="form.errors.name" helper-text="As on your ID" /&gt;

&lt;Table density="compact" sticky :loading="busy" :empty="!rows.length"&gt;
    &lt;thead&gt;&lt;tr&gt;&lt;th&gt;Name&lt;/th&gt;&lt;/tr&gt;&lt;/thead&gt;
    &lt;tbody&gt;&lt;tr v-for="row in rows" :key="row.id"&gt;&lt;td&gt;{{ row.name }}&lt;/td&gt;&lt;/tr&gt;&lt;/tbody&gt;
&lt;/Table&gt;

&lt;DataTable v-model:selected="picked" selectable :columns="columns" :rows="rows" caption="People"&gt;
    &lt;template #bulk="{ selected, clear }"&gt;…&lt;/template&gt;
&lt;/DataTable&gt;

&lt;StatusBadge status="active" /&gt;   &lt;Badge tone="info" pill dot&gt;New&lt;/Badge&gt;
&lt;Button icon-only aria-label="Edit"&gt;&lt;Icon name="pencil" /&gt;&lt;/Button&gt;</code></pre>
        </Card>

        <Card title="Shape &amp; elevation" description="Radius and shadow come from tokens. Cards are flat and bordered; only floating layers are elevated.">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div v-for="r in ['sm', 'md', 'lg', 'xl']" :key="r" class="border border-border-strong bg-surface-muted p-4 text-center text-xs text-text-muted" :class="`rounded-${r}`">rounded-{{ r }}</div>
            </div>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-lg border border-border bg-surface p-4 text-xs text-text-muted">Card: border only</div>
                <div class="rounded-lg border border-border bg-surface p-4 text-xs text-text-muted shadow-menu">Menu: shadow-menu</div>
                <div class="rounded-lg border border-border bg-surface p-4 text-xs text-text-muted shadow-modal">Dialog: shadow-modal</div>
            </div>
        </Card>

        <Card title="Type scale" description="Use these instead of arbitrary text-[…] values.">
            <p class="text-stat font-bold text-text">text-stat · big figures</p>
            <p class="text-base text-text">text-base · body in forms and modals</p>
            <p class="text-sm text-text">text-sm · default body</p>
            <p class="text-compact text-text">text-compact · dense tables and menus</p>
            <p class="text-xs text-text-muted">text-xs · captions and helper text</p>
            <p class="text-2xs text-text-muted">text-2xs · smallest labels and badges</p>
        </Card>

        <Card title="Menus, tooltips &amp; toggles">
            <div class="flex flex-wrap items-start gap-6">
                <Dropdown align="left" panel-class="w-56 py-1">
                    <template #trigger="{ open, toggle, setTrigger, panelId }">
                        <Button :ref="(c) => setTrigger(c?.$el ?? null)" variant="secondary" :aria-expanded="open" :aria-controls="panelId" @click="toggle">
                            Dropdown
                            <Icon name="chevronDown" size="sm" />
                        </Button>
                    </template>
                    <template #default="{ close }">
                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-compact text-text hover:bg-surface-muted" @click="close">First action</button>
                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-compact text-text hover:bg-surface-muted" @click="close">Second action</button>
                    </template>
                </Dropdown>

                <Tooltip label="Hover or focus me">
                    <Button variant="outline" size="sm">Tooltip</Button>
                </Tooltip>

                <div class="flex gap-2">
                    <ActionButton icon="pencil" label="Edit example" />
                    <ActionButton icon="trash" label="Delete example" tone="danger" />
                </div>

                <Switch id="demo-switch" v-model="demoSwitch" label="Email me about approvals" description="Takes effect immediately." />
            </div>
        </Card>

        <Card title="Stat tiles">
            <div class="grid gap-3 sm:grid-cols-3">
                <StatTile label="Employees" :value="412" icon="users" :progress="82">of 500 plantilla items</StatTile>
                <StatTile label="Vacancies" :value="18" icon="clipboard" tone="warning" />
                <StatTile label="On leave today" :value="9" icon="calendar" tone="success" />
            </div>
        </Card>

        <Card title="Alerts">
            <div class="space-y-3">
                <Alert tone="success" title="Success">Action completed successfully.</Alert>
                <Alert tone="info" title="Information">Here's something worth knowing.</Alert>
                <Alert tone="warning" title="Warning">Double-check this before continuing.</Alert>
                <Alert tone="danger" title="Error" dismissible>Something went wrong.</Alert>
            </div>
        </Card>

        <Card title="Toasts" description="Short notices at the top right. Done closes after 3 s, Notice after 4 s, Heads up after 6 s; the bar along the bottom shows the time left and pauses while you point at one. Errors stay until closed. A flash message from the server shows the same way.">
            <div class="flex flex-wrap gap-2">
                <Button variant="success" icon="checkCircle" @click="toast.success('Saved. This closes after 3 seconds.')">Done</Button>
                <Button variant="secondary" icon="info" @click="toast.info('Here is something worth knowing. This closes after 4 seconds.')">Notice</Button>
                <Button variant="secondary" icon="exclamation" @click="toast.warning('Double-check this before continuing. This closes after 6 seconds.')">Heads up</Button>
                <Button variant="danger" icon="xCircle" @click="toast.error('Something went wrong. This stays until you close it.')">Error</Button>
                <Button variant="ghost" @click="showAllToasts">All four</Button>
            </div>
            <pre v-pre class="mt-4 overflow-x-auto rounded-md bg-surface-muted p-4 text-xs leading-relaxed text-text"><code>import { toast } from '@cscro8/ui/Composables/useDialog.js';
toast.success('Saved.');   // also .info, .warning, .error</code></pre>
        </Card>

        <Card title="Badges">
            <div class="flex flex-wrap gap-2">
                <Badge tone="success">Active</Badge>
                <Badge tone="neutral">Inactive</Badge>
                <Badge tone="warning">Pending</Badge>
                <Badge tone="success">Approved</Badge>
                <Badge tone="danger">Rejected</Badge>
                <Badge tone="neutral">Draft</Badge>
            </div>
        </Card>

        <Card title="Table" description="One look for every list. Table wraps hand-written rows; density is compact, default or comfortable; sticky pins the header; loading and empty have their own states.">
            <div class="space-y-6">
                <div v-for="density in ['compact', 'default', 'comfortable']" :key="density">
                    <p class="mb-2 text-xs font-semibold tracking-wide text-text-muted uppercase">{{ density }}</p>
                    <Table :density="density">
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in demoRows" :key="row.id">
                                <td>{{ row.name }}</td>
                                <td><Badge :tone="row.status === 'active' ? 'success' : 'warning'">{{ row.status }}</Badge></td>
                            </tr>
                        </tbody>
                    </Table>
                </div>
            </div>
        </Card>

        <Card title="People &amp; status" description="Avatars fall back to initials and show a spinner while a photo loads.">
            <div class="flex flex-wrap items-center gap-4">
                <UserAvatar name="Maria Santos" size="sm" />
                <UserAvatar name="Maria Santos" size="md" />
                <UserAvatar name="Maria Santos" size="lg" />
                <UserAvatar name="Maria Santos" size="xl" />
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <StatusBadge status="active" />
                <StatusBadge status="expired" />
                <StatusBadge status="inactive" label="Ended by Admin" />
                <StatusBadge status="draft" />
                <span class="rounded-full bg-success-bg px-2 py-0.5 text-xs font-medium text-success-fg">Active</span>
                <span class="rounded-full bg-surface-muted px-2 py-0.5 text-xs font-medium text-text-muted">Idle</span>
                <span class="rounded-full bg-info-bg px-2 py-0.5 text-xs font-medium text-link">New</span>
            </div>
        </Card>

        <Card title="Data table" description="Search, sort, export and paging; tick rows for bulk actions. On a phone the rows stack as labelled cards.">
            <DataTable v-model:selected="pickedPeople" selectable :columns="personColumns" :rows="people" row-key="id" caption="Example people" export-name="design-system-example">
                <template #bulk="{ selected }">
                    <Button size="sm" variant="primary">Email {{ selected.length }}</Button>
                </template>
                <template #cell-user="{ row }">
                    <div class="flex items-center gap-3">
                        <UserAvatar :name="row.name" size="sm" />
                        <div class="min-w-0">
                            <div class="truncate font-medium text-text">{{ row.name }}</div>
                            <div class="truncate text-xs text-text-muted">@{{ row.username }}</div>
                        </div>
                    </div>
                </template>
                <template #cell-at="{ row }">
                    <div>{{ timeAgo(row.at) }}</div>
                    <span
                        class="mt-1 inline-block rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="row.active ? 'bg-success-bg text-success-fg' : 'bg-surface-muted text-text-muted'"
                    >{{ row.active ? 'Active' : 'Idle' }}</span>
                </template>
            </DataTable>
        </Card>

        <Card title="Tabs">
            <Tabs v-model="demoTab" :tabs="demoTabs">
                <template #one><p class="text-sm text-text-muted">Arrow keys, Home and End move between tabs.</p></template>
                <template #two><p class="text-sm text-text-muted">A tab can carry a count badge.</p></template>
            </Tabs>
        </Card>

        <Card title="Loading placeholders">
            <div class="flex items-center gap-4">
                <Spinner size="sm" />
                <Spinner size="md" />
                <Spinner size="lg" />
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <ProgressBar :value="64" label="Determinate" show-value />
                <ProgressBar label="Indeterminate (length unknown)" />
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-5">
                <ProgressRing :value="64" size="lg" show-value label="Progress ring" />
                <ProgressRing :value="30" show-value tone="success" label="Progress ring, medium" />
                <ProgressRing :value="80" size="sm" label="Progress ring, small" />
                <ProgressRing size="md" label="Indeterminate ring" />
                <ProgressRing :value="100" size="md" status="success" label="Finished" />
                <ProgressRing :value="100" size="md" status="error" label="Failed" />
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3 rounded-md border border-border bg-surface-muted p-4">
                <ProgressRing
                    size="lg"
                    show-value
                    :value="upload.progress && upload.progress.percentage < 100 ? upload.progress.percentage : upload.progress ? null : upload.outcome ? 100 : 0"
                    :status="upload.progress ? null : upload.outcome"
                    label="Sample upload"
                />
                <UploadProgress :progress="upload.progress" :outcome="upload.outcome" processing-label="Checking the file…" />
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button size="sm" variant="success" icon="checkCircle" :disabled="upload.running" @click="simulateUpload('success')">Simulate success</Button>
                    <Button size="sm" variant="danger" icon="close" :disabled="upload.running" @click="simulateUpload('error')">Simulate error</Button>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <Button icon="download">With a leading icon</Button>
                <Button variant="secondary" icon-right="chevronDown">With a trailing icon</Button>
                <Badge tone="success" dot pulse>Live</Badge>
            </div>
            <LoadingState class="mt-2" compact label="Loading the latest figures…" />
            <div class="mt-4 space-y-2" role="status" aria-label="Loading example">
                <Skeleton class="h-4 w-48" />
                <Skeleton class="h-4 w-72" />
                <Skeleton class="h-4 w-40" />
            </div>
        </Card>

        <Card title="Sidebar palette" description="Navigation sits on the CSC blue; the same tokens apply in every area.">
            <div class="w-60 space-y-1 rounded-lg bg-csc-blue p-3 text-sm text-white">
                <div class="rounded-md bg-white/15 px-3 py-2 font-medium">Active page</div>
                <div class="rounded-md px-3 py-2 text-white/80">Other page</div>
                <div class="flex items-center justify-between rounded-md px-3 py-2 text-white/80">
                    Page with a count
                    <span class="rounded-full bg-danger px-1.5 text-xs font-semibold text-white ring-2 ring-white/40">4</span>
                </div>
            </div>
        </Card>

        <Card title="Empty state" description="A blank record card with the icon at its corner. Use compact in tight spots (menus, side panels, small cards, charts) and inline for a one-line note in a section.">
            <div class="grid gap-6 lg:grid-cols-2">
                <EmptyState title="No records found" description="This is what an empty list looks like." icon="documentText" />
                <div>
                    <EmptyState compact title="Nothing waiting" description="The compact form, for small spaces." icon="check" />
                    <EmptyState inline title="No replies yet" icon="chat" />
                </div>
            </div>
        </Card>

        <Card title="Loading &amp; empty tables" description="Placeholder rows while data loads; an empty state with an optional action when there is none.">
            <div class="grid gap-6 lg:grid-cols-2">
                <Table loading />
                <Table empty>
                    <template #empty>
                        <EmptyState title="No payslips yet" description="Released payslips will appear here." icon="info" />
                    </template>
                </Table>
            </div>
        </Card>

        <Card title="Modal & confirmation">
            <div class="flex flex-wrap gap-3">
                <Button @click="modalOpen = true">Open modal</Button>
                <Button variant="danger" @click="confirmOpen = true">Open confirmation</Button>
            </div>

            <Modal :open="modalOpen" title="Example modal" @close="modalOpen = false">
                <p class="text-sm text-text-muted">
                    This is a demo modal — informational content, or any form, can go here.
                </p>
                <template #footer>
                    <Button variant="secondary" @click="modalOpen = false">Close</Button>
                </template>
            </Modal>

            <ConfirmDialog
                :open="confirmOpen"
                title="Delete example record?"
                confirm-label="Delete"
                :processing="confirmProcessing"
                @confirm="runConfirm"
                @cancel="confirmOpen = false"
            >
                This is a demonstration only — nothing is actually deleted.
            </ConfirmDialog>
        </Card>
    </div>
</template>
