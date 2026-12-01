<script setup>
import { timeAgo } from '@/lib/community';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { EyeOff, Flag } from '@lucide/vue';
import { ref } from 'vue';

// Reports waiting for a moderator, across the spaces the viewer moderates
// (every space for staff). Used by /community/moderation and the admin
// Moderation page. Cells holding member text use slots, never v-html.
const props = defineProps({
    // Where "Open" goes for a post id (member area vs admin area both use the member post page).
    postLink: { type: String, default: '/community/posts/{post_id}' },
});
// Tell the layout to refresh its "Reports" count whenever the queue reloads.
const changed = () => window.dispatchEvent(new Event('community:reports-changed'));

const status = ref('open');
const filters = [
    { value: 'open', label: 'Waiting' },
    { value: 'resolved', label: 'Handled' },
];
const kinds = { post: 'Post', answer: 'Answer or reply', comment: 'Comment' };
const columns = [
    { name: 'item', label: 'Reported', sortable: false },
    { name: 'reason_label', label: 'Reason', sortable: false },
    { name: 'space_name', label: 'Space', sortable: false },
    { name: 'created_at', label: 'When', sortable: false },
];
const actions = [
    { label: 'Open', link: props.postLink },
    { label: 'Hide it', url: 'community/moderation:resolve', data: { resolution: 'hidden' }, confirm: 'Hide this from members and close its reports? The author is told.', show: (row) => row.status === 'open' && row.item && !row.item.hidden && !row.item.deleted },
    { label: 'Keep hidden', url: 'community/moderation:resolve', data: { resolution: 'hidden' }, show: (row) => row.status === 'open' && row.item?.hidden },
    { label: 'Dismiss', url: 'community/moderation:resolve', data: { resolution: 'dismissed' }, confirm: 'Dismiss these reports? Anything hidden automatically comes back.', show: (row) => row.status === 'open' },
];
</script>

<template>
    <div>
        <div class="mb-4 inline-flex rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Filter reports">
            <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="status === option.value" class="whitespace-nowrap rounded-lg px-3 py-1.5 transition" :class="status === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = option.value">{{ option.label }}</button>
        </div>
        <ShTable
            endpoint="community/moderation:queue"
            :columns="columns"
            :actions="actions"
            :params="{ status }"
            search-placeholder="Search notes, titles or spaces"
            :empty-message="status === 'open' ? 'Nothing waiting. The community is in good shape.' : 'No handled reports yet.'"
            :cache="false"
            @loaded="changed"
        >
            <template #cell-item="{ row }">
                <div class="max-w-md">
                    <p class="flex flex-wrap items-center gap-1.5 text-xs text-fg-subtle">
                        <span class="font-semibold text-fg-muted">{{ kinds[row.reportable_type] }}</span>
                        <span v-if="row.item">by @{{ row.item.author }}</span>
                        <span v-if="row.item?.hidden" class="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 font-semibold text-amber-800 dark:text-amber-200"><EyeOff :size="11" /> Hidden</span>
                        <span v-if="row.item?.deleted" class="rounded bg-muted px-1.5 font-semibold">Deleted</span>
                        <span v-if="row.status === 'open' && row.item?.reports > 1" class="inline-flex items-center gap-1 font-semibold text-red-600 dark:text-red-400"><Flag :size="11" /> {{ row.item.reports }} reports</span>
                    </p>
                    <p class="mt-1 line-clamp-2 text-sm text-fg">{{ row.item?.excerpt ?? 'This item no longer exists.' }}</p>
                    <p v-if="row.post_title && row.reportable_type !== 'post'" class="mt-0.5 truncate text-xs text-fg-subtle">on “{{ row.post_title }}”</p>
                </div>
            </template>
            <template #cell-reason_label="{ row }">
                <span class="block text-sm text-fg">{{ row.reason_label }}</span>
                <span v-if="row.note" class="mt-0.5 block max-w-xs whitespace-pre-line text-xs text-fg-muted">“{{ row.note }}”</span>
                <span class="mt-0.5 block text-xs text-fg-subtle">from @{{ row.reporter }}</span>
                <span v-if="row.resolution" class="mt-1 inline-block rounded-md bg-muted px-1.5 py-0.5 text-xs font-semibold text-fg-muted">{{ row.resolution === 'hidden' ? 'Hidden' : 'Dismissed' }}</span>
            </template>
            <template #cell-space_name="{ value }"><span class="text-sm text-fg-muted">{{ value }}</span></template>
            <template #cell-created_at="{ value }"><span class="whitespace-nowrap text-xs text-fg-subtle" :title="new Date(value).toLocaleString()">{{ timeAgo(value) }}</span></template>
        </ShTable>
    </div>
</template>
