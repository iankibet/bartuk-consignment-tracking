<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import {
    ChevronRight, CircleCheck, History, KeyRound, PackageCheck, Pencil, RotateCcw, Route, Trash2, Truck,
} from '@lucide/vue';
import { computed } from 'vue';
import { useRouter } from 'vue-router';

// Row actions with one icon per kind of action, the same on every table.
// Use it in ShTable's #actions slot with the same action objects ShTable
// takes ({ label, handler | link | url, confirm, permission, show, class }),
// plus `kind`:
//
//   view     drill-down (View, Open, View BL): label then a forward caret
//   edit · delete · password · status · history · ready · loaded · resolve · reopen
//
//   <template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
//
// `icon-only` shows just the icon (label as tooltip + screen-reader text),
// for narrow tables such as the dashboard's.
const props = defineProps({
    row: { type: Object, required: true },
    actions: { type: Array, required: true },
    reload: { type: Function, default: null },
    iconOnly: { type: Boolean, default: false },
});

const ICONS = {
    view: ChevronRight,
    edit: Pencil,
    delete: Trash2,
    password: KeyRound,
    status: Route,
    history: History,
    ready: PackageCheck,
    loaded: Truck,
    resolve: CircleCheck,
    reopen: RotateCcw,
};

const userStore = useUserStore();
const router = useRouter();

const fill = (template, row) => String(template).replace(/\{(.*?)\}/g, (_, key) => key.split('.').reduce((v, k) => v?.[k], row) ?? '');
const visible = computed(() => props.actions.filter((a) => (!a.permission || userStore.isAllowedTo(a.permission)) && (a.show ? a.show(props.row) : true)));

// same behaviour as ShTable's own actions
const run = async (action) => {
    if (action.handler) return action.handler(props.row);
    if (action.link) return router.push(fill(action.link, props.row));
    if (!action.url) return;
    const url = fill(action.url, props.row);
    const payload = { ...(action.data ?? {}), id: props.row.id };
    if (action.confirm) {
        const res = await shRepo.runPlainRequest(url, action.confirm, action.label, payload);
        if (res.isConfirmed && res.value?.success) {
            shRepo.showToast(res.value.response?.message ?? 'Done');
            props.reload?.();
        } else if (res.isConfirmed) {
            shRepo.showToast(action.failMessage ?? 'That did not work', 'error');
        }
        return;
    }
    try {
        const res = await shApis.doPost(url, payload);
        shRepo.showToast(res.data?.message ?? 'Done');
        props.reload?.();
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'That did not work', 'error');
    }
};

const tone = (action) => action.class ?? (action.kind === 'delete' ? 'text-red-700 hover:bg-red-500/10 dark:text-red-300' : 'text-primary-strong hover:bg-primary-soft');
</script>

<template>
    <span class="inline-flex items-center justify-end gap-0.5">
        <button
            v-for="action in visible"
            :key="action.label"
            type="button"
            class="inline-flex items-center gap-1 rounded-lg text-sm font-semibold transition"
            :class="[tone(action), iconOnly ? 'p-1.5' : 'px-2 py-1']"
            :title="iconOnly ? action.label : undefined"
            :aria-label="iconOnly ? action.label : undefined"
            @click.stop="run(action)"
        >
            <template v-if="action.kind === 'view' || !ICONS[action.kind]">
                <span v-if="!iconOnly">{{ action.label }}</span>
                <ChevronRight v-if="action.kind === 'view' || iconOnly" :size="16" />
            </template>
            <template v-else>
                <component :is="ICONS[action.kind]" :size="15" />
                <span v-if="!iconOnly">{{ action.label }}</span>
            </template>
        </button>
    </span>
</template>
