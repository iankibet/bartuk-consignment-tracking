<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialog, ShTable } from '@iankibetsh/sh-tailwind';
import { Eye, LoaderCircle, Mail } from '@lucide/vue';
import { computed, ref } from 'vue';

// The daily status emails for one BL: past reports (clients see the ones
// sent to them), a live preview and "send now" for staff.
const props = defineProps({ bl: { type: Object, required: true } });

const userStore = useUserStore();
const canSend = computed(() => userStore.isAllowedTo('daily_reports.send'));

const table = ref(null);
const params = computed(() => ({ bl_id: props.bl.id }));
const columns = [
    { name: 'report_date', label: 'Date' },
    { name: 'status', label: 'Status' },
    { name: 'sent_to', label: 'Sent to', sortable: false },
    { name: 'sent_by_name', label: 'Sent by', sortable: false },
];
const fmt = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const fmtTime = (d) => (d ? new Date(d).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '');
const STATUS = {
    sent: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    skipped: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    failed: 'bg-red-500/10 text-red-700 dark:text-red-300',
};

// report viewer: the email's own HTML, isolated in a sandboxed frame
const viewer = ref(null); // { title, html, recipients? }
const viewerOpen = computed({ get: () => viewer.value !== null, set: (o) => { if (!o) viewer.value = null; } });
const openReport = async (row) => {
    viewer.value = { title: `Report of ${fmt(row.report_date)}`, html: null };
    const { data } = await shApis.doPost('ops/daily-reports:show', { params: [row.id] });
    viewer.value = { ...viewer.value, html: data.html };
};
const openPreview = async () => {
    viewer.value = { title: "Preview of today's report", html: null };
    try {
        const { data } = await shApis.doPost('ops/daily-reports:preview', { params: [props.bl.id] });
        viewer.value = { ...viewer.value, html: data.html, recipients: data.recipients };
    } catch {
        viewer.value = null;
        shRepo.showToast('Could not build the preview', 'error');
    }
};
const actions = [{ label: 'View', handler: openReport, show: (row) => row.status !== 'skipped' || canSend.value }];
</script>

<template>
    <div class="rounded-[1.5rem] border border-line bg-surface p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-semibold text-fg">Daily reports</h2>
                <p class="mt-0.5 text-sm text-fg-muted">The status email sent to the client every morning while the BL is open.</p>
            </div>
            <div v-if="canSend" class="flex flex-wrap gap-2">
                <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm font-semibold text-fg-muted hover:text-fg" @click="openPreview"><Eye :size="16" /> Preview</button>
                <ShConfirmAction :url="`ops/daily-reports:sendNow`" :data="{ params: [bl.id] }" title="Send today's report now?" message="It goes to the client's report addresses."
                    btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover" @success="table?.reload()">
                    <Mail :size="16" /> Send now
                </ShConfirmAction>
            </div>
        </div>
        <div class="mt-4">
            <ShTable ref="table" endpoint="ops/daily-reports:list" :params="params" :columns="columns" :actions="actions" :searchable="false" sort-by="daily_reports.created_at" sort-method="desc" empty-message="No reports sent yet." :cache="false">
                <template #cell-report_date="{ row }">
                    <p class="whitespace-nowrap font-medium text-fg">{{ fmt(row.report_date) }}</p>
                    <p v-if="row.sent_at" class="text-xs text-fg-subtle">at {{ fmtTime(row.sent_at) }}</p>
                </template>
                <template #cell-status="{ row }">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize" :class="STATUS[row.status]" :title="row.error ?? ''">{{ row.status }}</span>
                </template>
                <template #cell-sent_to="{ row }"><span class="text-sm text-fg-muted">{{ (row.sent_to ?? []).join(', ') || '—' }}</span></template>
                <template #cell-sent_by_name="{ row }"><span class="text-sm text-fg-muted">{{ row.sent_by_name ?? 'Daily schedule' }}</span></template>
            </ShTable>
        </div>

        <ShDialog v-model:open="viewerOpen" :title="viewer?.title" size="xl">
            <p v-if="viewer?.recipients" class="mb-3 text-sm text-fg-muted">Would go to: <span class="font-medium text-fg">{{ viewer.recipients.join(', ') || 'nobody (add report emails on the client)' }}</span></p>
            <div v-if="!viewer?.html" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="24" class="animate-spin" /></div>
            <iframe v-else :srcdoc="viewer.html" sandbox="" title="Report" class="h-[70vh] w-full rounded-xl border border-line bg-white" />
        </ShDialog>
    </div>
</template>
