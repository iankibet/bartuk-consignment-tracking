<script setup>
import { ArrowLeft } from '@lucide/vue';
import FeedList from './components/FeedList.vue';

definePage({ meta: { title: 'Saved posts' } });
</script>

<template>
    <section class="max-w-3xl">
        <RouterLink to="/community" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Your feed</RouterLink>
        <h1 class="mt-5 text-2xl font-semibold tracking-[-0.02em] text-fg">Saved posts</h1>
        <p class="mt-1 text-sm text-fg-muted">Posts you saved to come back to. Only you can see this list.</p>
        <div class="mt-6">
            <FeedList saved empty-title="Nothing saved yet" empty-text="Use Save on any post to keep it here." />
        </div>
    </section>
</template>
