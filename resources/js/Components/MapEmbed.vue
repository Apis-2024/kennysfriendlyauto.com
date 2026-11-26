<script setup>
import { ref } from 'vue';

defineProps({ src: { type: String, required: true }, title: { type: String, required: true } });
const enabled = ref(false);
</script>

<template>
    <iframe v-if="enabled" :src="src" :title="title" loading="lazy" referrerpolicy="no-referrer-when-downgrade" class="h-full min-h-[330px] w-full border-0"></iframe>
    <div v-else class="grid h-full min-h-[330px] place-content-center gap-4 bg-surface-muted p-6 text-center text-ink">
        <p class="text-sm leading-6">The map is provided by Google and may use its own cookies. Load it only if you want to view it here.</p>
        <button type="button" class="btn-secondary mx-auto" @click="enabled = true">Load Google Map</button>
    </div>
</template>
