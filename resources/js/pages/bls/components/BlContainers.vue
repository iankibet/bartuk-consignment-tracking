<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialog, ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { LoaderCircle, Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import RowActions from '@/components/RowActions.vue';

// Containers of one BL: list, bulk add (paste), bulk/single status change,
// edit (incl. correcting dates) and per-container history.
const props = defineProps({
    bl: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

const options = ref({ statuses: [], all_statuses: [], sizes: [] });
onMounted(async () => {
    const { data } = await shApis.doPost('ops/containers:options', { params: [props.bl.id] });
    options.value = data;
});
const statusLabel = (value) => options.value.all_statuses.find((s) => s.value === value)?.label ?? value;

const table = ref(null);
const reload = () => table.value?.reload();
const changed = () => { reload(); emit('changed'); };
const params = computed(() => ({ bl_id: props.bl.id }));

const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : '—');
const fmtDateTime = (d) => (d ? new Date(d).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
const arrivalLabel = computed(() => (props.bl.clearance_route === 'cfs' ? 'At CFS' : 'At ICD'));

const columns = computed(() => [
    { name: 'container_number', label: 'Container' },
    { name: 'size_type', label: 'Size' },
    { name: 'status', label: 'Status' },
    { name: 'location', label: 'Location', sortable: false },
    { name: 'charges', label: 'Charges from', sortable: false },
    { name: 'discharged_at', label: 'Discharged' },
    ...(props.bl.clearance_route === 'direct' ? [] : [{ name: 'arrived_icd_at', label: arrivalLabel.value }]),
    { name: 'ready_for_loading_at', label: 'Ready' },
    { name: 'delivered_at', label: 'Delivered' },
]);

// remarshalling / storage start, coloured by how it stands today
const CHARGE_TONES = {
    free: 'text-fg-muted',
    due_soon: 'font-semibold text-amber-700 dark:text-amber-300',
    running: 'font-semibold text-red-700 dark:text-red-300',
    none: 'text-fg-subtle',
};
const CHARGE_HINTS = { due_soon: 'starts soon', running: 'running' };

const tone = (status) => {
    if (['delivered', 'empty_returned', 'closed'].includes(status)) return 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    if (['ready_to_load', 'loaded'].includes(status)) return 'bg-sky-500/10 text-sky-700 dark:text-sky-300';
    if (['discharged', 'railed_to_icd', 'at_icd', 'at_cfs'].includes(status)) return 'bg-amber-500/10 text-amber-700 dark:text-amber-300';
    return 'bg-primary-soft text-primary-strong';
};

// ── add (paste) ─────────────────────────────────────────────
const addFields = computed(() => [
    {
        name: 'containers',
        type: 'textarea',
        rows: 7,
        label: 'Container numbers',
        required: true,
        placeholder: 'CSQU3054383\nMSKU9070323 20GP SEAL778',
        helper: 'Enter one container number per line. Use four letters (ending in U, J or Z) followed by seven digits. You can add the size and seal after the number.',
    },
    { name: 'size_type', type: 'select', label: 'Size (when not on the line)', placeholder: 'Select size', options: options.value.sizes },
]);

// ── status change (one or many) ─────────────────────────────
const statusTargets = ref([]);
const statusOpen = computed({ get: () => statusTargets.value.length > 0, set: (open) => { if (!open) statusTargets.value = []; } });
const statusFields = computed(() => [
    { name: 'status', type: 'select', label: 'New status', required: true, options: options.value.statuses },
    { name: 'occurred_at', type: 'date', withTime: true, label: 'When did it happen?', helper: 'Also sets the matching date (e.g. discharged on). Leave blank for now.' },
    { name: 'remarks', type: 'textarea', rows: 2, label: 'Remarks', placeholder: 'Optional. Shown in the history.' },
]);
const statusTitle = computed(() => (statusTargets.value.length === 1
    ? `Update ${statusTargets.value[0].container_number}`
    : `Update ${statusTargets.value.length} containers`));

// ── edit ────────────────────────────────────────────────────
const editing = ref(null);
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const editFields = computed(() => [
    { name: 'container_number', label: 'Container number', required: true },
    { name: 'size_type', type: 'select', label: 'Size', placeholder: 'Select size', options: options.value.sizes },
    { name: 'seal_number', label: 'Seal number' },
    { name: 'gross_weight_kg', type: 'number', min: 0, label: 'Gross weight (kg)' },
    { name: 'discharged_at', type: 'date', label: 'Discharged at Mombasa' },
    ...(props.bl.clearance_route === 'icd' ? [{ name: 'railed_at', type: 'date', label: 'Railed (SGR)' }] : []),
    ...(props.bl.clearance_route === 'direct' ? [] : [{ name: 'arrived_icd_at', type: 'date', label: `Arrived ${props.bl.clearance_route === 'cfs' ? 'CFS' : 'ICD'}` }]),
    { name: 'ready_for_loading_at', type: 'date', label: 'Ready for loading' },
    { name: 'loaded_at', type: 'date', label: 'Loaded' },
    { name: 'delivered_at', type: 'date', label: 'Delivered to factory' },
    { name: 'empty_returned_at', type: 'date', label: 'Empty returned' },
    { name: 'remarshalling_free_days', type: 'number', min: 0, label: 'Remarshalling free days', helper: `Blank: the BL's (${props.bl.remarshalling_free_days ?? 'not set'}).` },
    { name: 'storage_free_days', type: 'number', min: 0, label: 'Storage free days', helper: `Blank: the BL's (${props.bl.storage_free_days ?? 'not set'}).` },
    { name: 'notes', type: 'textarea', rows: 2, label: 'Notes' },
]);

// ── history ─────────────────────────────────────────────────
const history = ref(null);
const historyOpen = computed({ get: () => history.value !== null, set: (open) => { if (!open) history.value = null; } });
const openHistory = async (row) => {
    history.value = { container_number: row.container_number, events: null };
    const { data } = await shApis.doPost('ops/containers:get', { params: [row.id] });
    history.value = { container_number: row.container_number, events: data.container.status_events };
};
const DATE_LABELS = {
    discharged_at: 'Discharge date', railed_at: 'Railed date', arrived_icd_at: 'Arrival date', ready_for_loading_at: 'Ready date',
    loaded_at: 'Loaded date', delivered_at: 'Delivery date', empty_returned_at: 'Empty return date',
};
const describe = (event) => (event.field === 'status'
    ? statusLabel(event.to_value)
    : `${DATE_LABELS[event.field] ?? event.field} changed: ${fmt(event.from_value)} → ${fmt(event.to_value)}`);

const actions = [
    { label: 'Update status', kind: 'status', handler: (row) => { statusTargets.value = [row]; }, permission: 'containers.change_status' },
    { label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'containers.update' },
    { label: 'History', kind: 'history', handler: openHistory },
    {
        label: 'Remove',
        kind: 'delete',
        url: 'ops/containers:destroy',
        confirm: 'Remove this container and its history from the BL?',
        permission: 'containers.delete',
    },
];
const multiActions = [
    { label: 'Update status', kind: 'status', handler: (rows) => { statusTargets.value = rows; }, permission: 'containers.change_status' },
];
</script>

<template>
    <div class="rounded-[1.5rem] border border-line bg-surface p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-semibold text-fg">Containers</h2>
                <p v-if="can('containers.change_status')" class="mt-0.5 text-sm text-fg-muted">Tick several to update them together.</p>
            </div>
            <ShDialogForm
                v-if="can('containers.create')"
                title="Add containers"
                action="ops/containers:bulkAdd"
                :fields="addFields"
                :pre-submit="(data) => ({ ...data, bl_id: bl.id })"
                submit-label="Add containers"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="changed"
            >
                <template #trigger><Plus :size="17" /> Add containers</template>
            </ShDialogForm>
        </div>

        <div class="mt-4">
            <ShTable
                ref="table"
                endpoint="ops/containers:list"
                :params="params"
                :columns="columns"
               
                :multi-actions="multiActions"
                :searchable="true"
                search-placeholder="Search container or seal number"
                sort-by="containers.container_number"
                sort-method="asc"
                empty-message="No containers on this BL yet."
                :cache="false"
            >
                <template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="changed" /></template>
                <template #cell-container_number="{ row }"><span class="font-mono font-semibold text-fg">{{ row.container_number }}</span></template>
                <template #cell-status="{ row }">
                    <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold" :class="tone(row.status)">{{ row.status_label }}</span>
                </template>
                <template #cell-discharged_at="{ row }">{{ fmt(row.discharged_at) }}</template>
                <template #cell-arrived_icd_at="{ row }">{{ fmt(row.arrived_icd_at) }}</template>
                <template #cell-ready_for_loading_at="{ row }">{{ fmt(row.ready_for_loading_at) }}</template>
                <template #cell-delivered_at="{ row }">{{ fmt(row.delivered_at) }}</template>
                <template #cell-charges="{ row }">
                    <div v-if="row.charges?.remarshalling.starts_on || row.charges?.storage.starts_on" class="space-y-0.5 whitespace-nowrap text-xs">
                        <p v-for="(charge, type) in row.charges" :key="type" :class="CHARGE_TONES[charge.state]" :title="CHARGE_HINTS[charge.state]">
                            {{ type === 'remarshalling' ? 'Remarsh.' : 'Storage' }} {{ fmt(charge.starts_on) }}<span v-if="CHARGE_HINTS[charge.state]"> · {{ CHARGE_HINTS[charge.state] }}</span>
                        </p>
                    </div>
                    <span v-else class="text-fg-subtle" title="Needs an arrival date and free days">—</span>
                </template>
            </ShTable>
        </div>

        <ShDialogForm
            v-model:open="statusOpen"
            :title="statusTitle"
            action="ops/containers:changeStatus"
            :fields="statusFields"
            :pre-submit="(data) => ({ ...data, ids: statusTargets.map((r) => r.id) })"
            submit-label="Update status"
            @success="reload"
        />

        <ShDialogForm
            v-model:open="editOpen"
            :title="`Edit ${editing?.container_number ?? ''}`"
            action="ops/containers:update"
            :fields="editFields"
            :current-data="editing"
            submit-label="Save changes"
            success-message="Container updated"
            @success="reload"
        />

        <ShDialog v-model:open="historyOpen" :title="`History · ${history?.container_number ?? ''}`">
            <div v-if="!history?.events" class="grid place-items-center py-10 text-fg-muted"><LoaderCircle :size="22" class="animate-spin" /></div>
            <ol v-else class="space-y-4 border-l border-line pl-5">
                <li v-for="event in history.events" :key="event.id" class="relative">
                    <span class="absolute -left-[1.6rem] top-1 size-2.5 rounded-full bg-primary" />
                    <p class="text-sm font-semibold text-fg">{{ describe(event) }}</p>
                    <p class="text-xs text-fg-subtle">{{ fmtDateTime(event.occurred_at) }}<template v-if="event.recorder"> · {{ event.recorder.name }}</template></p>
                    <p v-if="event.remarks" class="mt-1 text-sm text-fg-muted">{{ event.remarks }}</p>
                </li>
            </ol>
        </ShDialog>
    </div>
</template>
