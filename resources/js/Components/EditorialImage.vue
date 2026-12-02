<script setup>
defineProps({
    name: { type: String, required: true },
    mobileName: { type: String, default: '' },
    alt: { type: String, required: true },
    priority: Boolean,
    width: { type: Number, default: 1200 },
    height: { type: Number, default: 800 },
    sizes: { type: String, default: '(max-width: 767px) 100vw, 55vw' },
});
</script>

<template>
    <figure class="editorial-image">
        <picture>
            <source v-if="mobileName" media="(max-width: 639px)" :srcset="`/images/ms-auto/${mobileName}.webp`" type="image/webp">
            <img
                :src="`/images/ms-auto/${name}.webp`"
                :srcset="`/images/ms-auto/${name}-800.webp 800w, /images/ms-auto/${name}.webp ${width}w`"
                :sizes="sizes"
                :alt="alt"
                :width="width"
                :height="height"
                :loading="priority ? 'eager' : 'lazy'"
                :fetchpriority="priority ? 'high' : undefined"
                decoding="async"
            >
        </picture>
    </figure>
</template>
