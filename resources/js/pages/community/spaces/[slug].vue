<script setup>
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { shApis, shRepo, formatDate } from '@iankibetsh/sh-core';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, LoaderCircle, Lock, PenSquare, Shield } from '@lucide/vue';
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FeedList from '../components/FeedList.vue';
import JoinButton from '../components/JoinButton.vue';
import { accessModes, membersLabel } from '@/lib/community';

definePage({ meta: { title: 'Space' } });

const route = useRoute();
const router = useRouter();
const space = ref(null);
const membersReload = ref(0);

async function load() {
    try {
        const { data } = await shApis.doPost('community/spaces:get', { params: [route.params.slug] });
        space.value = data.space;
        membersReload.value++;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Space not found', 'error');
        router.replace('/community/spaces');
    }
}
watch(() => route.params.slug, (slug) => { if (slug) { space.value = null; load(); } }, { immediate: true });
useBreadcrumbLabel(() => space.value?.name);

// The sidebar is narrow: one column carrying alias, role and join date.
const memberColumns = [{ name: 'alias', label: 'Member', sortable: false }];

const lockedCopy = {
    join: 'Join this space to read and take part in its discussions.',
    request: 'This space is approval-only. Ask to join and a moderator will review your request.',
    pending: 'Your request is waiting for a moderator. We will notify you when it is approved.',
    locked: 'This space is unlocked by an account connected from another system. Once your account is connected, you can join.',
    archived: 'This space is archived and no longer accepts new members.',
};
</script>

<template>
    <div>
        <div v-if="!space" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>

        <section v-else>
            <RouterLink to="/community/spaces" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> All spaces</RouterLink>

            <header class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-primary-soft text-xl font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
                        <div class="min-w-0">
                            <h1 class="text-2xl font-semibold tracking-[-0.02em] text-fg sm:text-3xl">{{ space.name }}</h1>
                            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-fg-muted">
                                <span>{{ membersLabel(space.members_count) }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="inline-flex items-center gap-1"><component :is="accessModes[space.access]?.icon" :size="14" />{{ accessModes[space.access]?.label }}</span>
                                <template v-if="space.status === 'archived'"><span aria-hidden="true">·</span><span>Archived</span></template>
                            </p>
                        </div>
                    </div>
                    <JoinButton :space="space" @changed="load" />
                </div>
                <p v-if="space.description" class="mt-5 max-w-3xl whitespace-pre-line leading-7 text-fg-muted">{{ space.description }}</p>
                <p v-if="space.moderators.length" class="mt-5 flex flex-wrap items-center gap-2 text-sm text-fg-muted">
                    <Shield :size="15" class="text-fg-subtle" /> Moderated by
                    <span v-for="alias in space.moderators" :key="alias" class="rounded-lg bg-muted px-2 py-0.5 font-medium text-fg">@{{ alias }}</span>
                </p>
            </header>

            <div v-if="space.can_view" class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <article class="min-w-0">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="font-semibold text-fg">Posts</h2>
                        <RouterLink :to="`/community/new?space=${space.id}`" class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"><PenSquare :size="16" /> New post</RouterLink>
                    </div>
                    <FeedList :space="space.slug" empty-title="No posts yet" empty-text="Ask a question or say hello to get things going." />
                </article>

                <aside class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-5">
                    <h2 class="px-1 font-semibold text-fg">Members</h2>
                    <ShTable
                        class="mt-3"
                        :endpoint="`streamline?action=members&stream=community/spaces&params[0]=${space.id}`"
                        :columns="memberColumns"
                        :reload="membersReload"
                        :per-page="10"
                        search-placeholder="Search members"
                        empty-message="No members yet."
                        :cache="false"
                    >
                        <template #cell-alias="{ row }">
                            <span class="flex items-center justify-between gap-3">
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-fg">@{{ row.alias }}</span>
                                    <span v-if="row.joined_at" class="block text-xs text-fg-subtle">Joined {{ formatDate(row.joined_at) }}</span>
                                </span>
                                <span v-if="row.role === 'moderator'" class="inline-flex shrink-0 items-center gap-1 rounded-md bg-primary-soft px-2 py-0.5 text-xs font-semibold text-primary-strong"><Shield :size="12" /> Mod</span>
                            </span>
                        </template>
                    </ShTable>
                </aside>
            </div>

            <div v-else class="mt-6 rounded-[1.5rem] border border-dashed border-line bg-surface px-6 py-14 text-center">
                <Lock :size="28" class="mx-auto text-fg-subtle" />
                <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-fg-muted">{{ lockedCopy[space.join_state] }}</p>
            </div>
        </section>
    </div>
</template>
