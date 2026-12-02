<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { ShDialog, ShDialogForm, ShTable, ShTabs } from '@iankibetsh/sh-tailwind';
import { Clock, PackageCheck, TriangleAlert, Truck } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';

definePage({
    meta: {
        title: 'Loading queue',
        description: 'Containers cleared for loading, first in first out within each BL, and those still waiting for clearance.',
    },
});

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
const marking = ref(null); // { status, rows }
const markOpen = computed({ get: () => marking.value !== null, set: (o) => { if (!o) marking.value = null; } });
const markFields = [
    { name: 'occurred_at', type: 'date', withTime: true, label: 'When?', helper: 'Leave blank for now.' },
    { name: 'remarks', type: 'textarea', rows: 2, label: 'Remarks', placeholder: 'Optional, e.g. truck KCX 123A' },
];
const markTitle = computed(() => {
    if (!marking.value) return '';
    const n = marking.value.rows.length;
    return `${marking.value.status === 'loaded' ? 'Mark loaded' : 'Mark ready for loading'}: ${n} container${n > 1 ? 's' : ''}`;
});
const lastPayload = ref(null);
const markPayload = (data) => {
    lastPayload.value = { ...data, ids: marking.value.rows.map((r) => r.id), status: marking.value.status };
    return lastPayload.value;
};

// loading ahead of an earlier container asks first (server answers 409)
const skipPrompt = ref(null);
const skipOpen = computed({ get: () => skipPrompt.value !== null, set: (o) => { if (!o) skipPrompt.value = null; } });
const markFailed = (reason) => {
    if (reason?.response?.status === 409) {
        skipPrompt.value = { message: reason.response.data.message, payload: lastPayload.value };
        marking.value = null;
    }
};
const confirmSkip = async () => {
    try {
        const { data } = await shApis.doPost('ops/loading-queue:mark', { ...skipPrompt.value.payload, confirm_skip: true });
        shRepo.showToast(data.message, 'success');
        reloadAll();
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Could not update', 'error');
    } finally {
        skipPrompt.value = null;
    }
};

const multiActions = [
    { label: 'Mark ready', handler: (rows) => { marking.value = { status: 'ready_to_load', rows }; }, permission: 'loading_queue.update' },
    { label: 'Mark loaded', handler: (rows) => { marking.value = { status: 'loaded', rows }; }, permission: 'loading_queue.update' },
];
const rowActions = [
    { label: 'Loaded', handler: (row) => { marking.value = { status: 'loaded', rows: [row] }; }, permission: 'loading_queue.update' },
];
</script>

<template>
    <section class="space-y-5">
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
                            <p class="text-sm text-fg-muted">Released, KPA paid and free of holds. Load in order of <strong>#</strong> within each BL.<template v-if="canMark"> Tick containers to mark them.</template></p>
                            <label class="flex items-center gap-2 text-sm text-fg-muted"><input v-model="readyOnly" type="checkbox" class="accent-[var(--color-primary)]"> Marked ready only</label>
                        </div>
                        <ShTable ref="queueTable" endpoint="ops/loading-queue:queue" :params="queueParams" :columns="queueColumns" :actions="rowActions" :multi-actions="multiActions"
                            search-placeholder="Search container, BL or client" empty-message="Nothing is cleared for loading right now." :cache="false">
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
                            </template>
                        </ShTable>
                    </div>
                </template>

                <template #tab-waiting>
                    <div class="mt-4 space-y-3">
                        <p class="text-sm text-fg-muted">On the ground but not cleared yet, longest waiting first. Open the BL to record releases, payments or lift holds.</p>
                        <ShTable ref="waitingTable" endpoint="ops/loading-queue:waiting" :columns="waitingColumns" search-placeholder="Search container, BL or client" empty-message="Nothing is waiting for clearance." :cache="false">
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
            :submit-label="marking?.status === 'loaded' ? 'Mark loaded' : 'Mark ready'" @success="reloadAll" @error="markFailed" />

        <ShDialog v-model:open="skipOpen" title="Load out of order?" size="sm">
            <div class="flex gap-3">
                <TriangleAlert :size="22" class="shrink-0 text-amber-600 dark:text-amber-400" />
                <p class="text-sm text-fg">{{ skipPrompt?.message }}</p>
            </div>
            <p class="mt-3 text-sm text-fg-muted">If you go ahead, the history notes it was loaded out of FIFO order.</p>
            <template #footer="{ close }">
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-line px-4 py-2 text-sm font-semibold text-fg-muted hover:text-fg" @click="close">Cancel</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover" @click="confirmSkip"><Truck :size="16" /> Load anyway</button>
                </div>
            </template>
        </ShDialog>
    </section>
</template>
