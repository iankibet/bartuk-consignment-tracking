<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { Bookmark, ChevronRight, PenSquare, UserRound } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import FeedList from './components/FeedList.vue';

definePage({ meta: { title: 'Community', description: 'What is happening across your spaces.' } });

const spaces = ref([]);
onMounted(async () => {
    try {
        const { data } = await shApis.doPost('community/spaces:directory');
        spaces.value = data.spaces;
    } catch { /* the feed shows its own errors */ }
});
const mine = computed(() => spaces.value.filter((s) => s.join_state === 'member'));
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <section>
            <div class="mb-5 flex items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold tracking-[-0.02em] text-fg">Your feed</h1>
                <RouterLink to="/community/new" class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"><PenSquare :size="16" /> New post</RouterLink>
            </div>
            <FeedList empty-title="Your feed is quiet" :empty-text="mine.length ? 'Start a conversation in one of your spaces.' : 'Join a space to see posts here.'" />
        </section>

        <aside class="space-y-4 lg:pt-14">
            <div class="rounded-2xl border border-line bg-surface p-4">
                <h2 class="px-1 text-sm font-semibold text-fg">Your spaces</h2>
                <ul v-if="mine.length" class="mt-2">
                    <li v-for="space in mine" :key="space.id">
                        <RouterLink :to="`/community/spaces/${space.slug}`" class="flex items-center gap-3 rounded-xl px-2 py-2 text-sm font-medium text-fg-muted hover:bg-muted hover:text-fg">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary-soft text-xs font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
                            <span class="truncate">{{ space.name }}</span>
                        </RouterLink>
                    </li>
                </ul>
                <p v-else class="mt-2 px-1 text-sm text-fg-muted">You haven't joined any spaces yet.</p>
                <RouterLink to="/community/spaces" class="mt-2 flex items-center justify-between rounded-xl px-2 py-2 text-sm font-semibold text-primary-strong hover:bg-primary-soft">Browse all spaces <ChevronRight :size="16" /></RouterLink>
            </div>
            <RouterLink to="/community/saved" class="flex items-center gap-3 rounded-2xl border border-line bg-surface p-4 text-sm font-semibold text-fg-muted hover:border-primary/40 hover:text-fg">
                <Bookmark :size="18" /> Saved posts
            </RouterLink>
            <RouterLink to="/community/profile" class="flex items-center gap-3 rounded-2xl border border-line bg-surface p-4 text-sm font-semibold text-fg-muted hover:border-primary/40 hover:text-fg">
                <UserRound :size="18" /> Your community profile
            </RouterLink>
        </aside>
    </div>
</template>
