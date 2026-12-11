<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { SelectInput, ShPopupLink, ShTable, usePopups } from '@iankibetsh/sh-tailwind';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PageHeading from '@/components/PageHeading.vue';
import { formatTransportTime } from '@/lib/transportTime';

const table = ref(null);
const status = ref('');
const currentLocation = ref('');
const filters = ref(null);
const failed = ref(false);
const loadFilters = async () => {
    failed.value = false;
    try {
        const { data } = await shApis.doPost('ops/containers:overviewFilters');
        filters.value = data;
        if (currentLocation.value && !data.locations.includes(currentLocation.value)) currentLocation.value = '';
    } catch {
        failed.value = true;
    }
};
onMounted(loadFilters);

const params = computed(() => ({ tracking_status: status.value, current_location: currentLocation.value }));
const statuses = computed(() => [{ value: '', label: 'All statuses' }, ...(filters.value?.statuses ?? [])]);
const locations = computed(() => [{ value: '', label: 'All locations' }, ...(filters.value?.locations ?? [])]);
const selectClass = 'rounded-lg border border-line bg-surface px-3 py-2 text-sm text-fg';
const columns = [
    { name: 'container_number', label: 'Container' },
    { name: 'bl_number', label: 'BL / client' },
    { name: 'location', label: 'Current location', sortable: false },
    { name: 'tracking_status', label: 'Status', sortable: false },
    { name: 'last_update_at', label: 'Last update' },
];
const badges = {
    in_transit: 'bg-primary-soft text-primary-strong',
    empty_return_in_transit: 'bg-primary-soft text-primary-strong',
    railed_to_icd: 'bg-primary-soft text-primary-strong',
    at_yard: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    delivered: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    empty_returned: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
};
const refresh = () => { table.value?.reload(); loadFilters(); };
const stop = usePopups().onClosed(({ name }) => { if (name === 'ContainerDetails') refresh(); });
onBeforeUnmount(stop);
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Containers" description="See the last recorded location, current status, and ETA for containers across bills of lading." />
        <div class="rounded-2xl border border-line bg-surface p-4 sm:p-6">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <div class="inline-flex items-center gap-2 text-sm text-fg-muted">
                    <label for="container-status-filter">Status</label>
                    <SelectInput id="container-status-filter" v-model="status" :options="statuses" :disabled="!filters" :class="selectClass" />
                </div>
                <div class="inline-flex items-center gap-2 text-sm text-fg-muted">
                    <label for="container-location-filter">Location</label>
                    <SelectInput id="container-location-filter" v-model="currentLocation" :options="locations" :disabled="!filters" :class="selectClass" />
                </div>
                <button type="button" class="ml-auto rounded-lg border border-line px-3 py-2 text-sm font-semibold text-fg hover:bg-muted" @click="refresh">Refresh</button>
                <p v-if="failed" role="alert" class="basis-full text-sm text-fg-muted">Filters could not be loaded. Refresh to try again.</p>
            </div>
            <ShTable ref="table" endpoint="ops/containers:overview" :params="params" :columns="columns"
                sort-by="last_update_at" sort-method="desc" search-placeholder="Search containers"
                empty-message="No containers match your search and filters." :cache="false">
                <template #actions="{ row }">
                    <ShPopupLink comp="ContainerDetails" type="drawer" size="xl" title="Container details" :props="{ id: row.id }"
                        class="inline-flex rounded-lg px-2.5 py-1.5 text-sm font-semibold text-primary-strong hover:bg-primary-soft" @click.stop>Details</ShPopupLink>
                </template>
                <template #cell-container_number="{ row }">
                    <ShPopupLink comp="ContainerDetails" type="drawer" size="xl" title="Container details" :props="{ id: row.id }"
                        class="whitespace-nowrap font-mono font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.container_number }}</ShPopupLink>
                    <p v-if="row.size_type" class="text-xs text-fg-muted">{{ row.size_type }}</p>
                </template>
                <template #cell-bl_number="{ row }">
                    <p class="font-semibold text-fg">{{ row.bl_number }}</p>
                    <p class="text-xs text-fg-muted">{{ row.client_name }}</p>
                </template>
                <template #cell-location="{ row }">
                    <p>{{ row.current_location === 'On the road' ? row.location : row.current_location }}</p>
                    <p v-if="row.transport?.state === 'assigned'" class="text-xs text-fg-muted">{{ row.transport.loaded_at ? 'Loaded · awaiting departure for' : 'Truck assigned to' }} {{ row.transport.destination }}</p>
                    <p v-if="row.transport?.eta_at" class="text-xs text-fg-muted">ETA {{ formatTransportTime(row.transport.eta_at) }} EAT</p>
                </template>
                <template #cell-tracking_status="{ row }">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold" :class="badges[row.tracking_status] ?? 'bg-muted text-fg-muted'">{{ row.status_label }}</span>
                </template>
                <template #cell-last_update_at="{ row }">
                    <span class="whitespace-nowrap">{{ formatTransportTime(row.last_update_at) }}<template v-if="row.last_update_at"> EAT</template></span>
                </template>
            </ShTable>
        </div>
    </section>
</template>
