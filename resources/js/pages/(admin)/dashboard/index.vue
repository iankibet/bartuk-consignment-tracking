<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { CircleAlert, FileText, PackageCheck, Ship, Timer } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import RowActions from '@/components/RowActions.vue';

definePage({ meta: { title: 'Dashboard', description: 'What needs attention today across open BLs and containers.', breadcrumbs: [] } });

const router = useRouter();
const s = ref(null);
onMounted(async () => {
    const { data } = await shApis.doPost('ops/dashboard:summary');
    s.value = data;
});

const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' }) : '—');
const daysFrom = (d) => Math.round((new Date(`${String(d).slice(0, 10)}T00:00:00`) - new Date(new Date().toDateString())) / 86400000);
const when = (d) => {
    const n = daysFrom(d);
    if (n < 0) return `${-n} day${n === -1 ? '' : 's'} ago`;
    if (n === 0) return 'today';
    return n === 1 ? 'tomorrow' : `in ${n} days`;
};

// headline tiles; each opens the screen where it can be acted on
const tiles = computed(() => s.value && [
    { label: 'Open BLs', value: s.value.open_bls, icon: FileText, to: '/bls' },
    { label: 'Vessels due in 7 days', value: s.value.arriving_7_days, icon: Ship, to: null, note: 'BLs whose vessel hasn\'t arrived' },
    { label: 'Cleared for loading', value: s.value.loadable, icon: PackageCheck, to: '/loading-queue', note: `${s.value.marked_ready} marked ready` },
    {
        label: 'Storage charges',
        value: s.value.storage_running,
        icon: Timer,
        to: null,
        note: `running now · ${s.value.storage_soon} start within ${s.value.alert_days} day${s.value.alert_days === 1 ? '' : 's'}`,
        tone: s.value.storage_running ? 'critical' : s.value.storage_soon ? 'warning' : null,
    },
    {
        label: 'Open holds',
        value: s.value.open_holds,
        icon: CircleAlert,
        to: null,
        note: `${s.value.open_issues} open issue${s.value.open_issues === 1 ? '' : 's'} in all`,
        tone: s.value.open_holds ? 'warning' : null,
    },
]);
const TONES = {
    critical: 'border-red-500/40 bg-red-500/5',
    warning: 'border-amber-500/40 bg-amber-500/5',
};
const ICON_TONES = { critical: 'text-red-700 dark:text-red-300', warning: 'text-amber-700 dark:text-amber-300' };

// open BLs by stage: one series, one hue; each bar opens the filtered BL list
const maxStage = computed(() => Math.max(1, ...(s.value?.stages ?? []).map((x) => x.count)));
const openStage = (stage) => router.push({ path: '/bls', query: { status: stage.status } });

// every row has a visible action; the whole row opens the BL too
const viewBl = [{ label: 'View BL', kind: 'view', link: '/bls/{bl_id}' }];
const viewArrival = [{ label: 'View', kind: 'view', link: '/bls/{id}' }];

const chargeColumns = [
    { name: 'container_number', label: 'Container' },
    { name: 'bl_number', label: 'BL / client' },
    { name: 'first_charge_on', label: 'Charges from' },
    { name: 'status', label: 'Where', sortable: false },
];
const arrivalColumns = [
    { name: 'bl_number', label: 'BL / client' },
    { name: 'vessel_name', label: 'Vessel' },
    { name: 'eta', label: 'ETA', sortable: false },
];
const attentionColumns = [
    { name: 'title', label: 'Issue' },
    { name: 'bl_number', label: 'BL / client' },
    { name: 'raised_at', label: 'Raised' },
];
// one line per charge that's running or due soon; merged when both start the same day
const chargeLine = (row) => {
    const live = (c) => c.state === 'running' || c.state === 'due_soon';
    const r = row.charges.remarshalling;
    const st = row.charges.storage;
    if (live(r) && live(st) && r.starts_on === st.starts_on) return [{ type: 'Remarshalling & storage', ...st }];
    return [...(live(r) ? [{ type: 'Remarshalling', ...r }] : []), ...(live(st) ? [{ type: 'Storage', ...st }] : [])];
};
</script>

<template>
    <div class="space-y-6">
        <!-- headline numbers -->
        <div v-if="!s" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div v-for="i in 5" :key="i" class="h-28 animate-pulse rounded-2xl bg-muted" />
        </div>
        <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <component :is="tile.to ? 'RouterLink' : 'div'" v-for="tile in tiles" :key="tile.label" :to="tile.to ?? undefined"
                class="rounded-2xl border px-5 py-4 transition" :class="[TONES[tile.tone] ?? 'border-line bg-surface', tile.to ? 'hover:border-primary/50' : '']">
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-fg-subtle">
                    <component :is="tile.icon" :size="14" :class="ICON_TONES[tile.tone] ?? ''" /> {{ tile.label }}
                </p>
                <p class="mt-1.5 text-3xl font-semibold tracking-tight text-fg">{{ tile.value }}</p>
                <p v-if="tile.note" class="mt-0.5 text-xs text-fg-muted">{{ tile.note }}</p>
            </component>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
            <!-- open BLs by stage -->
            <section class="rounded-[1.5rem] border border-line bg-surface p-6">
                <h2 class="font-semibold text-fg">Open BLs by stage</h2>
                <p class="mt-0.5 text-sm text-fg-muted">Click a stage to see its BLs.</p>
                <div v-if="s" class="mt-5 space-y-1">
                    <button v-for="stage in s.stages" :key="stage.status" type="button"
                        class="group grid w-full grid-cols-[12rem_minmax(0,1fr)_2rem] items-center gap-3 rounded-lg px-2 py-1.5 text-left hover:bg-muted"
                        :title="`${stage.label}: ${stage.count} BL${stage.count === 1 ? '' : 's'}`" @click="openStage(stage)">
                        <span class="truncate text-sm text-fg-muted group-hover:text-fg">{{ stage.label }}</span>
                        <span class="h-3 rounded-r bg-muted">
                            <span v-if="stage.count" class="block h-3 rounded-r bg-primary transition-all" :style="{ width: `${Math.max(4, (stage.count / maxStage) * 100)}%` }" />
                        </span>
                        <span class="text-right text-sm font-semibold tabular-nums" :class="stage.count ? 'text-fg' : 'text-fg-subtle'">{{ stage.count }}</span>
                    </button>
                </div>
            </section>

            <!-- charges -->
            <section class="rounded-[1.5rem] border border-line bg-surface p-6">
                <h2 class="font-semibold text-fg">Storage &amp; remarshalling charges</h2>
                <p class="mt-0.5 text-sm text-fg-muted">Containers still on the ground whose charges are running or start soon. Clear or load them first.</p>
                <div class="mt-4">
                    <ShTable endpoint="ops/dashboard:charges" :columns="chargeColumns" row-link="/bls/{bl_id}" :searchable="false" :per-page="10" empty-message="No charges running or due soon." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="viewBl" icon-only /></template>
                        <template #cell-container_number="{ row }"><span class="font-mono font-semibold text-fg">{{ row.container_number }}</span></template>
                        <template #cell-bl_number="{ row }">
                            <RouterLink :to="`/bls/${row.bl_id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                            <p class="text-xs text-fg-muted">{{ row.client }}</p>
                        </template>
                        <template #cell-first_charge_on="{ row }">
                            <p v-for="c in chargeLine(row)" :key="c.type" class="text-sm" :class="c.state === 'running' ? 'font-semibold text-red-700 dark:text-red-300' : 'font-semibold text-amber-700 dark:text-amber-300'">
                                {{ c.type }} {{ c.state === 'running' ? 'running since' : 'from' }} {{ fmt(c.starts_on) }}
                                <span class="font-normal text-fg-muted">({{ when(c.starts_on) }})</span>
                            </p>
                        </template>
                        <template #cell-status="{ row }"><span class="text-sm text-fg-muted">{{ row.location }}</span></template>
                    </ShTable>
                </div>
            </section>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <section class="rounded-[1.5rem] border border-line bg-surface p-6">
                <h2 class="font-semibold text-fg">Arriving soon</h2>
                <p class="mt-0.5 text-sm text-fg-muted">Vessels due in the next 7 days (or a little overdue) with no arrival recorded.</p>
                <div class="mt-4">
                    <ShTable endpoint="ops/dashboard:arriving" :columns="arrivalColumns" row-link="/bls/{id}" :searchable="false" :per-page="10" empty-message="No vessels due this week." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="viewArrival" icon-only /></template>
                        <template #cell-bl_number="{ row }">
                            <RouterLink :to="`/bls/${row.id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                            <p class="text-xs text-fg-muted">{{ row.client }}</p>
                        </template>
                        <template #cell-vessel_name="{ row }">
                            <p class="text-sm">{{ row.vessel_name }} / {{ row.voyage_number }}</p>
                            <p class="text-xs text-fg-subtle">{{ row.containers_count }} container{{ row.containers_count === 1 ? '' : 's' }}</p>
                        </template>
                        <template #cell-eta="{ row }">
                            <p class="whitespace-nowrap">{{ fmt(row.eta) }}</p>
                            <p class="text-xs" :class="daysFrom(row.eta) < 0 ? 'text-amber-700 dark:text-amber-300' : 'text-fg-subtle'">{{ when(row.eta) }}</p>
                        </template>
                    </ShTable>
                </div>
            </section>

            <section class="rounded-[1.5rem] border border-line bg-surface p-6">
                <h2 class="font-semibold text-fg">Needs attention</h2>
                <p class="mt-0.5 text-sm text-fg-muted">Open holds first, then other issues, oldest first.</p>
                <div class="mt-4">
                    <ShTable endpoint="ops/dashboard:attention" :columns="attentionColumns" row-link="/bls/{bl_id}" :searchable="false" :per-page="10" empty-message="Nothing open. Good." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="viewBl" icon-only /></template>
                        <template #cell-title="{ row }">
                            <p class="font-semibold text-fg"><span v-if="row.kind === 'hold'" class="mr-1.5 rounded-full bg-red-500/10 px-2 py-0.5 text-xs font-semibold text-red-700 dark:text-red-300">Hold</span>{{ row.title }}</p>
                        </template>
                        <template #cell-bl_number="{ row }">
                            <RouterLink :to="`/bls/${row.bl_id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.bl_number }}</RouterLink>
                            <p class="text-xs text-fg-muted">{{ row.client }}</p>
                        </template>
                        <template #cell-raised_at="{ row }"><span class="whitespace-nowrap text-sm">{{ fmt(row.raised_at) }}</span></template>
                    </ShTable>
                </div>
            </section>
        </div>
    </div>
</template>
