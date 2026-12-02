<script setup>
import { ref, useId } from 'vue';
defineProps({ items: { type: Array, default: () => [] } });
const openIndex = ref(-1);
const id = useId();
const moveFocus = (event, index, count) => {
    const target = event.key === 'Home' ? 0 : event.key === 'End' ? count - 1 : event.key === 'ArrowDown' ? (index + 1) % count : event.key === 'ArrowUp' ? (index + count - 1) % count : null;
    if (target !== null) { event.preventDefault(); document.getElementById(`${id}-button-${target}`)?.focus(); }
};
</script>

<template>
    <div class="faq-accordion"><article v-for="(item, index) in items" :key="item[0]" class="faq-item" :class="{ 'is-open': openIndex === index }"><h3><button :id="`${id}-button-${index}`" type="button" :aria-expanded="openIndex === index" :aria-controls="`${id}-panel-${index}`" @click="openIndex = openIndex === index ? -1 : index" @keydown="moveFocus($event, index, items.length)"><span>{{ item[0] }}</span><span class="faq-toggle" aria-hidden="true">+</span></button></h3><div :id="`${id}-panel-${index}`" class="faq-panel" :class="{ 'is-open': openIndex === index }" role="region" :aria-labelledby="`${id}-button-${index}`" :inert="openIndex !== index" :aria-hidden="openIndex !== index"><div><p>{{ item[1] }}</p></div></div></article></div>
</template>
