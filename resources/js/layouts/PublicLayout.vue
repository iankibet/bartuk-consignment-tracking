<script setup>
import { communityName, joinTo, memberPathFor, signInTo } from '@/lib/explore';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BrandMark from '../components/BrandMark.vue';
import ColorModeToggle from '../components/ColorModeToggle.vue';

// Shell for the read-only community visitors see before signing in.
// Sign-in and join links bring them back to the member version of this page.
const route = useRoute();
const back = computed(() => memberPathFor(route.path));
</script>

<template>
    <div class="flex min-h-screen flex-col bg-canvas">
        <header class="sticky top-0 z-30 border-b border-line bg-surface/85 backdrop-blur-xl">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4 sm:h-18 sm:px-8">
                <BrandMark to="/explore" class="mr-auto" />
                <ColorModeToggle />
                <RouterLink :to="signInTo(back)" class="whitespace-nowrap rounded-xl px-3 py-2 text-sm font-semibold text-fg-muted hover:bg-muted hover:text-fg">Sign in</RouterLink>
                <RouterLink :to="joinTo(back)" class="whitespace-nowrap rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary shadow-sm hover:bg-primary-hover">Join<span class="hidden sm:inline"> the community</span></RouterLink>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-8 sm:py-10">
            <slot />
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-6xl flex-col gap-1 px-4 py-6 text-xs text-fg-subtle sm:flex-row sm:justify-between sm:px-8">
                <span>{{ communityName }}</span>
                <span>Members post under an alias. Reading some spaces is open to all; taking part needs an account.</span>
            </div>
        </footer>
    </div>
</template>
