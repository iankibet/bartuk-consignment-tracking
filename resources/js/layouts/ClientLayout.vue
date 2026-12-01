<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { Bell, House, Menu, MessagesSquare, ShieldCheck, UserRound, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BrandMark from '../components/BrandMark.vue';
import ColorModeToggle from '../components/ColorModeToggle.vue';
import NotificationsMenu from '../components/NotificationsMenu.vue';
import PasskeySuggestion from '../components/PasskeySuggestion.vue';
import UserMenu from '../components/UserMenu.vue';

const route = useRoute();
const mobileOpen = ref(false);

// Space moderators (and staff) also get "Reports", with the number waiting.
const moderation = ref({ moderates: false, open: 0 });
const loadModeration = () => shApis.doPost('community/moderation:summary')
    .then(({ data }) => { moderation.value = data; })
    .catch(() => { moderation.value = { moderates: false, open: 0 }; });

const links = computed(() => [
    { label: 'Home', path: '/home', icon: House },
    { label: 'Community', path: '/community', icon: MessagesSquare },
    ...(moderation.value.moderates ? [{ label: 'Reports', path: '/community/moderation', icon: ShieldCheck, count: moderation.value.open }] : []),
    { label: 'Notifications', path: '/notifications/all', icon: Bell },
    { label: 'Profile', path: '/profile', icon: UserRound },
]);
const isActive = (path) => {
    if (route.path === path) return true;
    if (path === '/community') return route.path.startsWith('/community') && route.path !== '/community/moderation';
    return false;
};

watch(() => route.path, () => { mobileOpen.value = false; loadModeration(); }, { immediate: true });
window.addEventListener('community:reports-changed', loadModeration);
onBeforeUnmount(() => window.removeEventListener('community:reports-changed', loadModeration));
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <header class="sticky top-0 z-30 border-b border-line bg-surface/85 backdrop-blur-xl">
            <div class="mx-auto flex h-18 max-w-6xl items-center gap-3 px-5 sm:px-8">
                <BrandMark to="/home" class="mr-4" />

                <nav class="hidden flex-1 items-center gap-1 md:flex" aria-label="Primary navigation">
                    <RouterLink
                        v-for="link in links"
                        :key="link.path"
                        :to="link.path"
                        class="rounded-xl px-3.5 py-2 text-sm font-semibold transition"
                        :class="isActive(link.path) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                        :aria-current="isActive(link.path) ? 'page' : undefined"
                    >
                        {{ link.label }}<span v-if="link.count" class="ml-1.5 rounded-full bg-red-500/15 px-1.5 py-0.5 text-xs font-bold text-red-700 dark:text-red-300">{{ link.count }}</span>
                    </RouterLink>
                </nav>
                <div class="flex-1 md:hidden" />

                <ColorModeToggle />
                <NotificationsMenu />
                <UserMenu />
                <button type="button" class="rounded-xl p-2.5 text-fg-muted hover:bg-muted md:hidden" :aria-label="mobileOpen ? 'Close menu' : 'Open menu'" :aria-expanded="mobileOpen" @click="mobileOpen = !mobileOpen">
                    <X v-if="mobileOpen" :size="20" />
                    <Menu v-else :size="20" />
                </button>
            </div>

            <nav v-if="mobileOpen" class="border-t border-line px-5 py-3 md:hidden" aria-label="Primary navigation">
                <RouterLink
                    v-for="link in links"
                    :key="link.path"
                    :to="link.path"
                    class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold"
                    :class="isActive(link.path) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted'"
                >
                    <component :is="link.icon" :size="18" /> {{ link.label }}<span v-if="link.count" class="ml-1.5 rounded-full bg-red-500/15 px-1.5 py-0.5 text-xs font-bold text-red-700 dark:text-red-300">{{ link.count }}</span>
                </RouterLink>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-10">
            <PasskeySuggestion />
            <slot />
        </main>
    </div>
</template>
