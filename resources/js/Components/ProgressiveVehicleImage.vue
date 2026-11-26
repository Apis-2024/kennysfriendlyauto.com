<script setup>
import { ref } from 'vue';

const props = defineProps({
    src: { type: String, required: true },
    preview: { type: String, required: true },
    alt: { type: String, default: '' },
    contain: { type: Boolean, default: false },
});
const image = ref(null);
const loadedSrc = ref(null);
const markLoaded = (event) => {
    if (event.currentTarget === image.value) loadedSrc.value = props.src;
};
</script>

<template>
    <span class="relative block overflow-hidden">
        <img :key="preview" :src="preview" :alt="alt" width="1200" height="750" class="h-full w-full" :class="contain ? 'object-contain' : 'object-cover'">
        <img :key="src" ref="image" :src="src" alt="" aria-hidden="true" width="1200" height="750" decoding="async" class="absolute inset-0 h-full w-full" :class="[contain ? 'object-contain' : 'object-cover', loadedSrc === src ? 'opacity-100' : 'opacity-0']" @load="markLoaded">
    </span>
</template>
