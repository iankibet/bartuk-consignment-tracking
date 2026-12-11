<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import CheckboxSelect from '@/components/CheckboxSelect.vue';
import TransportDirectory from './components/TransportDirectory.vue';

definePage({ title: 'Transport locations' });

const route = useRoute();
const draft = computed(() => route.query.add === 'mombasa-port' ? { name: 'Mombasa port', roles: ['port'] } : null);
const options = ref(null);
const failed = ref(false);
const load = async () => {
    failed.value = false;
    try {
        const { data } = await shApis.doPost('admin/transport-locations:options');
        options.value = data;
    } catch {
        failed.value = true;
    }
};
onMounted(load);

const columns = [
    { name: 'name', label: 'Location' },
    { name: 'roles', label: 'Roles', sortable: false },
    { name: 'address', label: 'Address' },
];
const labels = computed(() => Object.fromEntries((options.value?.types ?? []).map(({ value, label }) => [value, label])));
const fields = computed(() => [
    { name: 'name', label: 'Location name', required: true },
    { name: 'roles', component: CheckboxSelect, label: 'Roles', props: { label: 'Roles', options: options.value?.types ?? [] }, required: true },
    { name: 'address', label: 'Town or address' },
]);
</script>

<template>
    <p v-if="failed" class="mb-4 text-sm text-fg-muted">Location options could not be loaded. <button type="button" class="font-semibold text-primary-strong" @click="load">Retry</button></p>
    <TransportDirectory title="Transport locations" item="location" stream="admin/transport-locations" permission="transport_locations"
        :columns="columns" :fields="fields" :labels="labels" :create-draft="draft" :ready="Boolean(options)" />
</template>
