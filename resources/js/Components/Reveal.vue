<script setup>
import { onMounted, onBeforeUnmount, ref } from 'vue';

const element = ref(null);
let observer;

onMounted(() => {
    if (!element.value) return;
    const rect = element.value.getBoundingClientRect();
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || rect.top <= window.innerHeight * 0.92) {
        element.value.classList.add('is-visible');
        return;
    }

    observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.disconnect();
        }
    }, { threshold: 0.12 });
    observer.observe(element.value);
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <div ref="element" class="reveal"><slot /></div>
</template>
