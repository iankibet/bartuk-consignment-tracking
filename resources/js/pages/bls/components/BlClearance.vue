<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { CircleAlert, CircleCheck, Clock, ListChecks, Pencil, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { withData } from '@/lib/formDefaults';
import CheckboxSelect from '@/components/CheckboxSelect.vue';
import RowActions from '@/components/RowActions.vue';

// Clearance on one BL: required authority releases, charges (KPA and
// others) and issues/holds. Read-only for client logins.
const props = defineProps({ bl: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

const summary = ref(null);
const load = async () => {
    const { data } = await shApis.doPost('ops/clearance:summary', { params: [props.bl.id] });
    summary.value = data;
};
const changed = () => { load(); emit('changed'); };
watch([() => props.bl.bl_category_id, () => props.bl.containers_count], load);

const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const money = (amount, currency) => `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

const KPA_LABELS = { not_assessed: 'Not assessed', assessed: 'Assessed, unpaid', partially_paid: 'Partly paid', paid: 'Paid' };
const KPA_TONES = {
    not_assessed: 'bg-muted text-fg-muted',
    assessed: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    partially_paid: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    paid: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
};

const pickupOptions = computed(() => summary.value?.options.pickups ?? []);
const pickupFields = computed(() => [{
    name: 'pickup_location_id',
    type: 'select',
    label: 'Pickup point',
    required: true,
    options: pickupOptions.value,
    value: summary.value?.pickup_key ?? null,
    helper: 'The pickup point sets the clearance route.',
}]);

const pickupPayload = (data) => {
    const [id, role] = String(data.pickup_location_id ?? '').split(':');
    return { bl_id: props.bl.id, pickup_location_id: id, pickup_role: role };
};

// ── releases ────────────────────────────────────────────────
const releasedCount = computed(() => summary.value?.releases.filter((r) => r.released_at).length ?? 0);
const authorityFields = computed(() => [{
    name: 'authorities',
    component: CheckboxSelect,
    label: 'Authorities that must release this BL',
    value: summary.value?.releases.map((r) => r.authority) ?? [],
    props: { label: 'Authorities that must release this BL', options: summary.value?.options.authorities ?? [] },
    helper: 'Depends on the goods. Removing one deletes what was recorded for it.',
}]);
const recording = ref(null);
const recordOpen = computed({ get: () => recording.value !== null, set: (open) => { if (!open) recording.value = null; } });
const releaseFields = [
    { name: 'released_at', type: 'date', label: 'Released on', helper: 'Clear the date to mark it as not released.' },
    { name: 'reference', label: 'Reference', placeholder: 'e.g. release order number' },
    { name: 'notes', type: 'textarea', rows: 2, label: 'Notes' },
];

// ── charges ─────────────────────────────────────────────────
const chargesTable = ref(null);
const chargeParams = computed(() => ({ bl_id: props.bl.id }));
const chargeColumns = [
    { name: 'authority', label: 'Payable to' },
    { name: 'description', label: 'Charge' },
    { name: 'container_number', label: 'Container' },
    { name: 'amount', label: 'Amount' },
    { name: 'status', label: 'Status' },
    { name: 'paid_at', label: 'Paid on' },
    { name: 'receipt_number', label: 'Receipt' },
];
const payeeLabel = (value) => summary.value?.options.payees.find((p) => p.value === value)?.label ?? value;
// The BL category's presets: picking one fills in payee, name, amount and
// currency (all still editable). A new charge typed here is saved to the
// category, so it's in this list next time.
const templates = computed(() => summary.value?.options.charge_templates ?? []);
const templateOptions = computed(() => [
    ...templates.value.map((t) => ({ id: t.id, name: `${t.name} (${payeeLabel(t.authority)}) · ${money(t.amount, t.currency)}` })),
    { id: '', name: 'New charge…' },
]);
const chargeDraft = ref(null);
const onChargeField = (name, value, data) => {
    if (name !== 'charge_template_id') return;
    const t = templates.value.find((x) => x.id === Number(value));
    chargeDraft.value = t
        ? { ...data, authority: t.authority, description: t.name, amount: t.amount, currency: t.currency }
        : { ...data, charge_template_id: '', description: '', amount: null };
};
const chargeDetailsFields = computed(() => [
    ...(summary.value?.options.category ? [{
        name: 'charge_template_id',
        type: 'select',
        label: `${summary.value.options.category.name} charges`,
        placeholder: 'Pick a charge',
        options: templateOptions.value,
        helper: 'Fills in the details below; you can still change the amount. A new charge is saved to this category for next time.',
    }] : []),
    { name: 'authority', type: 'select', label: 'Payable to', required: true, value: 'kpa', options: summary.value?.options.payees ?? [] },
    { name: 'description', type: 'text', label: 'Charge', required: true, placeholder: 'e.g. Wharfage, port storage, verification' },
    { name: 'amount', mask: 'money', label: 'Amount', required: true },
    { name: 'currency', type: 'select', label: 'Currency', required: true, value: 'KES', options: ['KES', 'USD'] },
    { name: 'container_id', type: 'select', label: 'Container (if charged per container)', placeholder: 'Whole BL', options: summary.value?.options.containers ?? [] },
]);
const paymentFields = [
    { name: 'paid_at', type: 'date', label: 'Paid on', required: true },
    { name: 'receipt_number', label: 'Receipt number (optional)' },
];
const editChargeFields = computed(() => [
    ...chargeDetailsFields.value,
    { name: 'status', type: 'select', label: 'Status', required: true, value: 'assessed', options: [{ value: 'assessed', label: 'Assessed, unpaid' }, { value: 'paid', label: 'Paid' }] },
    { ...paymentFields[0], required: false, helper: 'Required when paid.' },
    paymentFields[1],
]);
const paymentDate = new Intl.DateTimeFormat('en', {
    year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Africa/Nairobi',
});
const todayForPayment = () => {
    const parts = Object.fromEntries(paymentDate.formatToParts(new Date()).map(({ type, value }) => [type, value]));
    return `${parts.year}-${parts.month}-${parts.day}`;
};
const addingCharge = ref(null);
const addChargeOpen = computed({ get: () => addingCharge.value !== null, set: (open) => { if (!open) addingCharge.value = null; } });
const startCharge = (status) => {
    chargeDraft.value = status === 'paid' ? { paid_at: todayForPayment() } : null;
    addingCharge.value = status;
};
const addChargeFields = computed(() => addingCharge.value === 'paid'
    ? [...chargeDetailsFields.value, ...paymentFields]
    : chargeDetailsFields.value);
const addChargeLabel = computed(() => addingCharge.value === 'paid' ? 'Add paid charge' : 'Add charge');
const payingCharge = ref(null);
const paymentOpen = computed({ get: () => payingCharge.value !== null, set: (open) => { if (!open) payingCharge.value = null; } });
const paymentData = computed(() => payingCharge.value && {
    id: payingCharge.value.id,
    paid_at: payingCharge.value.paid_at,
    receipt_number: payingCharge.value.receipt_number,
});
const editingCharge = ref(null);
const chargeOpen = computed({ get: () => editingCharge.value !== null, set: (open) => { if (!open) editingCharge.value = null; } });
const chargeSaved = () => { chargesTable.value?.reload(); changed(); };
const chargeActions = [
    { label: 'Mark paid', kind: 'resolve', handler: (row) => { payingCharge.value = { ...row, paid_at: todayForPayment() }; }, permission: 'clearance.charges', show: (row) => row.status === 'assessed' },
    { label: 'Edit', kind: 'edit', handler: (row) => { editingCharge.value = row; }, permission: 'clearance.charges' },
    { label: 'Remove', kind: 'delete', url: 'ops/clearance:deleteCharge', confirm: 'Remove this charge?', permission: 'clearance.charges' },
];

// ── issues ──────────────────────────────────────────────────
const issuesTable = ref(null);
const showResolved = ref(false);
const issueParams = computed(() => ({ bl_id: props.bl.id, ...(showResolved.value ? {} : { state: 'open' }) }));
const kindLabel = (value) => summary.value?.options.kinds.find((k) => k.value === value)?.label ?? value;
const issueColumns = [
    { name: 'kind', label: 'Type' },
    { name: 'title', label: 'Issue' },
    { name: 'container_number', label: 'Container' },
    { name: 'raised_at', label: 'Raised' },
    { name: 'status', label: 'Status' },
];
const issueFields = computed(() => [
    { name: 'kind', type: 'select', label: 'Type', required: true, value: 'hold', options: summary.value?.options.kinds ?? [] },
    { name: 'title', label: 'What is it?', required: true, placeholder: 'e.g. KEBS inspection hold' },
    { name: 'details', type: 'textarea', rows: 3, label: 'Details' },
    { name: 'container_id', type: 'select', label: 'Container (if only one)', placeholder: 'Whole BL', options: summary.value?.options.containers ?? [] },
]);
const editingIssue = ref(null);
const issueOpen = computed({ get: () => editingIssue.value !== null, set: (open) => { if (!open) editingIssue.value = null; } });
const resolving = ref(null);
const resolveOpen = computed({ get: () => resolving.value !== null, set: (open) => { if (!open) resolving.value = null; } });
const resolveFields = [
    { name: 'resolution', type: 'textarea', rows: 3, label: 'How was it resolved?', required: true },
    { name: 'resolved_at', type: 'date', withTime: true, label: 'Resolved on', helper: 'Leave blank for now.' },
];
const issueSaved = () => { issuesTable.value?.reload(); changed(); };
const issueActions = [
    { label: 'Resolve', kind: 'resolve', handler: (row) => { resolving.value = row; }, permission: 'clearance.issues', show: (row) => row.status === 'open' },
    { label: 'Edit', kind: 'edit', handler: (row) => { editingIssue.value = row; }, permission: 'clearance.issues' },
    { label: 'Reopen', kind: 'reopen', url: 'ops/clearance:reopenIssue', confirm: 'Reopen this issue?', permission: 'clearance.issues', show: (row) => row.status === 'resolved' },
];

const btn = 'inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm font-semibold text-fg-muted hover:text-fg';
</script>

<template>
    <div class="space-y-6">
        <section v-if="summary" class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface px-5 py-4">
            <div>
                <h2 class="font-semibold text-fg">Pickup point</h2>
                <p class="mt-1 text-sm text-fg-muted">
                    {{ summary.pickup_location?.name ?? 'No pickup point selected' }}
                    <template v-if="summary.clearance_route_label"> · {{ summary.clearance_route_label }}</template>
                </p>
            </div>
            <ShDialogForm v-if="can('clearance.releases') && pickupOptions.length"
                title="Choose pickup point" action="ops/clearance:setPickup" :fields="pickupFields"
                :pre-submit="pickupPayload" submit-label="Save pickup" success-message="Pickup point saved"
                :btn-class="btn" @success="changed">
                <template #trigger>{{ summary.pickup_location ? 'Change pickup' : 'Choose pickup' }}</template>
            </ShDialogForm>
            <RouterLink v-else-if="can('clearance.releases') && can('transport_locations.list')" to="/transport/locations"
                class="text-sm font-semibold text-primary-strong hover:underline">Add a port, ICD, or CFS</RouterLink>
        </section>

        <!-- at a glance -->
        <div v-if="summary" class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-line bg-surface px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Released by authorities</p>
                <p class="mt-1 flex items-center gap-2 font-semibold text-fg">
                    <CircleCheck v-if="summary.released_at" :size="18" class="text-emerald-600 dark:text-emerald-400" />
                    <Clock v-else :size="18" class="text-fg-subtle" />
                    <template v-if="summary.released_at">{{ fmt(summary.released_at) }}</template>
                    <template v-else-if="summary.releases.length">{{ releasedCount }} of {{ summary.releases.length }} released</template>
                    <template v-else>No authorities set</template>
                </p>
            </div>
            <div class="rounded-2xl border border-line bg-surface px-5 py-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">KPA charges</p>
                <p class="mt-1 flex flex-wrap items-center gap-2">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="KPA_TONES[summary.kpa_charges_status]">{{ KPA_LABELS[summary.kpa_charges_status] }}</span>
                    <span v-for="(t, cur) in summary.kpa_totals" :key="cur" class="text-sm text-fg-muted">{{ money(t.paid, cur) }} of {{ money(t.assessed, cur) }} paid</span>
                </p>
            </div>
            <div class="rounded-2xl border px-5 py-4" :class="summary.open_holds ? 'border-red-500/40 bg-red-500/5' : 'border-line bg-surface'">
                <p class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Open issues</p>
                <p class="mt-1 flex items-center gap-2 font-semibold" :class="summary.open_holds ? 'text-red-700 dark:text-red-300' : 'text-fg'">
                    <CircleAlert v-if="summary.open_issues" :size="18" />
                    {{ summary.open_issues }} open<template v-if="summary.open_holds"> · {{ summary.open_holds }} hold{{ summary.open_holds > 1 ? 's' : '' }}</template>
                </p>
            </div>
        </div>

        <slot />

        <!-- authority releases -->
        <div class="rounded-[1.5rem] border border-line bg-surface p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-semibold text-fg">Authority releases</h2>
                    <p class="mt-0.5 text-sm text-fg-muted">The BL counts as released once every authority below has released it.</p>
                </div>
                <ShDialogForm
                    v-if="summary && can('clearance.releases')"
                    title="Required authorities"
                    action="ops/clearance:setAuthorities"
                    :fields="authorityFields"
                    :pre-submit="(data) => ({ ...data, bl_id: bl.id, authorities: data.authorities ?? [] })"
                    submit-label="Save"
                    :btn-class="btn"
                    @success="changed"
                >
                    <template #trigger><ListChecks :size="16" /> Choose authorities</template>
                </ShDialogForm>
            </div>
            <ul v-if="summary?.releases.length" class="mt-4 divide-y divide-line rounded-xl border border-line">
                <li v-for="release in summary.releases" :key="release.id" class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <CircleCheck v-if="release.released_at" :size="18" class="shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <Clock v-else :size="18" class="shrink-0 text-fg-subtle" />
                    <span class="min-w-40 font-semibold text-fg">{{ release.authority_label }}</span>
                    <span class="flex-1 text-sm" :class="release.released_at ? 'text-fg' : 'text-fg-muted'">
                        {{ release.released_at ? `Released ${fmt(release.released_at)}` : 'Waiting' }}
                        <span v-if="release.reference" class="text-fg-subtle"> · Ref {{ release.reference }}</span>
                        <span v-if="release.notes" class="block text-fg-muted">{{ release.notes }}</span>
                    </span>
                    <button v-if="can('clearance.releases')" type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-primary-strong hover:bg-primary-soft" @click="recording = release">
                        <Pencil v-if="release.released_at" :size="15" /><CircleCheck v-else :size="15" />
                        {{ release.released_at ? 'Edit' : 'Record release' }}
                    </button>
                </li>
            </ul>
            <p v-else-if="summary" class="mt-4 rounded-xl bg-muted px-4 py-3 text-sm text-fg-muted">No authorities chosen for this BL yet.</p>
        </div>

        <!-- charges -->
        <div class="rounded-[1.5rem] border border-line bg-surface p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="font-semibold text-fg">Charges</h2>
                <div v-if="summary && can('clearance.charges')" class="flex flex-wrap gap-2">
                    <button type="button" :class="btn" @click="startCharge('assessed')"><Plus :size="16" /> Add charge</button>
                    <button type="button" :class="btn" @click="startCharge('paid')"><CircleCheck :size="16" /> Add paid charge</button>
                </div>
            </div>
            <div class="mt-4">
                <ShTable ref="chargesTable" endpoint="ops/clearance:charges" @loaded="load" :params="chargeParams" :columns="chargeColumns" :searchable="false" sort-by="bl_charges.created_at" sort-method="asc" empty-message="No charges recorded yet." :cache="false">
                    <template #actions="{ row }"><RowActions :row="row" :actions="chargeActions" :reload="chargeSaved" /></template>
                    <template #cell-authority="{ row }">{{ payeeLabel(row.authority) }}</template>
                    <template #cell-container_number="{ row }"><span :class="row.container_number ? 'font-mono' : 'text-fg-subtle'">{{ row.container_number ?? 'Whole BL' }}</span></template>
                    <template #cell-amount="{ row }"><span class="whitespace-nowrap">{{ money(row.amount, row.currency) }}</span></template>
                    <template #cell-status="{ row }">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.status === 'paid' ? KPA_TONES.paid : KPA_TONES.assessed">{{ row.status === 'paid' ? 'Paid' : 'Unpaid' }}</span>
                    </template>
                    <template #cell-paid_at="{ row }">{{ fmt(row.paid_at) }}</template>
                </ShTable>
            </div>
        </div>

        <!-- issues and holds -->
        <div class="rounded-[1.5rem] border border-line bg-surface p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    <h2 class="font-semibold text-fg">Issues &amp; holds</h2>
                    <label class="flex items-center gap-2 text-sm text-fg-muted"><input v-model="showResolved" type="checkbox" class="accent-[var(--color-primary)]"> Show resolved</label>
                </div>
                <ShDialogForm
                    v-if="summary && can('clearance.issues')"
                    title="Raise an issue or hold"
                    action="ops/clearance:saveIssue"
                    :fields="issueFields"
                    :pre-submit="(data) => ({ ...data, bl_id: bl.id })"
                    submit-label="Raise"
                    success-message="Issue raised"
                    :btn-class="btn"
                    @success="issueSaved"
                >
                    <template #trigger><Plus :size="16" /> Raise issue</template>
                </ShDialogForm>
            </div>
            <div class="mt-4">
                <ShTable ref="issuesTable" endpoint="ops/clearance:issues" @loaded="load" :params="issueParams" :columns="issueColumns" :searchable="false" sort-by="issues.raised_at" sort-method="desc" :empty-message="showResolved ? 'No issues on this BL.' : 'No open issues.'" :cache="false">
                    <template #actions="{ row }"><RowActions :row="row" :actions="issueActions" :reload="issueSaved" /></template>
                    <template #cell-kind="{ row }">
                        <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.kind === 'hold' ? 'bg-red-500/10 text-red-700 dark:text-red-300' : 'bg-muted text-fg-muted'">{{ kindLabel(row.kind) }}</span>
                    </template>
                    <template #cell-title="{ row }">
                        <p class="font-semibold text-fg">{{ row.title }}</p>
                        <p v-if="row.details" class="text-sm text-fg-muted">{{ row.details }}</p>
                        <p v-if="row.resolution" class="mt-1 text-sm text-emerald-700 dark:text-emerald-300">Resolved: {{ row.resolution }}</p>
                    </template>
                    <template #cell-container_number="{ row }"><span :class="row.container_number ? 'font-mono' : 'text-fg-subtle'">{{ row.container_number ?? 'Whole BL' }}</span></template>
                    <template #cell-raised_at="{ row }"><span class="whitespace-nowrap">{{ fmt(row.raised_at) }}</span><span v-if="row.raised_by_name" class="block text-xs text-fg-subtle">{{ row.raised_by_name }}</span></template>
                    <template #cell-status="{ row }">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.status === 'open' ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : KPA_TONES.paid">{{ row.status === 'open' ? 'Open' : 'Resolved' }}</span>
                    </template>
                </ShTable>
            </div>
        </div>

        <ShDialogForm v-model:open="recordOpen" :title="`${recording?.authority_label ?? ''} release`" action="ops/clearance:recordRelease" :fields="releaseFields" :current-data="recording" submit-label="Save" success-message="Release saved" @success="changed" />
        <ShDialogForm
            v-model:open="addChargeOpen" :title="addChargeLabel" action="ops/clearance:saveCharge"
            :fields="withData(addChargeFields, chargeDraft)" :current-data="chargeDraft ?? undefined"
            :pre-submit="(data) => ({ ...data, bl_id: bl.id, status: addingCharge })"
            :submit-label="addChargeLabel" success-message="Charge added"
            @field-changed="onChargeField" @success="chargeSaved"
        />
        <ShDialogForm v-model:open="paymentOpen" :title="`Mark paid: ${payingCharge?.description ?? ''}`" action="ops/clearance:markChargePaid"
            :fields="paymentFields" :current-data="paymentData" submit-label="Mark paid" success-message="Payment recorded" @success="chargeSaved" />
        <ShDialogForm v-model:open="chargeOpen" title="Edit charge" action="ops/clearance:saveCharge" :fields="withData(editChargeFields, editingCharge)" :current-data="editingCharge" submit-label="Save changes" success-message="Charge updated" @success="chargeSaved" />
        <ShDialogForm v-model:open="issueOpen" title="Edit issue" action="ops/clearance:saveIssue" :fields="withData(issueFields, editingIssue)" :current-data="editingIssue" submit-label="Save changes" success-message="Issue updated" @success="issueSaved" />
        <ShDialogForm v-model:open="resolveOpen" :title="`Resolve: ${resolving?.title ?? ''}`" action="ops/clearance:resolveIssue" :fields="resolveFields" :current-data="resolving && { id: resolving.id }" submit-label="Mark resolved" success-message="Resolved" @success="issueSaved" />
    </div>
</template>
