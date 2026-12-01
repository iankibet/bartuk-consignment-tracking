<script setup>
import { communityName, setIndexable } from '@/lib/explore';
import { shApis } from '@iankibetsh/sh-core';
import { HeartHandshake, HelpCircle, LoaderCircle, Sparkles } from '@lucide/vue';
import { ref } from 'vue';
import JoinPanel from './components/JoinPanel.vue';
import PublicPostCard from './components/PublicPostCard.vue';
import SpaceTile from './components/SpaceTile.vue';

definePage({ meta: { title: 'Community' } });

// The front door for visitors: what the community is, its spaces, and a
// taste of the conversations in spaces that are open to read.
const data = ref(null);
const failed = ref(false);
shApis.doPost('community/public:overview')
    .then(({ data: overview }) => { data.value = overview; setIndexable(overview.indexable); })
    .catch(() => { failed.value = true; });

const number = (n) => new Intl.NumberFormat().format(n ?? 0);
const pillars = [
    { icon: HelpCircle, title: 'Ask anything', text: 'Post a question and get answers from people working toward the same goal. The best answer is marked so the next person finds it fast.' },
    { icon: Sparkles, title: 'Share what works', text: 'Tips, study plans and wins. Members mark posts as helpful, so good advice rises to the top.' },
    { icon: HeartHandshake, title: 'Kind by design', text: 'Everyone posts under an alias, moderators look after each space, and anyone can flag something that doesn’t belong.' },
];
</script>

<template>
    <div>
        <div v-if="!data && !failed" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <p v-else-if="failed" class="rounded-2xl border border-line bg-surface p-8 text-center text-sm text-fg-muted">The community couldn’t be loaded right now. Please try again shortly.</p>

        <template v-else>
            <section class="rounded-[1.75rem] border border-line bg-surface px-6 py-10 sm:px-10 sm:py-14">
                <p class="text-sm font-semibold text-primary-strong">{{ communityName }}</p>
                <h1 class="mt-2 max-w-2xl text-3xl font-semibold leading-tight tracking-[-0.03em] text-fg sm:text-4xl">Learn together. Ask freely. Celebrate every win.</h1>
                <p class="mt-4 max-w-2xl text-base leading-7 text-fg-muted">A friendly place to ask questions, swap study tips and cheer each other on. Look around first; join when you’re ready to take part.</p>
                <dl class="mt-8 grid max-w-lg grid-cols-3 gap-4">
                    <div><dt class="text-xs text-fg-subtle">Members</dt><dd class="text-2xl font-semibold text-fg">{{ number(data.stats.members) }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Spaces</dt><dd class="text-2xl font-semibold text-fg">{{ number(data.stats.spaces) }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Questions solved</dt><dd class="text-2xl font-semibold text-fg">{{ number(data.stats.answered) }}</dd></div>
                </dl>
            </section>

            <section class="mt-8 grid gap-4 sm:grid-cols-3">
                <div v-for="pillar in pillars" :key="pillar.title" class="rounded-2xl border border-line bg-surface p-5">
                    <component :is="pillar.icon" :size="20" class="text-primary-strong" />
                    <h2 class="mt-3 font-semibold text-fg">{{ pillar.title }}</h2>
                    <p class="mt-1 text-sm leading-6 text-fg-muted">{{ pillar.text }}</p>
                </div>
            </section>

            <section class="mt-12">
                <h2 class="text-xl font-semibold tracking-[-0.02em] text-fg">Spaces</h2>
                <p class="mt-1 text-sm text-fg-muted">Each space is its own group with its own moderators. Some are open to read; the rest are for members.</p>
                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <SpaceTile v-for="space in data.spaces" :key="space.slug" :space="space" />
                </div>
            </section>

            <section v-if="data.recent.length" class="mt-12">
                <h2 class="text-xl font-semibold tracking-[-0.02em] text-fg">Recent conversations</h2>
                <p class="mt-1 text-sm text-fg-muted">From spaces that are open to read.</p>
                <div class="mt-5 space-y-3">
                    <PublicPostCard v-for="post in data.recent" :key="post.id" :post="post" />
                </div>
            </section>

            <div class="mt-12">
                <JoinPanel title="Ready to join in?" text="Create a free account to join spaces, ask questions, reply and save posts. You’ll pick an alias; your real name stays private." back="/community" />
            </div>
        </template>
    </div>
</template>
