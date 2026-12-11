<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { SelectInput, ShTable, ShTabs } from '@iankibetsh/sh-tailwind';
import { computed, onMounted, ref } from 'vue';
import ContainerTransportDialog from '@/components/transport/ContainerTransportDialog.vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';
import { formatTransportTime } from '@/lib/transportTime';

definePage({ title: 'Dispatch and storage' });

const tab = ref('dispatch');
const tabs = [{ key: 'dispatch', label: 'Dispatch' }, { key: 'storage', label: 'Yard inventory' }];
const dispatchTable = ref(null);
const storageTable = ref(null);
const target = ref(null);
const state = ref('');
const yard = ref('');
const yards = ref([]);
const yardError = ref(false);
const loadYards = async () => {
    yardError.value = false;
    try {
        const { data } = await shApis.doPost('ops/container-transport:yards');
        yards.value = data.yards;
    } catch {
        yardError.value = true;
    }
};
onMounted(loadYards);

const filters = [{ value: '', label: 'All open movements' }, { value: 'assigned', label: 'Awaiting departure' }, { value: 'in_transit', label: 'On the road' }];
const dispatchParams = computed(() => ({ state: state.value }));
const storageParams = computed(() => ({ yard_id: yard.value || null }));
const yardOptions = computed(() => [{ id: '', name: 'All yards' }, ...yards.value]);
const containerColumns = [
    { name: 'container_number', label: 'Container' },
    { name: 'bl_number', label: 'Bill of lading' },
];
const purposeLabels = { delivery: 'Delivery', yard_transfer: 'Yard transfer', empty_return: 'Empty return' };
const dispatchColumns = [
    ...containerColumns,
    { name: 'registration', label: 'Truck' },
    { name: 'route', label: 'Movement', sortable: false },
    { name: 'state', label: 'Status', sortable: false },
    { name: 'eta_at', label: 'ETA (EAT)' },
];
const storageColumns = [
    ...containerColumns,
    { name: 'destination_name', label: 'Yard' },
    { name: 'arrived_at', label: 'In yard since (EAT)' },
    { name: 'onward', label: 'Onward pickup', sortable: false },
];
const actions = [
    { label: 'Transport', kind: 'loaded', handler: (row) => { target.value = row; } },
    { label: 'View BL', kind: 'view', link: '/bls/{bl_id}', permission: 'bls.list' },
];
const reload = () => { dispatchTable.value?.reload(); storageTable.value?.reload(); };
const timeInYard = (date) => {
    const hours = Math.max(0, Math.floor((Date.now() - new Date(date).getTime()) / 3_600_000));
    if (hours === 0) return 'Under an hour';
    if (hours < 24) return `${hours} h`;
    const days = Math.floor(hours / 24);
    return `${days} d ${hours % 24} h`;
};
const selectClass = 'rounded-lg border border-line bg-surface px-3 py-2 text-sm text-fg';
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Dispatch and storage" description="Track truck assignments, containers on the road, and containers in storage yards." />
        <div class="rounded-2xl border border-line bg-surface p-4 sm:p-6">
            <ShTabs v-model:tab="tab" :tabs="tabs" variant="underline">
                <template #tab-dispatch>
                    <div class="mt-4 space-y-3">
                        <label class="inline-flex items-center gap-2 text-sm text-fg-muted">Status
                            <SelectInput v-model="state" :options="filters" :class="selectClass" />
                        </label>
                        <ShTable ref="dispatchTable" endpoint="ops/container-transport:dispatch" :params="dispatchParams" :columns="dispatchColumns"
                            search-placeholder="Search dispatch" empty-message="No open movements match." sort-by="eta_at" sort-method="asc" :cache="false">
                            <template #actions="{ row }"><RowActions :row="row" :actions="actions" /></template>
                            <template #cell-route="{ row }">
                                <p>{{ row.origin_name }} → {{ row.destination_name }}</p>
                                <p v-if="purposeLabels[row.purpose]" class="text-xs text-fg-muted">{{ purposeLabels[row.purpose] }}</p>
                            </template>
                            <template #cell-state="{ row }">{{ row.departed_at ? 'On the road' : row.loaded_at ? 'Loaded · awaiting departure' : 'Awaiting loading' }}</template>
                            <template #cell-eta_at="{ row }">{{ formatTransportTime(row.eta_at) }}</template>
                        </ShTable>
                    </div>
                </template>
                <template #tab-storage>
                    <div class="mt-4 space-y-3">
                        <label class="inline-flex items-center gap-2 text-sm text-fg-muted">Storage yard
                            <SelectInput v-model="yard" :options="yardOptions" :class="selectClass" />
                        </label>
                        <p v-if="yardError" class="text-sm text-fg-muted">Yards could not be loaded. <button type="button" class="font-semibold text-primary-strong" @click="loadYards">Retry</button></p>
                        <ShTable ref="storageTable" endpoint="ops/container-transport:storage" :params="storageParams" :columns="storageColumns"
                            search-placeholder="Search yard inventory" empty-message="No containers are recorded in these yards." sort-by="arrived_at" sort-method="asc" :cache="false">
                            <template #actions="{ row }"><RowActions :row="row" :actions="actions" /></template>
                            <template #cell-arrived_at="{ row }">
                                <p>{{ formatTransportTime(row.arrived_at) }}</p>
                                <p class="text-xs text-fg-muted">{{ timeInYard(row.arrived_at) }}</p>
                            </template>
                            <template #cell-onward="{ row }">{{ row.onward_assigned ? 'Truck assigned' : 'Awaiting assignment' }}</template>
                        </ShTable>
                    </div>
                </template>
            </ShTabs>
        </div>
        <ContainerTransportDialog v-model="target" @changed="reload" />
    </section>
</template>
