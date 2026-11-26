<script setup>
import { ref, useId } from 'vue';

defineProps({
    items: { type: Array, default: () => [] },
});

const openIndex = ref(0);
const id = useId();
</script>

<template>
    <div class="border-t border-border">
        <article v-for="(item, index) in items" :key="item[0]" class="border-b border-border" :class="openIndex === index ? 'bg-white' : ''">
            <button :id="`${id}-button-${index}`" type="button" class="flex min-h-18 w-full items-center justify-between gap-5 px-4 py-5 text-left font-semibold leading-6 transition-colors hover:text-brand sm:px-6" :aria-expanded="openIndex === index" :aria-controls="`${id}-panel-${index}`" @click="openIndex = openIndex === index ? -1 : index">
                <span>{{ item[0] }}</span>
                <span :class="['faq-icon text-brand', openIndex === index ? 'is-open' : '']" aria-hidden="true"></span>
            </button>
            <div :id="`${id}-panel-${index}`" class="faq-panel" :class="openIndex === index ? 'is-open' : ''" :inert="openIndex !== index" :aria-hidden="openIndex !== index" role="region" :aria-labelledby="`${id}-button-${index}`"><div><p class="max-w-2xl px-4 pb-6 leading-7 text-text-muted sm:px-6">{{ item[1] }}</p></div></div>
        </article>
    </div>
</template>
