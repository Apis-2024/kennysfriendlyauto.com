<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
defineProps({ eyebrow: { type: String, default: '' }, title: { type: String, required: true }, description: { type: String, default: '' }, actionLabel: { type: String, default: '' }, actionHref: { type: String, default: '' }, background: { type: [String, Number], default: '' } });
</script>
<template>
    <section class="page-intro">
        <div class="site-container intro-grid">
            <div><p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p><h1 class="page-title mt-5">{{ title }}</h1></div>
            <div class="intro-aside"><p v-if="description" class="page-lede">{{ description }}</p><Link v-if="actionLabel && actionHref" :href="actionHref" class="text-link mt-6">{{ actionLabel }} <Icon name="arrow-right" /></Link></div>
        </div>
    </section>
</template>
