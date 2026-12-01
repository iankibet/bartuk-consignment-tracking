<script setup>
import { accessModes, membersLabel } from '@/lib/community';
import { joinTo, setIndexable, signInTo } from '@/lib/explore';
import { shApis } from '@iankibetsh/sh-core';
import { ArrowLeft, Eye, LoaderCircle, Lock } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import JoinPanel from '../components/JoinPanel.vue';
import PublicFeed from '../components/PublicFeed.vue';

definePage({ meta: { title: 'Space' } });

const route = useRoute();
const router = useRouter();
const space = ref(null);
const back = computed(() => `/community/spaces/${route.params.slug}`);
const joinLabel = computed(() => (space.value?.access === 'request' ? 'Sign in to ask to join' : 'Sign in to join'));

watch(() => route.params.slug, async (slug) => {
    space.value = null;
    try {
        const { data } = await shApis.doPost('community/public:space', { params: [slug] });
        space.value = data.space;
        setIndexable(data.indexable && data.space.public);
        document.title = `${data.space.name} · ${document.title.split(' · ').pop()}`;
    } catch {
        router.replace('/explore');
    }
}, { immediate: true });
</script>

<template>
    <div>
        <div v-if="!space" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <section v-else class="max-w-3xl">
            <RouterLink to="/explore" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Community</RouterLink>

            <header class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-primary-soft text-xl font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
                        <div class="min-w-0">
                            <h1 class="text-2xl font-semibold text-fg">{{ space.name }}</h1>
                            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-fg-muted">
                                <span>{{ membersLabel(space.members_count) }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="inline-flex items-center gap-1"><component :is="accessModes[space.access]?.icon" :size="14" />{{ accessModes[space.access]?.label }}</span>
                                <span aria-hidden="true">·</span>
                                <span v-if="space.public" class="inline-flex items-center gap-1"><Eye :size="14" /> Open to read</span>
                                <span v-else class="inline-flex items-center gap-1"><Lock :size="14" /> Members only</span>
                            </p>
                        </div>
                    </div>
                    <RouterLink v-if="space.access !== 'entitlement'" :to="signInTo(back)" class="inline-flex shrink-0 items-center justify-center whitespace-nowrap rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover">{{ joinLabel }}</RouterLink>
                </div>
                <p v-if="space.description" class="mt-5 whitespace-pre-line text-sm leading-6 text-fg-muted">{{ space.description }}</p>
            </header>

            <div class="mt-8">
                <PublicFeed v-if="space.public" :space="space.slug" />
                <JoinPanel
                    v-else-if="space.access === 'entitlement'"
                    :icon="Lock"
                    title="This space comes with connected access"
                    text="It opens automatically for members whose connected account includes it. Sign in to check."
                    :back="back"
                />
                <JoinPanel
                    v-else
                    :icon="Lock"
                    title="Conversations here are for members"
                    :text="space.access === 'request' ? 'Sign in and ask to join. A moderator will let you in.' : 'Sign in and join to read and take part.'"
                    :back="back"
                />
            </div>
            <p v-if="space.public" class="mt-6 text-center text-sm text-fg-muted">
                Want to post or reply? <RouterLink :to="joinTo(back)" class="font-semibold text-primary-strong hover:underline">Create an account</RouterLink> or <RouterLink :to="signInTo(back)" class="font-semibold text-primary-strong hover:underline">sign in</RouterLink>.
            </p>
        </section>
    </div>
</template>
