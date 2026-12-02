<script setup>
defineProps({ number: String, eyebrow: String, title: String, light: Boolean });
</script>

<template>
    <div class="section-heading" :class="{ 'on-dark': light }">
        <div><p class="eyebrow"><span v-if="number" class="section-index">{{ number }} /</span> {{ eyebrow }}</p><h2>{{ title }}</h2></div>
        <div v-if="$slots.default" class="section-heading-aside"><slot /></div>
    </div>
</template>
