<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatDateTime } from '../../../Utils/datetime';

defineOptions({ layout: AdminLayout });

/**
 * Hub Links Sync: each connected system keeps its own copy of a person,
 * linked to IMIS by id. This page checks those links against IMIS (by
 * username, email, then name) and fixes them, and sets each person's role in
 * the system to their IMIS System Access role. A check changes nothing; a
 * sync runs a fresh check, writes it, and keeps the old values.
 */
const props = defineProps({
    systems: { type: Array, required: true },
    overrides: { type: Array, required: true },
});

const columns = [
    { key: 'name', label: 'System' },
    { key: 'database_name', label: 'Database' },
    { key: 'status', label: 'Status' },
    { key: 'last_run', label: 'Last sync', sortable: false },
    { key: 'actions', label: '', sortable: false, export: false, align: 'right', width: '13rem' },
];

const statusBadge = {
    unchecked: { tone: 'neutral', text: 'Not checked' },
    up_to_date: { tone: 'success', text: 'Up to date' },
    to_change: { tone: 'warning', text: null },
    unavailable: { tone: 'danger', text: "Can't connect" },
};

const busy = ref(null);
const post = (url, key) => {
    busy.value = key;
    router.post(url, {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
};

const checkAll = () => post('/admin/hub-links/check', 'all');
const check = (system) => post(`/admin/hub-links/${system.id}/check`, `check-${system.id}`);

const sync = async (system) => {
    const cleared = system.report.columns
        .filter((column) => !column.blocked)
        .reduce((sum, column) => sum + column.unmatched.filter((row) => row.action === 'cleared').length, 0);
    const roles = system.report.roles?.changes.length ?? 0;
    const links = system.to_change - cleared - roles;
    const parts = [
        links && `${links} link(s) will point to the right IMIS account`,
        cleared && `${cleared} that match nobody will be cleared`,
        roles && `${roles} role(s) will be set to the person's role in IMIS`,
    ].filter(Boolean);
    const confirmed = await confirm({
        title: `Fix ${system.name}'s links?`,
        text: `${parts.join('; ')}. IMIS checks again first and keeps the old values, which you can download afterwards.`,
        confirmText: 'Sync',
    });
    if (confirmed) post(`/admin/hub-links/${system.id}/sync`, `sync-${system.id}`);
};

const openId = ref(null);
const opened = () => props.systems.find((system) => system.id === openId.value) ?? null;

// Where a system keeps its data. The saved password never comes back; only whether one is set.
const databaseSystem = ref(null);
const databaseForm = useForm({ database_name: '', database_username: '', database_password: '', database_password_clear: false });
const editDatabase = (system) => {
    databaseSystem.value = system;
    databaseForm.defaults({ database_name: system.database_name ?? '', database_username: system.database_username ?? '', database_password: '', database_password_clear: false });
    databaseForm.reset();
    databaseForm.clearErrors();
};
const saveDatabase = () =>
    databaseForm.put(`/admin/hub-links/${databaseSystem.value.id}/database`, { preserveScroll: true, onSuccess: () => (databaseSystem.value = null) });

const overrideForm = useForm({ name: '', username: '' });
const addOverride = () => overrideForm.post('/admin/hub-links/overrides', { preserveScroll: true, onSuccess: () => overrideForm.reset() });
const removeOverride = async (override) => {
    const confirmed = await confirm({ title: `Remove the override for ${override.name}?`, tone: 'danger', confirmText: 'Remove' });
    if (confirmed) router.delete(`/admin/hub-links/overrides/${override.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Hub Links Sync" />

    <PageHeader
        title="Hub Links Sync"
        description="Keeps each connected system's links to IMIS accounts in step, for example after accounts are renumbered or a database is imported."
        :breadcrumbs="[{ label: 'Home', href: '/admin' }, { label: 'Hub Links Sync' }]"
    >
        <template #actions>
            <Button variant="primary" icon="refresh" :loading="busy === 'all'" loading-text="Checking…" @click="checkAll">Check all</Button>
        </template>
    </PageHeader>

    <div class="space-y-3">
        <Card title="Systems" icon="database">
            <DataTable :columns="columns" :rows="systems" caption="Connected systems and their links to IMIS" :exportable="false" :numbered="false">
                <template #cell-name="{ row }">
                    <span class="font-medium" :class="row.database_name ? 'text-text' : 'text-text-muted'">{{ row.name }}</span>
                </template>
                <template #cell-database_name="{ row }">
                    <button v-if="row.database_name" type="button" class="font-mono text-xs text-link hover:underline" title="Edit the database" @click="editDatabase(row)">
                        {{ row.database_name }}
                    </button>
                    <button v-else type="button" class="text-sm text-link hover:underline" @click="editDatabase(row)">Set a database</button>
                </template>
                <template #cell-status="{ row }">
                    <template v-if="row.status">
                        <Badge :tone="statusBadge[row.status].tone">{{ statusBadge[row.status].text ?? `${row.to_change} to fix` }}</Badge>
                        <p v-if="row.error" class="mt-1 max-w-xs text-xs text-danger-fg">{{ row.error }}</p>
                        <p v-else-if="row.report?.columns.some((column) => column.blocked)" class="mt-1 text-xs text-warning-fg">Some columns need attention</p>
                    </template>
                    <span v-else class="text-text-muted">—</span>
                </template>
                <template #cell-last_run="{ row }">
                    <template v-if="row.last_run">
                        <a :href="`/admin/hub-links/runs/${row.last_run.id}`" class="text-sm text-link hover:underline" title="Download the old and new values">
                            {{ formatDateTime(row.last_run.at) }}
                        </a>
                        <p class="text-xs text-text-muted">{{ row.last_run.by }} · {{ row.last_run.changed }} changed, {{ row.last_run.cleared }} cleared, {{ row.last_run.roles_changed }} roles</p>
                    </template>
                    <span v-else class="text-text-muted">—</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex items-center justify-end gap-1.5">
                        <ActionButton icon="database" :label="row.database_name ? 'Edit database' : 'Set a database'" @click="editDatabase(row)" />
                        <ActionButton v-if="row.report" icon="eye" label="Details" @click="openId = row.id" />
                        <ActionButton v-if="row.database_name" icon="refresh" label="Check" :disabled="busy !== null" @click="check(row)" />
                        <Button v-if="row.status === 'to_change'" variant="primary" class="!px-3 !py-1 text-xs" :loading="busy === `sync-${row.id}`" loading-text="Syncing…" @click="sync(row)">
                            Sync
                        </Button>
                    </div>
                </template>
            </DataTable>
        </Card>

        <Card title="Name overrides" icon="users" description="For people whose name in a system differs from IMIS (a married name, another spelling). The name as the system has it links to this IMIS username.">
            <DataTable
                :columns="[
                    { key: 'name', label: 'Name in the system' },
                    { key: 'username', label: 'IMIS username' },
                    { key: 'actions', label: '', sortable: false, export: false, align: 'right' },
                ]"
                :rows="overrides"
                caption="Name overrides"
                :exportable="false"
                :numbered="false"
                empty-text="No overrides."
            >
                <template #cell-username="{ row }"><span class="font-mono text-xs">{{ row.username }}</span></template>
                <template #cell-actions="{ row }">
                    <ActionButton icon="trash" label="Remove" tone="danger" @click="removeOverride(row)" />
                </template>
            </DataTable>
            <form class="mt-4 grid gap-3 border-t border-border pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" @submit.prevent="addOverride">
                <TextInput id="override-name" v-model="overrideForm.name" label="Name in the system" required :error="overrideForm.errors.name" />
                <TextInput id="override-username" v-model="overrideForm.username" label="IMIS username" required :error="overrideForm.errors.username" />
                <Button type="submit" variant="success" :loading="overrideForm.processing">Add override</Button>
            </form>
        </Card>
    </div>

    <Modal :open="openId !== null" :title="opened() ? `${opened().name}: links to IMIS` : ''" size="xl" @close="openId = null">
        <div v-if="opened()?.report" class="space-y-4">
            <p v-if="!opened().report.columns.length" class="text-sm text-text-muted">This database has no links to IMIS.</p>
            <section v-for="column in opened().report.columns" :key="`${column.table}.${column.column}`" class="space-y-2">
                <h3 class="font-mono text-sm font-semibold text-text">{{ column.table }}.{{ column.column }}</h3>
                <p class="text-sm text-text-muted">
                    {{ column.linked }} linked · {{ column.changes.length }} to change · {{ column.unmatched.length }} unmatched<template v-if="column.unnamed"> · {{ column.unnamed }} without a name (left as is)</template>
                </p>
                <Alert v-if="column.blocked" tone="warning" title="Left as it is">{{ column.blocked }}</Alert>
                <ul v-if="column.changes.length || column.unmatched.length" class="max-h-64 overflow-auto rounded-md border border-border font-mono text-xs">
                    <li v-for="change in column.changes" :key="`c${change.row_id}`" class="border-b border-border px-3 py-1.5 last:border-b-0">
                        #{{ change.row_id }} {{ change.label }}: {{ change.old }} → {{ change.new }} <span class="text-text-muted">(by {{ change.how }})</span>
                    </li>
                    <li v-for="row in column.unmatched" :key="`u${row.row_id}`" class="border-b border-border px-3 py-1.5 text-warning-fg last:border-b-0">
                        #{{ row.row_id }} {{ row.label }}: {{ row.old }} → {{ row.action === 'cleared' ? 'cleared' : 'left as is' }} ({{ row.why }})
                    </li>
                </ul>
            </section>
            <section v-if="opened().report.roles?.changes.length" class="space-y-2">
                <h3 class="font-mono text-sm font-semibold text-text">users.role</h3>
                <p class="text-sm text-text-muted">
                    Each person's role in the system is set to their role in IMIS System Access, as it would be at their next sign-in.
                    {{ opened().report.roles.changes.length }} to change<template v-if="opened().report.roles.ungranted"> · {{ opened().report.roles.ungranted }} with no role in IMIS (left as is)</template>
                </p>
                <ul class="max-h-64 overflow-auto rounded-md border border-border font-mono text-xs">
                    <li v-for="change in opened().report.roles.changes" :key="`r${change.row_id}`" class="border-b border-border px-3 py-1.5 last:border-b-0">
                        #{{ change.row_id }} {{ change.label }}: {{ change.old }} → {{ change.new }}
                    </li>
                </ul>
            </section>
        </div>
    </Modal>

    <Modal :open="databaseSystem !== null" :title="databaseSystem ? `${databaseSystem.name}: database` : ''" icon="database" @close="databaseSystem = null">
        <form id="hub-database-form" class="space-y-4" @submit.prevent="saveDatabase">
            <p class="text-sm text-text-muted">
                The system's database on this server. Add a username and password only if that database has its own login; copy them from the system's .env.
                Leave the name blank to stop syncing this system.
            </p>
            <TextInput id="hub-database-name" v-model="databaseForm.database_name" label="Database name" autocomplete="off" autofocus :error="databaseForm.errors.database_name" />
            <TextInput id="hub-database-user" v-model="databaseForm.database_username" label="Username" helper-text="Blank: IMIS's own login" autocomplete="off" :error="databaseForm.errors.database_username" />
            <TextInput
                id="hub-database-password"
                v-model="databaseForm.database_password"
                type="password"
                label="Password"
                autocomplete="new-password"
                :helper-text="databaseSystem?.has_database_password ? 'Set. Leave blank to keep it.' : 'Not set.'"
                :disabled="databaseForm.database_password_clear"
                :error="databaseForm.errors.database_password"
            />
            <Checkbox v-if="databaseSystem?.has_database_password" id="hub-database-password-clear" v-model="databaseForm.database_password_clear" label="Remove the saved password" />
        </form>
        <template #footer>
            <Button variant="secondary" @click="databaseSystem = null">Cancel</Button>
            <Button type="submit" form="hub-database-form" variant="primary" :loading="databaseForm.processing" loading-text="Saving…">Save</Button>
        </template>
    </Modal>
</template>
