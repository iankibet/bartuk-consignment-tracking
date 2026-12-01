<script setup>
import { restrictionOptions } from '@/lib/community';
import { formatDate, shApis, shRepo } from '@iankibetsh/sh-core';
import { ShDialog, ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { PauseCircle } from '@lucide/vue';
import { ref } from 'vue';

definePage({ meta: { title: 'Members' } });

// Members by alias. Real identities stay hidden (D03); "Who is this?" shows the
// account behind an alias and records the lookup in the audit trail.
const status = ref('');
const reload = ref(0);
const filters = [
    { value: '', label: 'Everyone' },
    { value: 'restricted', label: 'Posting paused' },
];
const columns = [
    { name: 'alias', label: 'Member', sortable: false },
    { name: 'restricted_until', label: 'Posting', sortable: false },
    { name: 'hidden_count', label: 'Hidden items', sortable: false },
    { name: 'created_at', label: 'Joined', sortable: false },
];

const pausing = ref(null);
const pauseOpen = ref(false);
const pauseFields = [
    { name: 'days', label: 'Pause for', options: restrictionOptions, required: true },
    { name: 'reason', type: 'textarea', rows: 3, label: 'Reason (they see this)', required: true, placeholder: 'e.g. Repeated off-topic promotion after a warning' },
];
const person = ref(null);
const personOpen = ref(false);
async function reveal(row) {
    try {
        const { data } = await shApis.doPost('admin/community-moderation:reveal', { id: row.id });
        person.value = { alias: row.alias, ...data.person };
        personOpen.value = true;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Could not look that up', 'error');
    }
}

const actions = [
    { label: 'Pause posting', permission: 'community_admin.moderation.restrict', show: (row) => !row.restricted, handler: (row) => { pausing.value = row; pauseOpen.value = true; } },
    { label: 'Resume posting', url: 'admin/community-moderation:lift', confirm: 'Let them post again now?', permission: 'community_admin.moderation.restrict', show: (row) => row.restricted },
    { label: 'Who is this?', permission: 'community_admin.moderation.reveal', handler: reveal },
];
</script>

<template>
    <div>
        <div class="mb-4 inline-flex rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Filter members">
            <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="status === option.value" class="whitespace-nowrap rounded-lg px-3 py-1.5 transition" :class="status === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = option.value">{{ option.label }}</button>
        </div>
        <ShTable
            endpoint="admin/community-moderation:members"
            :columns="columns"
            :actions="actions"
            :params="{ status }"
            :reload="reload"
            search-placeholder="Search by alias"
            empty-message="No members match."
            :cache="false"
        >
            <template #cell-alias="{ value }"><span class="font-medium text-fg">@{{ value }}</span></template>
            <template #cell-restricted_until="{ row }">
                <span v-if="row.restricted" class="block">
                    <span class="inline-flex items-center gap-1 rounded-md bg-amber-500/10 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:text-amber-200"><PauseCircle :size="12" /> Paused until {{ formatDate(row.restricted_until) }}</span>
                    <span v-if="row.restriction_reason" class="mt-1 block max-w-xs text-xs text-fg-muted">{{ row.restriction_reason }}</span>
                </span>
                <span v-else class="text-xs text-fg-subtle">Can post</span>
            </template>
            <template #cell-hidden_count="{ value }"><span class="text-sm" :class="value ? 'font-semibold text-fg' : 'text-fg-subtle'">{{ value }}</span></template>
            <template #cell-created_at="{ value }"><span class="text-xs text-fg-subtle">{{ formatDate(value) }}</span></template>
        </ShTable>

        <ShDialogForm
            v-model:open="pauseOpen"
            :title="`Pause @${pausing?.alias ?? ''}'s posting`"
            :action="`admin/community-moderation:restrict`"
            :fields="pauseFields"
            :current-data="pausing && { id: pausing.id, days: 3 }"
            submit-label="Pause posting"
            success-message="Posting paused"
            @success="reload++"
        />

        <ShDialog v-model:open="personOpen" title="Account behind this alias" size="sm">
            <dl v-if="person" class="space-y-3 text-sm">
                <div><dt class="text-fg-subtle">Alias</dt><dd class="font-medium text-fg">@{{ person.alias }}</dd></div>
                <div><dt class="text-fg-subtle">Name</dt><dd class="font-medium text-fg">{{ person.name }}</dd></div>
                <div><dt class="text-fg-subtle">Email</dt><dd class="font-medium text-fg">{{ person.email }}</dd></div>
            </dl>
            <p class="mt-4 text-xs text-fg-subtle">This lookup is recorded in the audit trail. Members only ever see aliases.</p>
        </ShDialog>
    </div>
</template>
