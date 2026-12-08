<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialogForm } from '@iankibetsh/sh-tailwind';
import { CircleCheck, CircleDashed, CircleAlert, Download, FileText, Inbox, Send, Trash2, Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

// Documents on one BL: the checklist from its category, uploads, and requests
// to the client. Client logins upload only against an open request.
const props = defineProps({ bl: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

const summary = ref(null);
const load = async () => {
    const { data } = await shApis.doPost('ops/documents:summary', { params: [props.bl.id] });
    summary.value = data;
};
watch([() => props.bl.bl_category_id, () => props.bl.containers_count], load, { immediate: true });
const changed = () => { load(); emit('changed'); };

const openRequests = computed(() => summary.value?.requests.filter((r) => r.status === 'open') ?? []);
const fmtDate = (d) => (d ? new Date(d).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const fmtSize = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

const download = async (doc) => {
    try {
        const { data } = await shApis.doPost('ops/documents:download', { params: [doc.id] });
        window.location.assign(data.url);
    } catch {
        shRepo.showToast('Could not get the download link', 'error');
    }
};

const fileField = computed(() => ({
    name: 'file',
    type: 'file',
    label: 'File',
    required: true,
    accept: summary.value?.options.accept,
    helper: `PDF, image, Word or Excel, up to ${summary.value?.options.max_mb ?? 20} MB.`,
}));
const typeOptions = computed(() => [...(summary.value?.options.types ?? []), { id: '', name: 'New document type…' }]);

// ── staff upload ────────────────────────────────────────────
const uploadPreset = ref(null); // { document_type_id } when opened from a checklist line
const uploadOpen = computed({ get: () => uploadPreset.value !== null, set: (open) => { if (!open) uploadPreset.value = null; } });
const uploadFields = computed(() => [
    ...(summary.value?.category ? [{ name: 'document_type_id', type: 'select', label: 'Document', placeholder: 'Pick a document', options: typeOptions.value }] : []),
    {
        name: 'type_name',
        label: summary.value?.category ? 'New document type' : 'Document',
        placeholder: 'e.g. Mill test certificate',
        helper: summary.value?.category ? `Only when it's not in the list. It's added to the ${summary.value.category.name} list for next time.` : null,
    },
    fileField.value,
    { name: 'container_id', type: 'select', label: 'Container (if for one)', placeholder: 'Whole BL', options: summary.value?.options.containers ?? [] },
    { name: 'notes', type: 'textarea', rows: 2, label: 'Notes' },
]);

// ── request from the client ─────────────────────────────────
const requestPreset = ref(null);
const requestOpen = computed({ get: () => requestPreset.value !== null, set: (open) => { if (!open) requestPreset.value = null; } });
const requestFields = computed(() => [
    ...(summary.value?.category ? [{ name: 'document_type_id', type: 'select', label: 'Document', placeholder: 'Pick a document', options: typeOptions.value }] : []),
    { name: 'type_name', label: summary.value?.category ? 'Or another document' : 'Document', placeholder: 'e.g. Signed commercial invoice' },
    { name: 'message', type: 'textarea', rows: 3, label: 'Message to the client', placeholder: 'Optional. Included in the email.' },
]);

// ── client upload against a request ─────────────────────────
const responding = ref(null);
const respondOpen = computed({ get: () => responding.value !== null, set: (open) => { if (!open) responding.value = null; } });
const respondFields = computed(() => [fileField.value, { name: 'notes', type: 'textarea', rows: 2, label: 'Notes', placeholder: 'Optional' }]);

const btn = 'inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm font-semibold text-fg-muted hover:text-fg';
</script>

<template>
    <div class="rounded-[1.5rem] border border-line bg-surface p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="flex flex-wrap items-center gap-2 font-semibold text-fg">
                    Documents
                    <span v-if="summary?.required_total" class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                        :class="summary.required_present === summary.required_total ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/10 text-amber-700 dark:text-amber-300'">
                        {{ summary.required_present }} of {{ summary.required_total }} required
                    </span>
                </h2>
                <p v-if="summary && !summary.category" class="mt-0.5 text-sm text-fg-muted">Give this BL a category to get its document checklist.</p>
                <p v-else-if="summary?.missing.length" class="mt-0.5 text-sm text-fg-muted">Missing: {{ summary.missing.join(', ') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button v-if="can('documents.request')" type="button" :class="btn" @click="requestPreset = {}"><Send :size="16" /> Request from client</button>
                <button v-if="can('documents.upload')" type="button" :class="btn" @click="uploadPreset = {}"><Upload :size="16" /> Upload</button>
            </div>
        </div>

        <!-- open requests: clients answer them, staff can cancel -->
        <ul v-if="openRequests.length" class="mt-4 space-y-2">
            <li v-for="req in openRequests" :key="req.id" class="flex flex-wrap items-center gap-3 rounded-xl border border-amber-500/30 bg-amber-500/5 px-4 py-3">
                <Inbox :size="18" class="shrink-0 text-amber-700 dark:text-amber-300" />
                <div class="min-w-0 flex-1 text-sm">
                    <p class="font-semibold text-fg">{{ can('documents.respond') ? 'Please upload' : 'Requested from client' }}: {{ req.type_name }}</p>
                    <p v-if="req.message" class="text-fg-muted">{{ req.message }}</p>
                    <p class="text-fg-subtle">Asked {{ fmtDate(req.created_at) }}<template v-if="req.requester"> by {{ req.requester.name }}</template></p>
                </div>
                <button v-if="can('documents.respond')" type="button" class="inline-flex items-center gap-2 rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover" @click="responding = req">
                    <Upload :size="16" /> Upload
                </button>
                <ShConfirmAction v-if="can('documents.request')" url="ops/documents:cancelRequest" :data="{ id: req.id }" title="Cancel this request?" message="The client will no longer be able to upload against it."
                    btn-class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-fg-muted hover:bg-muted" @success="changed">Cancel</ShConfirmAction>
            </li>
        </ul>

        <!-- checklist -->
        <div v-if="!summary" class="mt-4 h-24 animate-pulse rounded-xl bg-muted" />
        <ul v-else-if="summary.checklist.length" class="mt-4 divide-y divide-line rounded-xl border border-line">
            <li v-for="line in summary.checklist" :key="line.type_id ?? line.name" class="px-4 py-3">
                <div class="flex flex-wrap items-center gap-3">
                    <CircleCheck v-if="line.documents.length" :size="18" class="shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <CircleAlert v-else-if="line.required" :size="18" class="shrink-0 text-amber-600 dark:text-amber-400" />
                    <CircleDashed v-else :size="18" class="shrink-0 text-fg-subtle" />
                    <span class="font-semibold text-fg">{{ line.name }}</span>
                    <span v-if="!line.required" class="text-xs text-fg-subtle">optional</span>
                    <span v-if="!line.documents.length" class="text-sm" :class="line.required ? 'text-amber-700 dark:text-amber-300' : 'text-fg-subtle'">
                        {{ line.open_request ? (can('documents.respond') ? 'Requested from you' : 'Requested from client') : line.required ? 'Missing' : 'None yet' }}
                    </span>
                    <span class="flex-1" />
                    <button v-if="can('documents.request') && !line.documents.length && !line.open_request && line.type_id" type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-primary-strong hover:bg-primary-soft" @click="requestPreset = { document_type_id: line.type_id }"><Send :size="15" /> Request</button>
                    <button v-if="can('documents.upload') && line.type_id" type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-primary-strong hover:bg-primary-soft" @click="uploadPreset = { document_type_id: line.type_id }"><Upload :size="15" /> Upload</button>
                </div>
                <ul v-if="line.documents.length" class="mt-2 space-y-1.5 pl-8">
                    <li v-for="doc in line.documents" :key="doc.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                        <FileText :size="15" class="shrink-0 text-fg-subtle" />
                        <button type="button" class="font-medium text-fg hover:text-primary-strong hover:underline" @click="download(doc)">{{ doc.original_name }}</button>
                        <span class="text-fg-subtle">{{ fmtSize(doc.size) }} · {{ fmtDate(doc.created_at) }}<template v-if="doc.uploader"> · {{ doc.uploader.name }}{{ doc.uploader.role === 'client' ? ' (client)' : '' }}</template><template v-if="doc.container"> · {{ doc.container.container_number }}</template></span>
                        <span class="flex-1" />
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 font-semibold text-primary-strong hover:bg-primary-soft" @click="download(doc)"><Download :size="15" /> Download</button>
                        <ShConfirmAction v-if="can('documents.delete')" url="ops/documents:destroy" :data="{ id: doc.id }" title="Delete this file?" :message="doc.original_name"
                            btn-class="inline-flex items-center gap-1 rounded-lg px-2 py-1 font-semibold text-red-700 hover:bg-red-500/10 dark:text-red-300" @success="changed"><Trash2 :size="15" /> Delete</ShConfirmAction>
                        <p v-if="doc.notes" class="basis-full text-fg-muted">{{ doc.notes }}</p>
                    </li>
                </ul>
            </li>
        </ul>
        <p v-else class="mt-4 rounded-xl bg-muted px-4 py-3 text-sm text-fg-muted">No documents yet.</p>

        <ShDialogForm v-model:open="uploadOpen" title="Upload document" action="ops/documents:upload" :fields="uploadFields" :current-data="uploadPreset ?? undefined"
            :pre-submit="(data) => ({ ...data, bl_id: bl.id })" submit-label="Upload" success-message="Uploaded" @success="changed" />
        <ShDialogForm v-model:open="requestOpen" title="Request a document from the client" action="ops/documents:requestDocument" :fields="requestFields" :current-data="requestPreset ?? undefined"
            :pre-submit="(data) => ({ ...data, bl_id: bl.id })" submit-label="Send request" @success="changed" />
        <ShDialogForm v-model:open="respondOpen" :title="`Upload: ${responding?.type_name ?? ''}`" action="ops/documents:respond" :fields="respondFields"
            :pre-submit="(data) => ({ ...data, document_request_id: responding.id })" submit-label="Send document" @success="changed" />
    </div>
</template>
