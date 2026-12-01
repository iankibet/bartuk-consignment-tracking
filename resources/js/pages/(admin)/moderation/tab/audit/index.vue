<script setup>
import { formatDate } from '@iankibetsh/sh-core';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { ref } from 'vue';

definePage({ meta: { title: 'Audit trail' } });

// Every moderator decision, newest first. Actors are staff-visible by name;
// the member it concerned is shown by alias.
const actionLabels = {
    hidden: 'Hid content',
    restored: 'Restored content',
    reports_dismissed: 'Dismissed reports',
    restricted: 'Paused posting',
    restriction_lifted: 'Resumed posting',
    identity_revealed: 'Looked up real account',
};
const kind = ref('');
const filters = [{ value: '', label: 'All' }, ...Object.entries(actionLabels).map(([value, label]) => ({ value, label }))];
const columns = [
    { name: 'action', label: 'What', sortable: false },
    { name: 'actor_name', label: 'Who', sortable: false },
    { name: 'subject', label: 'Member', sortable: false },
    { name: 'reason', label: 'Reason', sortable: false },
    { name: 'created_at', label: 'When', sortable: false },
];
</script>

<template>
    <div>
        <label class="mb-4 flex max-w-xs items-center gap-2 text-sm text-fg-muted">
            Show
            <select v-model="kind" class="block w-full appearance-none rounded-xl border border-line-strong bg-surface px-3 py-2 text-sm text-fg">
                <option v-for="option in filters" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
        </label>
        <ShTable
            endpoint="admin/community-moderation:audit"
            :columns="columns"
            :params="{ kind }"
            search-placeholder="Search moderator, reason or space"
            empty-message="No moderation yet."
            :cache="false"
        >
            <template #cell-action="{ row }">
                <span class="block font-medium text-fg">{{ actionLabels[row.action] ?? row.action }}</span>
                <span class="block text-xs text-fg-subtle"><span class="capitalize">{{ row.target_type }}</span><template v-if="row.space_name"> in {{ row.space_name }}</template><template v-if="row.meta?.days"> · {{ row.meta.days }} days</template></span>
            </template>
            <template #cell-actor_name="{ value }"><span class="text-sm" :class="value ? 'text-fg' : 'italic text-fg-subtle'">{{ value ?? 'Automatic' }}</span></template>
            <template #cell-subject="{ value }"><span class="text-sm text-fg-muted">{{ value ? `@${value}` : '—' }}</span></template>
            <template #cell-reason="{ value }"><span class="block max-w-xs text-xs text-fg-muted">{{ value ?? '' }}</span></template>
            <template #cell-created_at="{ value }"><span class="whitespace-nowrap text-xs text-fg-subtle">{{ formatDate(value) }}</span></template>
        </ShTable>
    </div>
</template>
