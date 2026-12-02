<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
defineProps({ eyebrow: { type: String, default: '' }, title: { type: String, required: true }, description: { type: String, default: '' }, actionLabel: { type: String, default: '' }, actionHref: { type: String, default: '' } });
</script>

<template>
    <section class="site-section border-b border-border"><div class="site-container"><p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p><h1 class="mt-5 max-w-4xl text-6xl leading-none lg:text-8xl">{{ title }}</h1><p v-if="description" class="mt-6 max-w-2xl text-base leading-8 text-text-muted">{{ description }}</p><Link v-if="actionLabel && actionHref" :href="actionHref" class="btn-primary mt-7">{{ actionLabel }}<Icon name="arrow-right" /></Link></div></section>
</template>
