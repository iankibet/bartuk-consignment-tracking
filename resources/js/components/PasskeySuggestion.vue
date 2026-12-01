<script setup>
import { getAuthStrategy, useUserStore } from '@iankibetsh/sh-core';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const userStore = useUserStore();
const show = ref(false);
const dismissedKey = () => `passkey_suggestion_dismissed_${userStore.user?.id}`;

onMounted(async () => {
    if (!Passkeys.isSupported() || route.path === '/profile' || !userStore.user) return;
    if (sessionStorage.getItem(dismissedKey())) return;

    try {
        const response = await fetch('/user/passkeys', {
            headers: { Accept: 'application/json', Authorization: `Bearer ${getAuthStrategy().getToken()}` },
        });
        const data = response.ok ? await response.json() : null;
        show.value = data?.passkeys?.length === 0;
    } catch {
        show.value = false;
    }
});

const dismiss = () => {
    show.value = false;
    if (userStore.user?.id) sessionStorage.setItem(dismissedKey(), '1');
};
</script>

<template>
    <div v-if="show" class="mb-6 flex flex-col gap-4 rounded-2xl border border-primary/20 bg-primary-soft p-5 sm:flex-row sm:items-center">
        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-surface text-primary-strong shadow-sm"><Fingerprint :size="22" /></span>
        <div class="min-w-0 flex-1">
            <p class="font-semibold text-fg">Sign in faster next time</p>
            <p class="mt-1 text-sm leading-6 text-fg-muted">Add a passkey to use your fingerprint, face, device PIN, or security key instead of a password.</p>
        </div>
        <div class="flex items-center gap-2">
            <RouterLink to="/profile" class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover">Set up passkey</RouterLink>
            <button type="button" class="rounded-xl p-2.5 text-fg-subtle transition hover:bg-surface hover:text-fg" aria-label="Dismiss passkey suggestion" @click="dismiss">
                <X :size="19" />
            </button>
        </div>
    </div>
</template>
