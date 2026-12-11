<script setup>
import TransportDirectory from './components/TransportDirectory.vue';

const columns = [
    { name: 'registration', label: 'Registration' },
    { name: 'transporter', label: 'Transporter or owner' },
];
const fields = columns.map((column) => ({ ...column, required: true }));
</script>

<template>
    <TransportDirectory title="Trucks" item="truck" stream="admin/trucks" permission="trucks" :columns="columns" :fields="fields" />
</template>
