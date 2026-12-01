<script setup>
import ReportQueue from '@/components/community/ReportQueue.vue';
import { ShieldCheck } from '@lucide/vue';

definePage({ meta: { title: 'Reports' } });
</script>

<template>
    <section class="max-w-5xl">
        <div class="mb-6 flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-primary-soft text-primary-strong"><ShieldCheck :size="20" /></span>
            <div>
                <h1 class="text-2xl font-semibold tracking-[-0.02em] text-fg">Reports</h1>
                <p class="mt-1 text-sm text-fg-muted">What members flagged in the spaces you moderate. Hiding is reversible, and the author is told why.</p>
            </div>
        </div>
        <ReportQueue />
    </section>
</template>
