<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { isClientUser } from '@/lib/app';
import { statusTone, useBlFormOptions } from './components/blForm';
import { withData } from '@/lib/formDefaults';
import RowActions from '@/components/RowActions.vue';

definePage({ meta: { title: 'Bills of lading' } });

const userStore = useUserStore();
const router = useRouter();
const isClient = computed(() => isClientUser(userStore.user));
const { options, load, fields, onFieldChanged, draft, resetDraft } = useBlFormOptions();
onMounted(load);

const route = useRoute();
const statusFilter = ref(route.query.status ? String(route.query.status) : 'open');
const params = computed(() => (statusFilter.value === 'all' ? {} : { status: statusFilter.value }));

const columns = computed(() => [
    { name: 'bl_number', label: 'BL number' },
    ...(isClient.value ? [] : [{ name: 'client', label: 'Client' }]),
    { name: 'vessel_name', label: 'Vessel / voyage' },
    { name: 'eta', label: 'ETA', sortable: false },
    { name: 'ata', label: 'ATA', sortable: false },
    { name: 'containers_count', label: 'Containers', sortable: false },
    { name: 'clearance_route', label: 'Route' },
    { name: 'status', label: 'Status' },
]);

const fmt = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const opened = (response) => router.push(`/bls/${response.bl.id}`);
const actions = [{ label: 'View', kind: 'view', link: '/bls/{id}' }];
</script>

<template>
    <section>
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <label class="flex items-center gap-2 text-sm text-fg-muted">
                Show
                <select v-model="statusFilter" class="rounded-xl border border-line bg-surface px-3 py-2 text-sm text-fg">
                    <option value="open">Open BLs</option>
                    <option value="all">All BLs</option>
                    <option v-for="s in options.statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                </select>
            </label>
            <ShDialogForm
                v-if="userStore.isAllowedTo('bls.create')"
                title="New BL"
                action="ops/bls:create"
                :fields="withData(fields, draft)"
                :current-data="draft ?? undefined"
                size="lg"
                submit-label="Add BL"
                success-message="BL added"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @field-changed="onFieldChanged"
                @closed="resetDraft"
                @success="opened"
            >
                <template #trigger><Plus :size="18" /> New BL</template>
            </ShDialogForm>
        </div>

        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTable
                endpoint="ops/bls:list"
                :params="params"
                :columns="columns"
               
                row-link="/bls/{id}"
                :search-placeholder="isClient ? 'Search BL number or vessel' : 'Search BL number, client, vessel or consignee'"
                sort-by="bls.created_at"
                sort-method="desc"
                :empty-message="isClient ? 'No consignments for you yet.' : 'No BLs here yet.'"
                :cache="false"
            >
<template #actions="{ row }"><RowActions :row="row" :actions="actions" /></template>
                <template #cell-bl_number="{ row }">
                    <RouterLink :to="`/bls/${row.id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                </template>
                <template #cell-vessel_name="{ row }">{{ row.vessel_name ? `${row.vessel_name} / ${row.voyage_number}` : '—' }}</template>
                <template #cell-eta="{ row }">{{ fmt(row.eta) }}</template>
                <template #cell-ata="{ row }">{{ fmt(row.ata) }}</template>
                <template #cell-clearance_route="{ row }">{{ row.clearance_route_label }}</template>
                <template #cell-status="{ row }">
                    <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusTone(row.status)">{{ row.status_label }}</span>
                </template>
            </ShTable>
        </div>
    </section>
</template>
