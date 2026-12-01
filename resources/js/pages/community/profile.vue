<script setup>
import { useStreamline } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, AtSign, LoaderCircle } from '@lucide/vue';
import { computed } from 'vue';

definePage({ meta: { title: 'Community profile', description: 'How other members see you. Your real name is never shown in the community.' } });

const { props } = useStreamline('community/profile');
const profile = computed(() => props.profile);
const fields = [
    { name: 'alias', label: 'Alias', required: true, helper: 'Letters and numbers, separated by single dashes or underscores. Shown as @alias.' },
    { name: 'bio', type: 'textarea', rows: 3, label: 'Short bio', helper: 'Optional, up to 280 characters.' },
];
</script>

<template>
    <div>
        <div v-if="!profile" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <section v-else class="max-w-2xl">
            <RouterLink to="/community/spaces" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Spaces</RouterLink>
            <article class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-xl bg-primary-soft text-primary-strong"><AtSign :size="20" /></span>
                    <div>
                        <p class="font-semibold text-fg">@{{ profile.alias }}</p>
                        <p class="text-sm text-fg-muted">This is the name members see on your posts.</p>
                    </div>
                </div>
                <ShForm
                    class="mt-6"
                    action="community/profile:update"
                    :fields="fields"
                    :current-data="profile"
                    :hidden-id="false"
                    submit-label="Save profile"
                    success-message="Profile saved"
                    @success="(res) => (props.profile = res.profile ?? res.data?.profile)"
                />
            </article>
        </section>
    </div>
</template>
