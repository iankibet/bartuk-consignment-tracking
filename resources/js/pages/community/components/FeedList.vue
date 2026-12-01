<script setup>
import { postTypes } from '@/lib/community';
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { LoaderCircle, Search, SearchX, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PostCard from './PostCard.vue';

// Paginated card feed for all joined spaces, one space (by slug), or the reader's saved posts.
const props = defineProps({
    space: { type: String, default: null },
    saved: { type: Boolean, default: false },
    emptyTitle: { type: String, default: 'Nothing here yet' },
    emptyText: { type: String, default: 'Be the first to start a conversation.' },
});

const filters = [
    { value: 'recent', label: props.saved ? 'Recently saved' : 'Recent' },
    { value: 'top', label: 'Most helpful' },
    { value: 'unanswered', label: 'Unanswered' },
];
const filter = ref('recent');
const type = ref('');
const tag = ref(null);
const q = ref('');
const term = ref('');
const posts = ref([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const loaded = ref(false);

let searchTimer;
watch(q, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { term.value = value.trim(); }, 300);
});

async function load(reset = true) {
    loading.value = true;
    const next = reset ? 1 : page.value + 1;
    try {
        const { data } = await shApis.doPost('community/feed:list', {
            params: [props.space],
            saved: props.saved ? 1 : undefined, filter: filter.value, type: type.value || undefined, tag: tag.value?.slug, q: term.value || undefined, page: next,
        });
        posts.value = reset ? data.data : [...posts.value, ...data.data];
        page.value = data.current_page;
        lastPage.value = data.last_page;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to load posts', 'error');
    } finally {
        loading.value = false;
        loaded.value = true;
    }
}
watch([filter, type, tag, term, () => props.space], () => load(true), { immediate: true });

const filtering = computed(() => Boolean(type.value || tag.value || term.value));
const clearFilters = () => { type.value = ''; tag.value = null; q.value = ''; term.value = ''; };
defineExpose({ reload: () => load(true) });
</script>

<template>
    <div>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="inline-flex self-start rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Sort posts">
                <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="filter === option.value" class="whitespace-nowrap rounded-lg px-3 py-1.5 transition" :class="filter === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="filter = option.value">{{ option.label }}</button>
            </div>
            <label class="relative block w-full lg:max-w-xs">
                <span class="sr-only">Search posts</span>
                <Search :size="16" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-fg-subtle" />
                <input v-model="q" type="search" placeholder="Search posts" class="w-full rounded-xl border border-line bg-surface py-2 pl-10 pr-3 text-sm text-fg placeholder:text-fg-subtle focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
            </label>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Filter by type">
            <button type="button" class="rounded-full border px-3 py-1 text-xs font-semibold transition" :class="!type ? 'border-primary bg-primary-soft text-primary-strong' : 'border-line text-fg-muted hover:text-fg'" :aria-pressed="!type" @click="type = ''">All</button>
            <button v-for="(meta, key) in postTypes" :key="key" type="button" class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-semibold transition" :class="type === key ? 'border-primary bg-primary-soft text-primary-strong' : 'border-line text-fg-muted hover:text-fg'" :aria-pressed="type === key" @click="type = type === key ? '' : key">
                <component :is="meta.icon" :size="12" /> {{ meta.label }}
            </button>
            <button v-if="tag" type="button" class="inline-flex items-center gap-1 rounded-full bg-fg px-3 py-1 text-xs font-semibold text-canvas" @click="tag = null">#{{ tag.name }} <X :size="12" /><span class="sr-only">Remove tag filter</span></button>
        </div>

        <div v-if="!loaded" class="grid min-h-[12rem] place-items-center text-fg-muted"><LoaderCircle :size="24" class="animate-spin" /></div>

        <div v-else-if="!posts.length" class="mt-5 rounded-2xl border border-dashed border-line px-6 py-12 text-center">
            <SearchX v-if="filtering || filter === 'unanswered'" :size="26" class="mx-auto text-fg-subtle" />
            <p class="mt-3 font-semibold text-fg">{{ filtering ? 'No posts match' : filter === 'unanswered' ? 'Every question has an answer' : emptyTitle }}</p>
            <p class="mt-1 text-sm text-fg-muted">{{ filtering ? 'Try other filters or search words.' : filter === 'unanswered' ? 'Nice work, community.' : emptyText }}</p>
            <button v-if="filtering" type="button" class="mt-4 text-sm font-semibold text-primary-strong hover:text-primary" @click="clearFilters">Clear filters</button>
        </div>

        <ul v-else class="mt-5 space-y-3" :aria-busy="loading">
            <li v-for="post in posts" :key="post.id"><PostCard :post="post" :show-space="!space" @tag="(t) => (tag = t)" /></li>
        </ul>

        <div v-if="page < lastPage" class="mt-5 text-center">
            <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-fg-muted hover:border-line-strong hover:text-fg disabled:opacity-60" :disabled="loading" @click="load(false)">
                <LoaderCircle v-if="loading" :size="16" class="animate-spin" /> Load more
            </button>
        </div>
    </div>
</template>
