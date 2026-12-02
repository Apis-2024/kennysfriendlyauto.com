<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    light: Boolean,
    compact: Boolean,
    markOnly: Boolean,
});

const site = computed(() => usePage().props.site || {});
const defaultLogo = computed(() => site.value.logo || '/images/brand/kennys-friendly-auto-logo.svg');
</script>

<template>
    <picture class="brand-logo" :class="{ 'is-compact': compact, 'is-mark': markOnly }">
        <template v-if="markOnly">
            <img src="/images/brand/kennys-friendly-auto-mark.svg" :alt="site.short_name" width="160" height="110" decoding="sync">
        </template>
        <template v-else>
            <source v-if="compact" media="(max-width: 359px)" srcset="/images/brand/kennys-friendly-auto-mark.svg" type="image/svg+xml">
            <img
                :src="light ? '/images/brand/kennys-friendly-auto-logo-light.svg' : defaultLogo"
                :alt="site.short_name"
                width="300"
                height="100"
                decoding="sync"
            >
        </template>
    </picture>
</template>
