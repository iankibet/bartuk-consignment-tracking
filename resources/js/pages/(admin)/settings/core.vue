<script setup>
import { ShTabs } from '@iankibetsh/sh-tailwind';
import { CalendarDays, Mail, Newspaper, Timer } from '@lucide/vue';

definePage({ meta: { title: 'Core settings' } });

// Settings › Core. Router-mode tabs: the active tab (and anything drilled into
// under it) is in the URL, e.g. /settings/core/tab/notification-messages/welcome,
// so reloads and shared links land in the same place. Add a tab: an entry here
// plus its pages in core/tab/<key>/ (index.vue, [slug].vue, …).
const tabs = [
    { key: 'notification-messages', label: 'Notification messages', icon: Mail, permission: 'settings.notification_messages.list' },
    { key: 'charge-clock', label: 'Charge clock', icon: Timer, permission: 'settings.charge_clock.view' },
    { key: 'public-holidays', label: 'Public holidays', icon: CalendarDays, permission: 'settings.public_holidays.list' },
    { key: 'daily-report', label: 'Daily report', icon: Newspaper, permission: 'settings.daily_report.view' },
];
</script>

<template>
    <section>
        <div class="mb-5">
            <h1 class="text-xl font-semibold tracking-[-0.02em] text-fg">Core settings</h1>
            <p class="mt-0.5 text-sm text-fg-muted">Messages, charge rules and holidays that apply across the whole workspace.</p>
        </div>
        <ShTabs :tabs="tabs" base-url="/settings/core" />
    </section>
</template>
