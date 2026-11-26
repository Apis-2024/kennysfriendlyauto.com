<script setup>
import { computed, inject } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import SeoHead from '@/Components/SeoHead.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import MapEmbed from '@/Components/MapEmbed.vue';
import PageIntro from '@/Components/PageIntro.vue';
defineOptions({ layout: SiteLayout });
const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal');
</script>
<template>
    <SeoHead :title="`Say Hello in ${site.city}, ${site.state}`" :description="`Contact ${site.name}. Call ${site.phone}, send a message or get directions to ${site.address}.`" />
    <PageIntro eyebrow="We’d like to hear from you" title="It starts with a hello." description="A question about a car. A plan for a visit. Whatever’s on your mind, there’s a friendly way to get in touch." />
    <section class="site-section"><div class="site-container contact-grid"><div class="contact-message"><span class="large-asterisk" aria-hidden="true">✳</span><h2 class="heading-lg mt-6">Let’s talk<br><span class="serif-accent">cars. Or plans.</span></h2><p class="body-muted mt-5 max-w-md">Tell us what caught your eye, or what you’re hoping to find. Use our secure contact form to send your details and questions.</p><button class="btn-primary mt-7" type="button" @click="openContactModal({ source: 'contact' })">Send us a message <Icon name="arrow-right" /></button></div><div class="contact-directory"><a :href="`tel:${site.phone_tel}`"><span class="eyebrow">01 / Give us a call</span><strong>{{ site.phone }}</strong><Icon name="arrow-right" /></a><a :href="`mailto:${site.email}`"><span class="eyebrow">02 / Drop us a line</span><strong class="break-all">{{ site.email }}</strong><Icon name="arrow-right" /></a><a :href="site.maps_url" target="_blank" rel="noopener"><span class="eyebrow">03 / Make your way here</span><strong>{{ site.address }}</strong><Icon name="external-link" /></a><p v-if="site.business_hours" class="mt-6 body-muted">{{ site.business_hours }}</p></div></div></section>
    <section class="contact-map-section"><div class="site-container"><div class="mb-7 flex flex-wrap items-end justify-between gap-5"><div><p class="eyebrow">Find us in {{ site.city }}</p><h2 class="mt-3 text-3xl font-semibold">A little closer to your next drive.</h2></div><a :href="site.maps_url" target="_blank" rel="noopener" class="text-link">Get directions <Icon name="external-link" /></a></div><div class="contact-map"><MapEmbed :src="site.maps_embed_url" :title="`Map to ${site.name} at ${site.address}`" /></div><p class="mt-5 text-sm text-text-muted">Call before your visit to confirm availability and a convenient time.</p></div></section>
</template>
