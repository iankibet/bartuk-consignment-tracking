<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialog, ShTable } from '@iankibetsh/sh-tailwind';
import { Eye, LoaderCircle, Mail, Newspaper } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import RowActions from '@/components/RowActions.vue';

// The BL's daily status email, kept small: a pill in the BL header that opens
// a dialog with the on/off switch, recipients, preview, send now and past
// reports. Off by default; clients only see the pill when it's on.
const props = defineProps({ bl: { type: Object, required: true } });

const userStore = useUserStore();
const canManage = computed(() => userStore.isAllowedTo('daily_reports.send'));

const summary = ref(null);
const load = async () => {
    const { data } = await shApis.doPost('ops/daily-reports:summary', { params: [props.bl.id] });
    summary.value = data;
};
onMounted(load);

const open = ref(false);
const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : '');
const fmtLong = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const fmtTime = (d) => (d ? new Date(d).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '');

const pillLabel = computed(() => {
    if (!summary.value) return 'Daily report';
    if (!summary.value.enabled) return 'Daily report: off';
    return summary.value.last_sent_at ? `Daily report: on · sent ${fmt(summary.value.last_sent_at)}` : 'Daily report: on';
});

const saving = ref(false);
const toggle = async () => {
    saving.value = true;
    try {
        const { data } = await shApis.doPost('ops/daily-reports:setEnabled', { params: [props.bl.id], enabled: !summary.value.enabled });
        summary.value = { ...summary.value, enabled: data.enabled };
        shRepo.showToast(data.message, 'success');
    } catch {
        shRepo.showToast('Could not change the setting', 'error');
    } finally {
        saving.value = false;
    }
};

// past reports
const table = ref(null);
const params = computed(() => ({ bl_id: props.bl.id }));
const columns = [
    { name: 'report_date', label: 'Date' },
    { name: 'status', label: 'Status' },
    { name: 'sent_by_name', label: 'Sent by', sortable: false },
];
const STATUS = {
    sent: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    skipped: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    failed: 'bg-red-500/10 text-red-700 dark:text-red-300',
};

// the email itself, isolated in a sandboxed frame
const viewer = ref(null);
const viewerOpen = computed({ get: () => viewer.value !== null, set: (o) => { if (!o) viewer.value = null; } });
const openReport = async (row) => {
    viewer.value = { title: `Report of ${fmtLong(row.report_date)}`, html: null };
    const { data } = await shApis.doPost('ops/daily-reports:show', { params: [row.id] });
    viewer.value = { ...viewer.value, html: data.html };
};
const openPreview = async () => {
    viewer.value = { title: "Preview of today's report", html: null };
    try {
        const { data } = await shApis.doPost('ops/daily-reports:preview', { params: [props.bl.id] });
        viewer.value = { ...viewer.value, html: data.html };
    } catch {
        viewer.value = null;
        shRepo.showToast('Could not build the preview', 'error');
    }
};
const sent = () => { table.value?.reload(); load(); };
</script>

<template>
    <template v-if="summary && (summary.enabled || canManage)">
        <button type="button"
            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold transition"
            :class="summary.enabled ? 'border-primary/30 bg-primary-soft text-primary-strong hover:border-primary/60' : 'border-line text-fg-muted hover:text-fg'"
            @click="open = true">
            <Newspaper :size="13" /> {{ pillLabel }}
        </button>

        <ShDialog v-model:open="open" title="Daily status report" size="lg">
            <div class="space-y-5">
                <!-- on/off -->
                <div class="flex items-start justify-between gap-4 rounded-xl border border-line p-4">
                    <div class="text-sm">
                        <p class="font-semibold text-fg">{{ summary.enabled ? 'On for this BL' : 'Off for this BL' }}</p>
                        <p class="mt-0.5 text-fg-muted">
                            A status email to the client every morning at {{ summary.send_time }} while the BL is open:
                            arrival, container dates, charge start dates, releases, KPA status, containers ready for loading and what changed.
                        </p>
                        <p v-if="summary.enabled && !summary.schedule_on" class="mt-1 text-amber-700 dark:text-amber-300">Daily sending is paused for everyone in Settings › Core › Daily report.</p>
                    </div>
                    <button v-if="canManage" type="button" role="switch" :aria-checked="summary.enabled" :disabled="saving"
                        class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full transition" :class="summary.enabled ? 'bg-primary' : 'bg-muted ring-1 ring-line'" @click="toggle">
                        <span class="absolute top-0.5 size-5 rounded-full bg-surface shadow transition-all" :class="summary.enabled ? 'left-[1.375rem]' : 'left-0.5'" />
                        <span class="sr-only">Daily report for this BL</span>
                    </button>
                </div>

                <!-- recipients + actions -->
                <div v-if="canManage" class="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p class="text-fg-muted">Goes to <span class="font-medium text-fg">{{ summary.recipients.join(', ') || 'nobody yet (add report emails on the client)' }}</span></p>
                    <div class="flex gap-2">
                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-3 py-1.5 font-semibold text-fg-muted hover:text-fg" @click="openPreview"><Eye :size="15" /> Preview</button>
                        <ShConfirmAction url="ops/daily-reports:sendNow" :data="{ params: [bl.id] }" title="Send today's report now?" message="It goes to the client's report addresses, even if the daily report is off."
                            btn-class="inline-flex items-center gap-1.5 rounded-lg border border-line px-3 py-1.5 font-semibold text-fg-muted hover:text-fg" @success="sent">
                            <Mail :size="15" /> Send now
                        </ShConfirmAction>
                    </div>
                </div>

                <!-- past reports -->
                <div>
                    <h3 class="mb-2 text-sm font-semibold text-fg">Sent reports</h3>
                    <ShTable ref="table" endpoint="ops/daily-reports:list" :params="params" :columns="columns" :searchable="false"
                        sort-by="daily_reports.created_at" sort-method="desc" empty-message="No reports yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="[{ label: 'View', kind: 'view', handler: openReport }]" :reload="() => table?.reload()" /></template>
                        <template #cell-report_date="{ row }">
                            <p class="whitespace-nowrap text-fg">{{ fmtLong(row.report_date) }}</p>
                            <p v-if="row.sent_at" class="text-xs text-fg-subtle">at {{ fmtTime(row.sent_at) }} to {{ (row.sent_to ?? []).join(', ') }}</p>
                        </template>
                        <template #cell-status="{ row }">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize" :class="STATUS[row.status]" :title="row.error ?? ''">{{ row.status }}</span>
                        </template>
                        <template #cell-sent_by_name="{ row }"><span class="text-sm text-fg-muted">{{ row.sent_by_name ?? 'Daily schedule' }}</span></template>
                    </ShTable>
                </div>
            </div>
        </ShDialog>

        <ShDialog v-model:open="viewerOpen" :title="viewer?.title" size="xl">
            <div v-if="!viewer?.html" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="24" class="animate-spin" /></div>
            <iframe v-else :srcdoc="viewer.html" sandbox="" title="Report" class="h-[70vh] w-full rounded-xl border border-line bg-white" />
        </ShDialog>
    </template>
</template>
