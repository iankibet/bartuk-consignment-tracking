<script setup>
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { LoaderCircle } from '@lucide/vue';
import { ref, watch } from 'vue';
import PublicPostCard from './PublicPostCard.vue';

// Paginated posts from one public space, for visitors.
const props = defineProps({ space: { type: String, required: true } });
const filters = [
    { value: 'recent', label: 'Recent' },
    { value: 'top', label: 'Most helpful' },
    { value: 'unanswered', label: 'Unanswered' },
];
const filter = ref('recent');
const posts = ref([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);

async function load(reset = true) {
    loading.value = true;
    try {
        const { data } = await shApis.doPost('community/public:feed', { params: [props.space], filter: filter.value, page: reset ? 1 : page.value + 1 });
        posts.value = reset ? data.data : [...posts.value, ...data.data];
        page.value = data.current_page;
        lastPage.value = data.last_page;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to load posts', 'error');
    } finally {
        loading.value = false;
    }
}
watch([filter, () => props.space], () => load(true), { immediate: true });
</script>

<template>
    <div>
        <div class="inline-flex rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Sort posts">
            <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="filter === option.value" class="whitespace-nowrap rounded-lg px-3 py-1.5 transition" :class="filter === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="filter = option.value">{{ option.label }}</button>
        </div>
        <div class="mt-4 space-y-3">
            <PublicPostCard v-for="post in posts" :key="post.id" :post="post" :show-space="false" />
        </div>
        <p v-if="!loading && !posts.length" class="mt-4 rounded-2xl border border-dashed border-line p-8 text-center text-sm text-fg-muted">No conversations here yet.</p>
        <div v-if="loading" class="mt-4 grid place-items-center py-6 text-fg-muted"><LoaderCircle :size="22" class="animate-spin" /></div>
        <button v-else-if="page < lastPage" type="button" class="mt-4 w-full rounded-xl border border-line py-2.5 text-sm font-semibold text-fg-muted hover:border-line-strong hover:text-fg" @click="load(false)">Load more</button>
    </div>
</template>
