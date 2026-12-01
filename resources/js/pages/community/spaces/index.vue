<script setup>
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { LoaderCircle, Search, UsersRound } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import JoinButton from '../components/JoinButton.vue';
import { accessModes, membersLabel } from '@/lib/community';

definePage({ meta: { title: 'Spaces', description: 'Find your people. Join the spaces that match what you are working on.' } });

const spaces = ref(null);
const query = ref('');

async function load() {
    try {
        const { data } = await shApis.doPost('community/spaces:directory');
        spaces.value = data.spaces;
    } catch (reason) {
        spaces.value ??= [];
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to load spaces', 'error');
    }
}
onMounted(load);

const filtered = computed(() => {
    const term = query.value.trim().toLowerCase();
    const list = spaces.value ?? [];
    return term ? list.filter((s) => `${s.name} ${s.description ?? ''}`.toLowerCase().includes(term)) : list;
});
const mine = computed(() => filtered.value.filter((s) => ['member', 'pending'].includes(s.join_state)));
const others = computed(() => filtered.value.filter((s) => !['member', 'pending'].includes(s.join_state)));
const sections = computed(() => [
    { key: 'mine', title: 'Your spaces', items: mine.value },
    { key: 'others', title: mine.value.length ? 'Discover more' : 'All spaces', items: others.value },
].filter((section) => section.items.length));
</script>

<template>
    <section>
        <div v-if="!spaces" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>

        <template v-else>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <label class="relative block w-full sm:max-w-sm">
                    <span class="sr-only">Search spaces</span>
                    <Search :size="17" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-fg-subtle" />
                    <input v-model="query" type="search" placeholder="Search spaces" class="w-full rounded-xl border border-line bg-surface py-2.5 pl-10 pr-3 text-sm text-fg placeholder:text-fg-subtle focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                </label>
                <RouterLink to="/community/profile" class="text-sm font-semibold text-primary-strong hover:text-primary">Your community profile</RouterLink>
            </div>

            <div v-if="!spaces.length" class="mt-8 rounded-2xl border border-dashed border-line bg-surface px-6 py-14 text-center">
                <UsersRound :size="28" class="mx-auto text-fg-subtle" />
                <p class="mt-3 font-semibold text-fg">No spaces yet</p>
                <p class="mt-1 text-sm text-fg-muted">When the team opens a space, it will show up here.</p>
            </div>
            <p v-else-if="!filtered.length" class="mt-8 text-sm text-fg-muted">No spaces match “{{ query }}”.</p>

            <div v-for="section in sections" :key="section.key" class="mt-8">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-fg-subtle">{{ section.title }}</h2>
                <ul class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="space in section.items" :key="space.id" class="flex flex-col rounded-2xl border border-line bg-surface p-5 transition hover:border-primary/40">
                        <RouterLink :to="`/community/spaces/${space.slug}`" class="group">
                            <span class="grid size-11 place-items-center rounded-xl bg-primary-soft text-base font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
                            <p class="mt-4 font-semibold text-fg group-hover:text-primary-strong group-hover:underline">{{ space.name }}</p>
                            <p v-if="space.description" class="mt-1 line-clamp-2 text-sm leading-6 text-fg-muted">{{ space.description }}</p>
                        </RouterLink>
                        <div class="mt-auto flex items-center justify-between gap-3 pt-5">
                            <p class="flex flex-wrap items-center gap-x-2 text-xs text-fg-subtle">
                                <span>{{ membersLabel(space.members_count) }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="inline-flex items-center gap-1"><component :is="accessModes[space.access]?.icon" :size="12" />{{ accessModes[space.access]?.label }}</span>
                            </p>
                            <JoinButton :space="space" size="sm" @changed="load" />
                        </div>
                    </li>
                </ul>
            </div>
        </template>
    </section>
</template>
