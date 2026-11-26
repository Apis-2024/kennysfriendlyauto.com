<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import SeoHead from '@/Components/SeoHead.vue';
import ContactForm from '@/Components/ContactForm.vue';
import PageIntro from '@/Components/PageIntro.vue';
import Icon from '@/Components/Icon.vue';
import FaqAccordion from '@/Components/FaqAccordion.vue';
defineOptions({ layout: SiteLayout });
const props = defineProps({ information: { type: Object, required: true } });
const site = computed(() => usePage().props.site || {});
const topics = computed(() => [[props.information.subject]]);
</script>
<template>
    <SeoHead :title="information.title" :description="`${information.description} Contact ${site.name} for details.`" />
    <PageIntro :eyebrow="information.eyebrow" :title="information.title" :description="information.description" action-label="Ask about your vehicle" action-href="#inquiry" />
    <section class="buyer-highlights"><div class="site-container grid gap-7 py-9 md:grid-cols-3"><div v-for="([label, text], index) in information.highlights" :key="label" class="flex gap-4"><span class="eyebrow">0{{ index + 1 }}</span><div><p class="text-xs font-semibold text-text-muted">{{ label }}</p><p class="mt-2 text-lg font-semibold">{{ text }}</p></div></div></div></section>
    <section class="site-section bg-white"><div class="site-container buyer-editorial"><div><p class="eyebrow">The useful details</p><h2 class="heading-lg mt-5">{{ information.detail_title }}</h2><p class="body-muted mt-6">{{ information.overview }}</p><Link href="/inventory" class="text-link mt-7">Back to the vehicles <Icon name="arrow-right" /></Link></div><div class="buyer-sections"><article v-for="([title, text], index) in information.sections" :key="title"><span class="eyebrow">0{{ index + 1 }}</span><h3>{{ title }}</h3><p>{{ text }}</p></article></div></div></section>
    <section class="site-section"><div class="site-container grid gap-10 lg:grid-cols-[.8fr_1.2fr]"><div><p class="eyebrow">Before the next step</p><h2 class="heading-lg mt-4">Let’s clear<br><span class="serif-accent">things up.</span></h2></div><FaqAccordion :items="information.faqs" /></div></section>
    <section id="inquiry" class="buyer-inquiry site-section"><div class="site-container trade-form-grid"><div><p class="eyebrow">Make it a conversation</p><h2 class="heading-lg mt-5">{{ information.inquiry_title }}</h2><p class="body-muted mt-5">Include the vehicle stock number, if you know it, and the details you’d like to discuss.</p><a :href="`tel:${site.phone_tel}`" class="text-link mt-6"><Icon name="phone" />{{ site.phone }}</a></div><div class="form-sheet"><ContactForm :topics="topics" :initial-subject="information.subject" vehicle-fields /></div></div></section>
</template>
