<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { LoaderCircle } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';

// When the daily status report goes out, and who gets a blind copy.
const userStore = useUserStore();
const canEdit = computed(() => userStore.isAllowedTo('settings.daily_report.update'));
const form = ref(null);
const errors = ref({});
const saving = ref(false);

onMounted(async () => {
    const { data } = await shApis.doPost('admin/daily-report-settings:get');
    form.value = { ...data.settings, bcc: data.settings.bcc ?? '' };
});

const save = async () => {
    saving.value = true;
    errors.value = {};
    try {
        const { data } = await shApis.doPost('admin/daily-report-settings:update', form.value);
        shRepo.showToast(data.message, 'success');
    } catch (reason) {
        errors.value = reason.response?.data?.errors ?? {};
        if (!reason.response?.data?.errors) shRepo.showToast('Could not save', 'error');
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <div class="mt-4 max-w-2xl rounded-xl border border-line bg-surface p-5 sm:p-6">
        <div v-if="!form" class="grid place-items-center py-14 text-fg-subtle"><LoaderCircle :size="22" class="animate-spin" /></div>
        <form v-else class="space-y-6" @submit.prevent="save">
            <div>
                <h2 class="font-semibold text-fg">Daily status report</h2>
                <p class="mt-1 text-sm text-fg-muted">BLs with the daily report switched on (it's off by default; turn it on from the BL's header) get one email a day with ETA/ATA, container dates, charge start dates, releases, KPA status, containers ready for loading, open issues, missing documents and what changed since the last report. It goes to each client's report addresses (Clients screen).</p>
            </div>
            <fieldset :disabled="!canEdit" class="space-y-5">
                <label class="flex items-center justify-between gap-4 rounded-xl border border-line p-4 text-sm">
                    <span><span class="block font-semibold text-fg">Daily sending</span><span class="text-fg-muted">Master switch for every BL. Off pauses all daily emails; staff can still send one by hand from a BL.</span></span>
                    <input v-model="form.enabled" type="checkbox" class="size-5 accent-[var(--color-primary)]">
                </label>
                <label class="block text-sm">
                    <span class="font-semibold text-fg">Send at</span>
                    <input v-model="form.send_time" type="time" class="mt-2 block w-36 rounded-xl border border-line bg-surface px-3 py-2 text-fg">
                    <span class="mt-1 block text-fg-muted">Kenyan time.</span>
                    <span v-if="errors.send_time" class="mt-1 block text-red-700 dark:text-red-300">{{ errors.send_time[0] }}</span>
                </label>
                <label class="block text-sm">
                    <span class="font-semibold text-fg">Blind copy to</span>
                    <input v-model="form.bcc" type="email" placeholder="e.g. ops@youragency.co.ke" class="mt-2 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-fg">
                    <span class="mt-1 block text-fg-muted">Optional. Gets a copy of every report, so the agency sees what clients see.</span>
                    <span v-if="errors.bcc" class="mt-1 block text-red-700 dark:text-red-300">{{ errors.bcc[0] }}</span>
                </label>
            </fieldset>
            <div v-if="canEdit" class="border-t border-line pt-5">
                <button type="submit" :disabled="saving" class="inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover disabled:opacity-60">
                    <LoaderCircle v-if="saving" :size="16" class="animate-spin" /> Save
                </button>
            </div>
        </form>
    </div>
</template>
