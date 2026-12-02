<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialogForm } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, Check, LoaderCircle, Pencil, Route } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import BlClearance from './components/BlClearance.vue';
import BlContainers from './components/BlContainers.vue';
import BlDailyReport from './components/BlDailyReport.vue';
import BlDocuments from './components/BlDocuments.vue';
import { statusTone, useBlFormOptions } from './components/blForm';
import { withData } from '@/lib/formDefaults';

definePage({ meta: { title: 'BL details', breadcrumbs: [{ label: 'Bills of lading', to: '/bls' }] } });

const route = useRoute();
const router = useRouter();
const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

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
const statusLabel = (value) => statuses.value.find((s) => s.value === value)?.label ?? value;
const AUTHORITIES = { kra_customs: 'KRA Customs', kebs: 'KEBS', kephis: 'KEPHIS', ppb: 'Pharmacy & Poisons Board', port_health: 'Port Health', kpa: 'KPA', other: 'Other authority' };
const KPA = { not_assessed: 'not assessed', assessed: 'assessed, unpaid', partially_paid: 'partly paid', paid: 'paid' };
// one line per history event, whatever changed
const describe = (event) => {
    switch (event.field) {
        case 'status': return statusLabel(event.to_value);
        case 'authority_release': return event.to_value
            ? `${AUTHORITIES[event.from_value] ?? event.from_value} released (${fmtDate(event.to_value)})`
            : `${AUTHORITIES[event.from_value] ?? event.from_value} release cleared`;
        case 'released_at': return event.to_value ? 'Released by all authorities' : 'No longer fully released';
        case 'kpa_charges_status': return `KPA charges ${KPA[event.to_value] ?? event.to_value}`;
        case 'issue_raised': return `${event.from_value === 'hold' ? 'Hold' : 'Issue'} raised: ${event.to_value}`;
        case 'issue_resolved': return `Resolved: ${event.to_value}`;
        case 'issue_reopened': return `Reopened: ${event.to_value}`;
        case 'document_uploaded': return `${event.from_value} uploaded (${event.to_value})`;
        case 'document_deleted': return `${event.from_value} deleted (${event.to_value})`;
        case 'document_requested': return `Asked the client for: ${event.to_value}`;
        case 'document_request_cancelled': return `Request cancelled: ${event.to_value}`;
        default: return `${event.field}: ${event.to_value ?? '—'}`;
    }
};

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
const fmtDateTime = (d) => (d ? new Date(d).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');

const details = computed(() => {
    const b = bl.value;
    if (!b) return [];
    return [
        { label: 'Client', value: b.client?.name },
        { label: 'Category', value: b.category?.name },
        { label: 'Mode', value: b.mode === 'air' ? 'Air' : 'Sea' },
        { label: 'Clearance route', value: b.clearance_route === 'cfs' && b.cfs_name ? `${b.clearance_route_label} · ${b.cfs_name}` : b.clearance_route_label },
        { label: 'Shipping line', value: b.shipping_line?.name },
        { label: 'Vessel / voyage', value: b.voyage ? `${b.voyage.vessel_name} / ${b.voyage.voyage_number}` : null },
        { label: 'ETA', value: fmtDate(b.eta), note: b.eta_override ? 'Set on this BL' : null },
        { label: 'ATA', value: fmtDate(b.ata) },
        { label: 'Allocated on', value: fmtDate(b.allocated_at) },
        { label: 'Consignee', value: b.consignee },
        { label: 'Supplier', value: b.supplier_name },
        { label: 'Goods', value: b.goods_description },
        { label: 'HS code', value: b.hs_code },
        { label: 'IDF number', value: b.idf_number },
        { label: 'Entry number', value: b.entry_number },
        { label: 'Entry lodged on', value: fmtDate(b.entry_lodged_at) },
        { label: 'Delivery order received', value: fmtDate(b.delivery_order_received_at) },
        { label: 'Remarshalling free days', value: b.remarshalling_free_days },
        { label: 'Storage free days', value: b.storage_free_days },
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

        <section v-else class="space-y-6">
            <RouterLink to="/bls" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back to BLs</RouterLink>

            <!-- header -->
            <div class="flex flex-col gap-4 rounded-[1.5rem] border border-line bg-surface p-6 sm:flex-row sm:items-start sm:justify-between sm:p-8">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.15em] text-fg-subtle">Bill of lading</p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-fg sm:text-3xl">{{ bl.bl_number }}</h1>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-fg-muted">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusTone(bl.status)">{{ bl.status_label }}</span>
                        <span>{{ bl.client?.name }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ bl.clearance_route_label }}</span>
                        <BlDailyReport :bl="bl" />
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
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
                        <template #trigger><Pencil :size="16" /> Edit</template>
                    </ShDialogForm>
                    <ShConfirmAction
                        v-if="can('bls.delete')"
                        url="ops/bls:destroy"
                        :data="{ id: bl.id }"
                        title="Delete this BL?"
                        message="Its history is deleted too. This cannot be undone."
                        btn-class="inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-500/10 dark:text-red-300"
                        @success="router.push('/bls')"
                    >Delete</ShConfirmAction>
                </div>
            </div>

            <!-- lifecycle -->
            <div class="overflow-x-auto rounded-[1.5rem] border border-line bg-surface p-6">
                <h2 class="font-semibold text-fg">Progress</h2>
                <ol class="mt-5 flex min-w-max items-start gap-0">
                    <li v-for="(step, i) in statuses" :key="step.value" class="flex w-24 flex-col items-center text-center">
                        <div class="flex w-full items-center">
                            <span class="h-0.5 flex-1" :class="i === 0 ? 'bg-transparent' : i <= currentIndex ? 'bg-primary' : 'bg-line'" />
                            <span
                                class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold"
                                :class="i < currentIndex ? 'bg-primary text-on-primary' : i === currentIndex ? 'bg-primary text-on-primary ring-4 ring-primary/20' : 'border border-line bg-muted text-fg-subtle'"
                            >
                                <Check v-if="i < currentIndex" :size="14" />
                                <template v-else>{{ i + 1 }}</template>
                            </span>
                            <span class="h-0.5 flex-1" :class="i === statuses.length - 1 ? 'bg-transparent' : i < currentIndex ? 'bg-primary' : 'bg-line'" />
                        </div>
                        <span class="mt-2 px-1 text-xs leading-4" :class="i === currentIndex ? 'font-semibold text-fg' : 'text-fg-muted'">{{ step.label }}</span>
                    </li>
                </ol>
            </div>

            <BlContainers :bl="bl" />

            <BlClearance :bl="bl" @changed="fetchBl" />

            <BlDocuments :bl="bl" @changed="fetchBl" />

            <div class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(18rem,1fr)]">
                <!-- details -->
                <div class="rounded-[1.5rem] border border-line bg-surface p-6">
                    <h2 class="font-semibold text-fg">Details</h2>
                    <dl class="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div v-for="item in details" :key="item.label">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">{{ item.label }}</dt>
                            <dd class="mt-1 text-sm text-fg">
                                {{ item.value ?? '—' }}
                                <span v-if="item.note" class="ml-1 text-xs text-fg-subtle">({{ item.note }})</span>
                            </dd>
                        </div>
                    </dl>
                    <div v-if="bl.notes" class="mt-6 border-t border-line pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Notes</h3>
                        <p class="mt-1 whitespace-pre-line text-sm text-fg">{{ bl.notes }}</p>
                    </div>
                </div>

                <!-- history -->
                <div class="rounded-[1.5rem] border border-line bg-surface p-6">
                    <h2 class="font-semibold text-fg">History</h2>
                    <ol v-if="bl.status_events?.length" class="mt-4 space-y-4 border-l border-line pl-5">
                        <li v-for="event in bl.status_events" :key="event.id" class="relative">
                            <span class="absolute -left-[1.6rem] top-1 size-2.5 rounded-full bg-primary" />
                            <p class="text-sm font-semibold text-fg">{{ describe(event) }}</p>
                            <p class="text-xs text-fg-subtle">{{ fmtDateTime(event.occurred_at) }}<template v-if="event.recorder"> · {{ event.recorder.name }}</template></p>
                            <p v-if="event.remarks" class="mt-1 text-sm text-fg-muted">{{ event.remarks }}</p>
                        </li>
                    </ol>
                    <p v-else class="mt-4 text-sm text-fg-muted">No history yet.</p>
                </div>
            </div>
        </section>
    </div>
</template>
