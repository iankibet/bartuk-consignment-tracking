<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialogForm, ShTabs } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, CircleAlert, Ellipsis, FileText, LoaderCircle, Pencil, Route, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { useDropdown } from '@/composables/useDropdown';
import { withData } from '@/lib/formDefaults';
import BlActivity from './components/BlActivity.vue';
import BlClearance from './components/BlClearance.vue';
import BlContainers from './components/BlContainers.vue';
import BlDailyReport from './components/BlDailyReport.vue';
import BlDocuments from './components/BlDocuments.vue';
import BlFacts from './components/BlFacts.vue';
import BlProgress from './components/BlProgress.vue';
import { statusTone, useBlFormOptions } from './components/blForm';

definePage({ meta: { title: 'BL details', breadcrumbs: [{ label: 'Bills of lading', to: '/bls' }] } });

const route = useRoute();
const router = useRouter();
const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);
const { open: actionsOpen, root: actionsMenu, toggle: toggleActions } = useDropdown();

const tabs = computed(() => [
    { key: 'details' },
    { key: 'containers', permission: 'containers.list' },
    { key: 'clearance', permission: 'clearance.view' },
    { key: 'documents', permission: 'documents.view' },
].filter((tab) => !tab.permission || can(tab.permission)));
const activeTab = computed(() => {
    const requested = route.query.tab === 'activity' ? 'details' : route.query.tab;
    return tabs.value.find((tab) => tab.key === requested)?.key ?? tabs.value[0].key;
});

const bl = ref(null);
const statuses = ref([]);
const notFound = ref(false);

const fetchBl = async () => {
    try {
        const { data } = await shApis.doPost('ops/bls:get', { params: [Number(route.params.id)] });
        bl.value = data.bl;
        statuses.value = data.statuses;
    } catch {
        notFound.value = true;
    }
};

const { load, fields, onFieldChanged, draft, resetDraft } = useBlFormOptions();
onMounted(() => { fetchBl(); load(); });
useBreadcrumbLabel(() => bl.value?.bl_number);

const currentIndex = computed(() => statuses.value.findIndex((s) => s.value === bl.value?.status));

const statusFields = computed(() => [
    {
        name: 'status',
        type: 'select',
        label: 'New status',
        required: true,
        // suggest the next step; any status can be picked to correct a mistake
        value: statuses.value[currentIndex.value + 1]?.value ?? null,
        options: statuses.value.filter((s) => s.value !== bl.value?.status),
    },
    { name: 'occurred_at', type: 'date', withTime: true, label: 'When did it happen?', helper: 'Leave blank for now.' },
    { name: 'remarks', type: 'textarea', rows: 3, label: 'Remarks', placeholder: 'Optional. Shown in the history.' },
]);

const fmtDate = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

const clearanceRoute = computed(() => {
    const b = bl.value;
    return b?.clearance_route === 'cfs' && b.cfs_name ? `${b.clearance_route_label} · ${b.cfs_name}` : b?.clearance_route_label;
});
const voyage = computed(() => {
    const trip = bl.value?.voyage;
    return trip ? `${trip.vessel_name} / ${trip.voyage_number}` : null;
});

const clearanceDetails = computed(() => [
    { label: 'IDF number', value: bl.value?.idf_number },
    { label: 'Entry number', value: bl.value?.entry_number },
    { label: 'Entry lodged on', value: fmtDate(bl.value?.entry_lodged_at) },
    { label: 'Delivery order received', value: fmtDate(bl.value?.delivery_order_received_at) },
    { label: 'Remarshalling free days', value: bl.value?.remarshalling_free_days },
    { label: 'Storage free days', value: bl.value?.storage_free_days },
]);

const details = computed(() => {
    const b = bl.value;
    if (!b) return [];
    return [
        { label: 'Client', value: b.client?.name },
        { label: 'Category', value: b.category?.name },
        { label: 'Mode', value: b.mode === 'air' ? 'Air' : 'Sea' },
        { label: 'Shipping line', value: b.shipping_line?.name },
        { label: 'ETA', value: fmtDate(b.eta), note: b.eta_override ? 'Set on this BL' : null },
        { label: 'ATA', value: fmtDate(b.ata) },
        { label: 'Allocated on', value: fmtDate(b.allocated_at) },
        { label: 'Consignee', value: b.consignee },
        { label: 'Supplier', value: b.supplier_name },
        { label: 'Goods', value: b.goods_description },
        { label: 'HS code', value: b.hs_code },
        ...(!can('clearance.view') ? clearanceDetails.value : []),
        ...(b.closed_at ? [{ label: 'Closed on', value: fmtDate(b.closed_at) }] : []),
    ];
});

const updated = (response) => { bl.value = { ...bl.value, ...response.bl }; fetchBl(); };
</script>

<template>
    <div>
        <div v-if="notFound" class="rounded-2xl border border-line bg-surface p-8 text-center text-fg-muted">
            This BL doesn't exist or you don't have access to it.
            <RouterLink to="/bls" class="mt-4 block font-semibold text-primary-strong">Back to BLs</RouterLink>
        </div>
        <div v-else-if="!bl" class="grid min-h-[30rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>

        <section v-else class="min-w-0 space-y-5">
            <RouterLink to="/bls" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back to BLs</RouterLink>

            <header class="rounded-[1.5rem] border border-line bg-surface p-5 sm:p-6">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <h1 class="min-w-0 wrap-anywhere text-2xl font-semibold tracking-tight text-fg sm:text-3xl">{{ bl.bl_number }}</h1>
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusTone(bl.status)">{{ bl.status_label }}</span>
                        </div>
                        <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-fg-muted">
                            <span v-if="bl.client" class="font-medium text-fg">{{ bl.client.name }}</span>
                            <span>{{ clearanceRoute }}</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <ShDialogForm
                            v-if="can('bls.change_status')"
                            title="Change status"
                            action="ops/bls:changeStatus"
                            :fields="statusFields"
                            :current-data="{ id: bl.id }"
                            submit-label="Update status"
                            success-message="Status updated"
                            btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                            @success="updated"
                        >
                            <template #trigger><Route :size="17" /> Change status</template>
                        </ShDialogForm>
                        <ShDialogForm
                            v-if="can('bls.update')"
                            title="Edit BL"
                            action="ops/bls:update"
                            :fields="withData(fields, draft ?? bl)"
                            :current-data="draft ?? bl"
                            size="lg"
                            submit-label="Save changes"
                            success-message="BL updated"
                            btn-class="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-fg-muted hover:text-fg"
                            @field-changed="onFieldChanged"
                            @closed="resetDraft"
                            @success="updated"
                        >
                            <template #trigger><Pencil :size="16" /> Edit BL</template>
                        </ShDialogForm>
                        <BlDailyReport v-if="can('daily_reports.view')" :bl="bl" />
                        <div v-if="can('bls.delete')" ref="actionsMenu" class="relative">
                            <button
                                type="button"
                                class="inline-flex items-center rounded-xl border border-line bg-surface p-2.5 text-fg-muted hover:bg-muted hover:text-fg"
                                aria-label="More BL actions"
                                :aria-expanded="actionsOpen"
                                @click="toggleActions"
                            >
                                <Ellipsis :size="19" aria-hidden="true" />
                            </button>
                            <div v-if="actionsOpen" class="absolute right-0 z-30 mt-2 w-36 rounded-xl border border-line bg-surface p-1 shadow-lg">
                                <ShConfirmAction
                                    url="ops/bls:destroy"
                                    :data="{ id: bl.id }"
                                    title="Delete this BL?"
                                    message="Its history is deleted too. This cannot be undone."
                                    btn-class="inline-flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-500/10 dark:text-red-300"
                                    @success="router.push('/bls')"
                                    @canceled="actionsOpen = false"
                                ><Trash2 :size="16" aria-hidden="true" /> Delete BL</ShConfirmAction>
                            </div>
                        </div>
                    </div>
                </div>

                <dl
                    class="mt-5 grid gap-x-3 gap-y-3 border-t border-line pt-4 sm:flex sm:flex-wrap sm:gap-x-12"
                    :class="voyage && bl.containers_count != null ? 'grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_auto]' : 'grid-cols-2'"
                >
                    <div v-if="voyage" class="min-w-0">
                        <dt class="text-xs font-medium text-fg-muted">Vessel / voyage</dt>
                        <dd class="mt-1 wrap-anywhere text-sm font-semibold text-fg">{{ voyage }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-fg-muted">{{ bl.ata ? 'Actual arrival' : 'ETA' }}</dt>
                        <dd class="mt-1 text-sm font-semibold text-fg">{{ fmtDate(bl.ata ?? bl.eta) }}</dd>
                    </div>
                    <div v-if="bl.containers_count != null">
                        <dt class="text-xs font-medium text-fg-muted">Containers</dt>
                        <dd class="mt-1 text-sm font-semibold text-fg">{{ bl.containers_count }}</dd>
                    </div>
                </dl>

                <div v-if="bl.open_holds_count || bl.open_document_requests_count" class="mt-4 flex flex-wrap gap-2">
                    <RouterLink
                        v-if="bl.open_holds_count"
                        :to="{ query: { ...route.query, tab: 'clearance' } }"
                        class="inline-flex items-center gap-1.5 rounded-full bg-red-500/10 px-2.5 py-1 text-xs font-semibold text-red-700 hover:underline dark:text-red-300"
                    >
                        <CircleAlert :size="14" aria-hidden="true" />
                        {{ bl.open_holds_count }} open {{ bl.open_holds_count === 1 ? 'hold' : 'holds' }}
                    </RouterLink>
                    <RouterLink
                        v-if="bl.open_document_requests_count"
                        :to="{ query: { ...route.query, tab: 'documents' } }"
                        class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-700 hover:underline dark:text-amber-300"
                    >
                        <FileText :size="14" aria-hidden="true" />
                        {{ bl.open_document_requests_count }} open document {{ bl.open_document_requests_count === 1 ? 'request' : 'requests' }}
                    </RouterLink>
                </div>
            </header>

            <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(15rem,25%)]">
                <div class="min-w-0">
                    <ShTabs :tabs="tabs" :model-value="activeTab" sync="query" lazy>
                        <template #tab-details>
                            <div class="space-y-4">
                                <BlProgress :statuses="statuses" :current-index="currentIndex" />
                                <BlFacts title="BL details" :items="details" :notes="bl.notes" />
                            </div>
                        </template>
                        <template #tab-containers>
                            <BlContainers :bl="bl" @changed="fetchBl" />
                        </template>
                        <template #tab-clearance>
                            <BlClearance :bl="bl" @changed="fetchBl">
                                <BlFacts title="Customs references" :items="clearanceDetails" />
                            </BlClearance>
                        </template>
                        <template #tab-documents>
                            <BlDocuments :bl="bl" @changed="fetchBl" />
                        </template>
                    </ShTabs>
                </div>
                <BlActivity
                    :statuses="statuses"
                    :events="bl.status_events"
                    class="min-w-0 xl:sticky xl:top-22 xl:max-h-[calc(100dvh-7rem)] xl:overflow-y-auto"
                />
            </div>
        </section>
    </div>
</template>
