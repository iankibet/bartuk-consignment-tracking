import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { computed, ref } from 'vue';

// Status colours (alpha fills, dark-mode aware), by lifecycle stage.
export const statusTone = (status) => {
    if (status === 'closed') return 'bg-muted text-fg-muted';
    if (status === 'cleared') return 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    if (['released', 'kpa_paid', 'delivery_order'].includes(status)) return 'bg-sky-500/10 text-sky-700 dark:text-sky-300';
    if (['arrived', 'discharged'].includes(status)) return 'bg-amber-500/10 text-amber-700 dark:text-amber-300';
    return 'bg-primary-soft text-primary-strong';
};

// Choices for the BL form, loaded once for users who may create/edit BLs.
export function useBlFormOptions() {
    const userStore = useUserStore();
    const options = ref({ clients: [], categories: [], shipping_lines: [], voyages: [], routes: [], statuses: [] });
    const load = async () => {
        if (!userStore.isAllowedTo('bls.create')) return;
        const { data } = await shApis.doPost('ops/bls:formOptions');
        options.value = data;
    };

    const fields = computed(() => [
        { name: 'bl_number', label: 'BL / AWB number', required: true, placeholder: 'e.g. MEDUKE123456' },
        { name: 'client_id', type: 'select', label: 'Client', required: true, placeholder: 'Select client', options: options.value.clients },
        { name: 'bl_category_id', type: 'select', label: 'Category', placeholder: 'Select category', options: options.value.categories, helper: 'Its preset charges are offered when adding charges to this BL.' },
        { name: 'allocated_at', type: 'date', label: 'Allocated on', helper: 'When the client handed this BL to us.' },
        { name: 'mode', type: 'select', label: 'Mode', required: true, value: 'sea', options: [{ value: 'sea', label: 'Sea' }, { value: 'air', label: 'Air' }] },
        { name: 'clearance_route', type: 'select', label: 'Clearance route', required: true, placeholder: 'Select clearance route', options: options.value.routes },
        { name: 'cfs_name', label: 'CFS name', helper: 'Only for the CFS route.' },
        { name: 'shipping_line_id', type: 'select', label: 'Shipping line', placeholder: 'Select shipping line', options: options.value.shipping_lines },
        { name: 'voyage_id', type: 'select', label: 'Vessel / voyage', placeholder: 'Select voyage', options: options.value.voyages, helper: 'ETA and ATA come from the voyage. Add new vessels under Voyages.' },
        { name: 'eta_override', type: 'date', label: 'ETA override', helper: 'Only if this BL\'s documents give a different ETA from the voyage.' },
        { name: 'consignee', label: 'Consignee' },
        { name: 'supplier_name', label: 'Supplier' },
        { name: 'goods_description', type: 'textarea', rows: 2, label: 'Goods' },
        { name: 'hs_code', label: 'HS code' },
        { name: 'idf_number', label: 'IDF number' },
        { name: 'entry_number', label: 'Entry number' },
        { name: 'entry_lodged_at', type: 'date', label: 'Entry lodged on' },
        { name: 'delivery_order_received_at', type: 'date', label: 'Delivery order received on' },
        { name: 'remarshalling_free_days', type: 'number', min: 0, label: 'Remarshalling free days' },
        { name: 'storage_free_days', type: 'number', min: 0, label: 'Storage free days' },
        { name: 'notes', type: 'textarea', rows: 3, label: 'Notes' },
    ]);

    // Fill free days from the shipping line's default when they're still empty.
    // ShForm hands listeners a copy of its values, so the filled-in values go
    // back through `draft`, which the dialog uses as its current data.
    const draft = ref(null);
    const onFieldChanged = (name, value, data) => {
        if (name !== 'shipping_line_id') return;
        const line = options.value.shipping_lines.find((l) => l.id === Number(value));
        if (line?.default_free_days == null) return;
        const empty = (v) => v === null || v === undefined || v === '';
        if (!empty(data.remarshalling_free_days) && !empty(data.storage_free_days)) return;
        draft.value = {
            ...data,
            remarshalling_free_days: empty(data.remarshalling_free_days) ? line.default_free_days : data.remarshalling_free_days,
            storage_free_days: empty(data.storage_free_days) ? line.default_free_days : data.storage_free_days,
        };
    };
    const resetDraft = () => { draft.value = null; };

    return { options, load, fields, onFieldChanged, draft, resetDraft };
}
