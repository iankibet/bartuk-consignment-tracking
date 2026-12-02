<script setup>
import { useRoute, useRouter } from 'vue-router';

// Categories open in a drawer over the list now; keep old links working.
definePage({ meta: { title: 'BL category' } });

const route = useRoute();
useRouter().replace({ path: '/bl-categories', query: { popup: 'drawer', comp: 'BlCategory', title: 'BL category', size: 'xl', id: route.params.id } });
</script>

<template>
    <div />
</template>
