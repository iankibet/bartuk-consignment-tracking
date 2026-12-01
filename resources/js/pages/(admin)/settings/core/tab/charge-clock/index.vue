<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { LoaderCircle } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';

// How free days are counted before remarshalling and storage charges start.
// Saving recalculates every container still at the port, ICD or CFS.
const userStore = useUserStore();
const canEdit = computed(() => userStore.isAllowedTo('settings.charge_clock.update'));

const form = ref(null);
const saving = ref(false);
const errors = ref({});
const DAYS = [
    { value: 1, label: 'Mon' }, { value: 2, label: 'Tue' }, { value: 3, label: 'Wed' }, { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' }, { value: 6, label: 'Sat' }, { value: 7, label: 'Sun' },
];

onMounted(async () => {
    const { data } = await shApis.doPost('admin/charge-clock:get');
    form.value = { ...data.settings, weekend_days: [...(data.settings.weekend_days ?? [])] };
    runPreview();
});

const toggleDay = (day) => {
    const days = form.value.weekend_days;
    form.value.weekend_days = days.includes(day) ? days.filter((d) => d !== day) : [...days, day].sort();
};

const save = async () => {
    saving.value = true;
    errors.value = {};
    try {
        const { data } = await shApis.doPost('admin/charge-clock:update', form.value);
        form.value = { ...data.settings, weekend_days: [...data.settings.weekend_days] };
        shRepo.showToast(data.message, 'success');
        runPreview();
    } catch (reason) {
        errors.value = reason.response?.data?.errors ?? {};
        if (!reason.response?.data?.errors) shRepo.showToast('Could not save the settings', 'error');
    } finally {
        saving.value = false;
    }
};

// ── try it: arrival + free days → start date (uses the saved rules) ──
const today = new Date().toISOString().slice(0, 10);
const trial = ref({ arrival: today, free_days: 4 });
const preview = ref(null);
const runPreview = async () => {
    if (!trial.value.arrival || trial.value.free_days === '') return;
    try {
        const { data } = await shApis.doPost('admin/charge-clock:preview', trial.value);
        preview.value = data;
    } catch {
        preview.value = null;
    }
};
watch(trial, runPreview, { deep: true });

const fmt = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const fmtShort = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
</script>

<template>
    <div class="mt-4 grid gap-6 lg:grid-cols-[minmax(0,1.2fr)_minmax(18rem,1fr)]">
        <div class="rounded-xl border border-line bg-surface p-5 sm:p-6">
            <div v-if="!form" class="grid place-items-center py-14 text-fg-subtle"><LoaderCircle :size="22" class="animate-spin" /></div>
            <form v-else class="space-y-6" @submit.prevent="save">
                <div>
                    <h2 class="font-semibold text-fg">Counting free days</h2>
                    <p class="mt-1 text-sm text-fg-muted">Free days are entered per BL (or container). These rules decide which days use them up. Charges start the day after the last free day.</p>
                </div>

                <fieldset :disabled="!canEdit" class="space-y-5">
                    <div>
                        <p class="text-sm font-semibold text-fg">Day 1 of the free period</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <label v-for="opt in [{ v: 'next_day', t: 'The day after arrival', d: 'Usual KPA practice' }, { v: 'arrival_day', t: 'The arrival day itself', d: 'Arrival counts as a free day' }]" :key="opt.v"
                                class="flex cursor-pointer gap-3 rounded-xl border p-3 text-sm" :class="form.count_from === opt.v ? 'border-primary bg-primary-soft/50' : 'border-line'">
                                <input v-model="form.count_from" type="radio" :value="opt.v" class="mt-0.5 accent-[var(--color-primary)]">
                                <span><span class="block font-semibold text-fg">{{ opt.t }}</span><span class="text-fg-muted">{{ opt.d }}</span></span>
                            </label>
                        </div>
                    </div>

                    <div class="rounded-xl border border-line p-4">
                        <label class="flex items-center justify-between gap-4 text-sm">
                            <span><span class="block font-semibold text-fg">Skip weekends</span><span class="text-fg-muted">Weekend days don't use up a free day.</span></span>
                            <input v-model="form.skip_weekends" type="checkbox" class="size-5 accent-[var(--color-primary)]">
                        </label>
                        <div v-if="form.skip_weekends" class="mt-3 flex flex-wrap gap-2">
                            <button v-for="day in DAYS" :key="day.value" type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold"
                                :class="form.weekend_days.includes(day.value) ? 'border-primary bg-primary text-on-primary' : 'border-line text-fg-muted hover:text-fg'"
                                :aria-pressed="form.weekend_days.includes(day.value)" @click="toggleDay(day.value)">{{ day.label }}</button>
                        </div>
                        <p v-if="errors.weekend_days" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ errors.weekend_days[0] }}</p>
                    </div>

                    <div class="rounded-xl border border-line p-4">
                        <label class="flex items-center justify-between gap-4 text-sm">
                            <span><span class="block font-semibold text-fg">Skip public holidays</span><span class="text-fg-muted">Days in the <RouterLink to="/settings/core/tab/public-holidays" class="font-semibold text-primary-strong hover:underline">Public holidays</RouterLink> list don't use up a free day.</span></span>
                            <input v-model="form.skip_public_holidays" type="checkbox" class="size-5 accent-[var(--color-primary)]">
                        </label>
                    </div>

                    <label class="block text-sm">
                        <span class="font-semibold text-fg">Warn staff this many days before charges start</span>
                        <input v-model.number="form.alert_days_before" type="number" min="0" max="14" class="mt-2 block w-28 rounded-xl border border-line bg-surface px-3 py-2 text-fg">
                        <span class="mt-1 block text-fg-muted">Sent every morning at 07:00 (in-app and email) to staff and admins.</span>
                        <span v-if="errors.alert_days_before" class="mt-1 block text-red-700 dark:text-red-300">{{ errors.alert_days_before[0] }}</span>
                    </label>
                </fieldset>

                <div v-if="canEdit" class="flex items-center gap-3 border-t border-line pt-5">
                    <button type="submit" :disabled="saving" class="inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover disabled:opacity-60">
                        <LoaderCircle v-if="saving" :size="16" class="animate-spin" /> Save rules
                    </button>
                    <span class="text-sm text-fg-muted">Recalculates containers still at the port, ICD or CFS.</span>
                </div>
            </form>
        </div>

        <aside class="h-fit rounded-xl border border-line bg-surface p-5 sm:p-6">
            <h2 class="font-semibold text-fg">Try it</h2>
            <p class="mt-1 text-sm text-fg-muted">With the saved rules.</p>
            <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <label><span class="font-semibold text-fg">Arrived</span><input v-model="trial.arrival" type="date" class="mt-1 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-fg"></label>
                <label><span class="font-semibold text-fg">Free days</span><input v-model.number="trial.free_days" type="number" min="0" max="60" class="mt-1 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-fg"></label>
            </div>
            <div v-if="preview" class="mt-5 rounded-xl bg-primary-soft px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-primary-strong">Charges start</p>
                <p class="mt-1 text-lg font-semibold text-fg">{{ fmt(preview.starts_on) }}</p>
            </div>
            <p v-if="preview?.free_days_used.length" class="mt-3 text-sm text-fg-muted">
                Free days used: {{ preview.free_days_used.map(fmtShort).join(', ') }}.
            </p>
        </aside>
    </div>
</template>
