<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import SeoHead from '@/Components/SeoHead.vue';
defineProps({ title: { type: String, required: true }, description: { type: String, default: '' }, seoTitle: { type: String, required: true }, seoDescription: { type: String, required: true }, lastUpdated: { type: String, required: true }, sections: { type: Array, default: () => [] }, contactTitle: { type: String, default: 'Questions about this document?' } });
const site = computed(() => usePage().props.site || {});
const consentView = typeof window !== 'undefined' && window.self !== window.top && new URLSearchParams(window.location.search).has('consent-view');
</script>

<template>
    <SeoHead :title="seoTitle" :description="seoDescription" :robots="consentView ? 'noindex,follow' : 'index,follow'" />
    <section class="legal-hero"><div class="site-container"><nav v-if="!consentView" class="breadcrumbs" aria-label="Breadcrumb"><Link href="/">Home</Link><span aria-hidden="true">/</span><span>{{ title }}</span></nav><p class="eyebrow">{{ site.short_name }} / Website information</p><h1 class="mt-5">{{ title }}</h1><p v-if="description">{{ description }}</p></div></section>
    <div class="legal-page"><div class="site-container grid gap-12 py-12 lg:grid-cols-[minmax(0,1fr)_240px] lg:gap-20 lg:py-20"><article class="legal-document"><div class="legal-document-meta">Last updated: {{ lastUpdated }}</div><slot /><section v-if="!consentView" class="legal-contact-callout"><p class="eyebrow">Let’s make it clear</p><h2 class="mt-3 text-3xl text-ink">{{ contactTitle }}</h2><p class="mt-4">Contact {{ site.name }} with questions about this website or the information in this document.</p><div class="mt-5 flex flex-wrap gap-5"><a :href="`tel:${site.phone_tel}`" class="text-link"><Icon name="phone" />{{ site.phone }}</a><a v-if="site.email" :href="`mailto:${site.email}`" class="text-link"><Icon name="mail" />{{ site.email }}</a></div><address class="mt-4 text-sm">{{ site.address }}</address></section><div v-if="!consentView" class="mt-6 flex flex-wrap gap-5"><Link href="/privacy-policy" class="text-link">Privacy</Link><Link href="/cookie-policy" class="text-link">Cookies</Link><Link href="/terms" class="text-link">Terms</Link><Link href="/contact" class="text-link">Contact our team</Link></div></article><details class="legal-toc-mobile"><summary>On this page</summary><nav class="mt-4 grid gap-3" aria-label="On this page"><a v-for="section in sections" :key="section.id" :href="`#${section.id}`">{{ section.label }}</a></nav></details><aside class="legal-toc"><p class="eyebrow">On this page</p><nav class="mt-5 grid gap-4 border-t border-border pt-5" aria-label="On this page"><a v-for="section in sections" :key="section.id" :href="`#${section.id}`">{{ section.label }}</a></nav></aside></div></div>
</template>
