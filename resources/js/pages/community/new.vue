<script setup>
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, LoaderCircle, UsersRound } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { postFields } from './components/postForm';

definePage({ meta: { title: 'New post', description: 'Ask a question, start a discussion, share a tip or celebrate a win.' } });

const route = useRoute();
const router = useRouter();
const spaces = ref(null);
const tags = ref([]);

onMounted(async () => {
    try {
        const [{ data: options }, { data: tagOptions }] = await Promise.all([
            shApis.doPost('community/posts:composerOptions'),
            shApis.doPost('community/tags:options'),
        ]);
        spaces.value = options.spaces;
        tags.value = tagOptions;
    } catch (reason) {
        spaces.value = [];
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to load the composer', 'error');
    }
});

const preselected = computed(() => {
    const wanted = route.query.space;
    return spaces.value?.find((s) => String(s.id) === String(wanted) || s.slug === wanted) ?? (spaces.value?.length === 1 ? spaces.value[0] : null);
});
const canAnnounce = computed(() => spaces.value?.some((s) => s.can_announce));
const fields = computed(() => postFields({ spaces: spaces.value ?? [], canAnnounce: canAnnounce.value, tagOptions: tags.value }));
const initial = computed(() => ({ space_id: preselected.value?.id ?? null, type: route.query.type ?? 'question' }));
const posted = (res) => {
    const post = res.post ?? res.data?.post;
    router.push(`/community/posts/${post.id}`);
};
</script>

<template>
    <div>
        <div v-if="!spaces" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <section v-else class="max-w-3xl">
            <RouterLink :to="preselected ? `/community/spaces/${preselected.slug}` : '/community'" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back</RouterLink>

            <div v-if="!spaces.length" class="mt-6 rounded-[1.5rem] border border-dashed border-line bg-surface px-6 py-14 text-center">
                <UsersRound :size="28" class="mx-auto text-fg-subtle" />
                <p class="mt-3 font-semibold text-fg">Join a space first</p>
                <p class="mt-1 text-sm text-fg-muted">Posts live inside spaces. Pick one that matches what you are working on.</p>
                <RouterLink to="/community/spaces" class="mt-5 inline-flex rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover">Browse spaces</RouterLink>
            </div>

            <article v-else class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <ShForm
                    action="community/posts:create"
                    :fields="fields"
                    :current-data="initial"
                    :hidden-id="false"
                    submit-label="Post"
                    success-message="Posted!"
                    @success="posted"
                />
                <p class="mt-4 text-xs leading-5 text-fg-subtle">Be kind and specific. You are posting as your community alias, never your real name.</p>
            </article>
        </section>
    </div>
</template>
