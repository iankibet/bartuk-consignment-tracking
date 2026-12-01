<script setup>
import { ShTabs } from '@iankibetsh/sh-tailwind';
import { Flag, ScrollText, UsersRound } from '@lucide/vue';

definePage({ meta: { title: 'Moderation' } });

// Community › Moderation. Router-mode tabs, so /moderation/tab/<key> deep-links.
const tabs = [
    { key: 'reports', label: 'Reports', icon: Flag, permission: 'community.moderation' },
    { key: 'members', label: 'Members', icon: UsersRound, permission: 'community_admin.moderation.members' },
    { key: 'audit', label: 'Audit trail', icon: ScrollText, permission: 'community_admin.moderation.audit' },
];
</script>

<template>
    <section>
        <div class="mb-5">
            <h1 class="text-xl font-semibold tracking-[-0.02em] text-fg">Moderation</h1>
            <p class="mt-0.5 text-sm text-fg-muted">Reports from every space, posting pauses, and a record of each moderator decision.</p>
        </div>
        <ShTabs :tabs="tabs" base-url="/moderation" />
    </section>
</template>
