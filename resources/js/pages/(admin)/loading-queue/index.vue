<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable, ShTabs } from '@iankibetsh/sh-tailwind';
import { Clock, PackageCheck } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';
import ContainerTransportDialog from '@/components/transport/ContainerTransportDialog.vue';

const userStore = useUserStore();
const canMark = computed(() => userStore.isAllowedTo('loading_queue.update'));

const counts = ref(null);
const loadCounts = async () => {
    const { data } = await shApis.doPost('ops/loading-queue:counts');
    counts.value = data;
};
onMounted(loadCounts);

const tab = ref('queue');
const tabs = computed(() => [
    { key: 'queue', label: 'Cleared for loading', icon: PackageCheck, count: counts.value?.loadable },
    { key: 'waiting', label: 'Waiting for clearance', icon: Clock, count: counts.value?.waiting },
]);
const readyOnly = ref(false);
const queueParams = computed(() => (readyOnly.value ? { state: 'ready' } : {}));

const transportTarget = ref(null);
const queueTable = ref(null);
const waitingTable = ref(null);
const reloadAll = () => { queueTable.value?.reload(); waitingTable.value?.reload(); loadCounts(); };

const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : '—');
const daysSince = (d) => (d ? Math.max(0, Math.floor((Date.now() - new Date(`${String(d).slice(0, 10)}T00:00:00`)) / 86400000)) : null);

const STORAGE = {
    running: { label: 'Storage running', cls: 'text-red-700 dark:text-red-300 font-semibold' },
    due_soon: { label: 'Storage soon', cls: 'text-amber-700 dark:text-amber-300 font-semibold' },
    free: { label: 'Free', cls: 'text-fg-muted' },
    none: { label: '—', cls: 'text-fg-subtle' },
};

const queueColumns = [
    { name: 'queue_position', label: '#', sortable: false },
    { name: 'container_number', label: 'Container' },
    { name: 'bl_number', label: 'BL / client' },
    { name: 'arrived_on', label: 'Arrived' },
    { name: 'charges', label: 'Storage', sortable: false },
    { name: 'status', label: 'Status', sortable: false },
];
const waitingColumns = [
    { name: 'container_number', label: 'Container' },
    { name: 'bl_number', label: 'BL / client' },
    { name: 'arrived_on', label: 'Arrived' },
    { name: 'blocked', label: 'Waiting for', sortable: false },
    { name: 'charges', label: 'Storage', sortable: false },
];
const blockers = (row) => [
    ...(row.bl_released_at ? [] : ['Authority release']),
    ...(row.kpa_charges_status === 'paid' ? [] : ['KPA payment']),
    ...(Number(row.unpaid_container_kpa) ? ['Container KPA charge'] : []),
    ...(Number(row.open_holds) ? ['Hold to be lifted'] : []),
];

// ── mark ready / loaded (bulk) ──────────────────────────────
const markError = ref('');
const marking = ref(null); // { status, rows }
const markOpen = computed({ get: () => marking.value !== null, set: (o) => { if (!o) { marking.value = null; markError.value = ''; } } });
const markFields = [
    { name: 'occurred_at', type: 'date', withTime: true, label: 'When?', helper: 'Leave blank for now.' },
    { name: 'remarks', type: 'textarea', rows: 2, label: 'Remarks', placeholder: 'Optional, e.g. truck KCX 123A' },
];
const markTitle = computed(() => {
    if (!marking.value) return '';
    const n = marking.value.rows.length;
    return `${marking.value.status === 'loaded' ? 'Mark loaded' : 'Mark ready for loading'}: ${n} container${n > 1 ? 's' : ''}`;
});
const markPayload = (data) => {
    markError.value = '';
    return { ...data, ids: marking.value.rows.map((r) => r.id), status: marking.value.status };
};
const showMarkError = (error) => {
    const errors = error.response?.data?.errors;
    markError.value = errors?.status?.[0] ?? errors?.ids?.[0] ?? '';
};

const multiActions = [
    { label: 'Mark ready', kind: 'ready', handler: (rows) => { marking.value = { status: 'ready_to_load', rows }; }, permission: 'loading_queue.update' },
    { label: 'Mark loaded', kind: 'loaded', handler: (rows) => { marking.value = { status: 'loaded', rows }; }, permission: 'loading_queue.update' },
];
const rowActions = [
    { label: 'Transport', kind: 'loaded', handler: (row) => { transportTarget.value = row; }, permission: 'container_transport.list' },
    { label: 'View BL', kind: 'view', link: '/bls/{bl_id}' },
    { label: 'Mark loaded', kind: 'loaded', handler: (row) => { marking.value = { status: 'loaded', rows: [row] }; }, permission: 'loading_queue.update', show: (row) => row.transport?.state === 'assigned' },
];
const waitingActions = [{ label: 'View BL', kind: 'view', link: '/bls/{bl_id}' }];
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Loading queue"
            description="See which containers are cleared for loading and which are waiting on releases, payments, or holds." />

        <div v-if="counts" class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-line bg-surface px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Cleared for loading</p>
                <p class="mt-1 text-2xl font-semibold text-fg">{{ counts.loadable }}</p>
            </div>
            <div class="rounded-2xl border border-line bg-surface px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Marked ready</p>
                <p class="mt-1 text-2xl font-semibold text-fg">{{ counts.ready }}</p>
            </div>
            <div class="rounded-2xl border border-line bg-surface px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Waiting for clearance</p>
                <p class="mt-1 text-2xl font-semibold text-fg">{{ counts.waiting }}</p>
            </div>
        </div>

        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTabs v-model:tab="tab" :tabs="tabs" variant="underline">
                <template #tab-queue>
                    <div class="mt-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-sm text-fg-muted">Released, KPA paid and free of holds. <strong>#</strong> is the arrival order within each BL, as a guide; load in any order.<template v-if="canMark"> Tick containers to mark them.</template></p>
                            <label class="flex items-center gap-2 text-sm text-fg-muted"><input v-model="readyOnly" type="checkbox" class="accent-[var(--color-primary)]"> Marked ready only</label>
                        </div>
                        <ShTable ref="queueTable" endpoint="ops/loading-queue:queue" :params="queueParams" :columns="queueColumns" :multi-actions="multiActions"
                            search-placeholder="Search container, BL or client" empty-message="Nothing is cleared for loading right now." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="rowActions" :reload="() => queueTable?.reload()" /></template>
                            <template #cell-queue_position="{ row }">
                                <span class="grid size-7 place-items-center rounded-full text-xs font-bold" :class="Number(row.queue_position) === 1 ? 'bg-primary text-on-primary' : 'bg-muted text-fg-muted'">{{ row.queue_position }}</span>
                            </template>
                            <template #cell-container_number="{ row }">
                                <p class="font-mono font-semibold text-fg">{{ row.container_number }}</p>
                                <p class="text-xs text-fg-subtle">{{ row.size_type ?? '' }} · {{ row.location }}</p>
                            </template>
                            <template #cell-bl_number="{ row }">
                                <RouterLink :to="`/bls/${row.bl_id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                                <p class="text-xs text-fg-muted">{{ row.client }}</p>
                            </template>
                            <template #cell-arrived_on="{ row }">
                                <p class="whitespace-nowrap">{{ fmt(row.arrived_on) }}</p>
                                <p class="text-xs text-fg-subtle">{{ daysSince(row.arrived_on) }} day(s) ago</p>
                            </template>
                            <template #cell-charges="{ row }">
                                <span class="whitespace-nowrap text-sm" :class="STORAGE[row.charges.storage.state].cls">{{ STORAGE[row.charges.storage.state].label }}<template v-if="row.charges.storage.starts_on && row.charges.storage.state !== 'none'"> · {{ fmt(row.charges.storage.starts_on) }}</template></span>
                            </template>
                            <template #cell-status="{ row }">
                                <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.status === 'ready_to_load' ? 'bg-sky-500/10 text-sky-700 dark:text-sky-300' : 'bg-muted text-fg-muted'">{{ row.status === 'ready_to_load' ? 'Ready' : 'Cleared' }}</span>
                                <p v-if="row.transport?.state === 'assigned'" class="mt-1 text-xs text-fg-muted">Truck assigned</p>
                            </template>
                        </ShTable>
                    </div>
                </template>

                <template #tab-waiting>
                    <div class="mt-4 space-y-3">
                        <p class="text-sm text-fg-muted">On the ground but not cleared yet, longest waiting first. Open the BL to record releases, payments or lift holds.</p>
                        <ShTable ref="waitingTable" endpoint="ops/loading-queue:waiting" :columns="waitingColumns" row-link="/bls/{bl_id}" search-placeholder="Search container, BL or client" empty-message="Nothing is waiting for clearance." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="waitingActions" :reload="() => waitingTable?.reload()" /></template>
                            <template #cell-container_number="{ row }">
                                <p class="font-mono font-semibold text-fg">{{ row.container_number }}</p>
                                <p class="text-xs text-fg-subtle">{{ row.size_type ?? '' }} · {{ row.location }}</p>
                            </template>
                            <template #cell-bl_number="{ row }">
                                <RouterLink :to="`/bls/${row.bl_id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                                <p class="text-xs text-fg-muted">{{ row.client }}</p>
                            </template>
                            <template #cell-arrived_on="{ row }">
                                <p class="whitespace-nowrap">{{ fmt(row.arrived_on) }}</p>
                                <p class="text-xs text-fg-subtle">{{ daysSince(row.arrived_on) }} day(s) ago</p>
                            </template>
                            <template #cell-blocked="{ row }">
                                <div class="flex flex-wrap gap-1.5">
                                    <span v-for="b in blockers(row)" :key="b" class="whitespace-nowrap rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ b }}</span>
                                </div>
                            </template>
                            <template #cell-charges="{ row }">
                                <span class="whitespace-nowrap text-sm" :class="STORAGE[row.charges.storage.state].cls">{{ STORAGE[row.charges.storage.state].label }}<template v-if="row.charges.storage.starts_on && row.charges.storage.state !== 'none'"> · {{ fmt(row.charges.storage.starts_on) }}</template></span>
                            </template>
                        </ShTable>
                    </div>
                </template>
            </ShTabs>
        </div>

        <ShDialogForm v-model:open="markOpen" :title="markTitle" action="ops/loading-queue:mark" :fields="markFields" :pre-submit="markPayload"
            :submit-label="marking?.status === 'loaded' ? 'Mark loaded' : 'Mark ready'" @error="showMarkError" @success="reloadAll">
            <p v-if="marking?.status === 'loaded'" class="text-sm text-fg-muted">Record loading only after the containers are on their assigned trucks.</p>
            <p v-if="markError" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ markError }}</p>
        </ShDialogForm>

        <ContainerTransportDialog v-model="transportTarget" @changed="reloadAll" />
    </section>
</template>
