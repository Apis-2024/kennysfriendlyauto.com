<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';
import SeoHead from '@/Components/SeoHead.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import TradeInForm from '@/Components/TradeInForm.vue';
import FaqAccordion from '@/Components/FaqAccordion.vue';
import PageIntro from '@/Components/PageIntro.vue';
defineOptions({ layout: SiteLayout });
const site = computed(() => usePage().props.site || {});
const steps = [['The basics', 'Start with the year, make, model and mileage. A VIN is useful if you have it.'], ['The bigger picture', 'Share the condition, history and anything else you think we should know.'], ['The conversation', 'Send the form and discuss your vehicle with our team. An inquiry is not a guaranteed offer or appraisal.']];
const faqs = [['Do I need to choose my next car first?', 'You can send your vehicle details while you are still exploring your options.'], ['Is the online form a final appraisal?', 'No. Vehicle condition, an in-person review and other information may affect any later discussion.'], ['What should I include?', 'Year, make, model, current mileage, condition and your contact details. Include a VIN or additional notes when available.']];
</script>
<template>
    <SeoHead :title="`Sell or Trade in ${site.city}, ${site.state}`" :description="`Share your current vehicle details with ${site.name}. Start a conversation about your car and explore your next move.`" />
    <PageIntro eyebrow="What you drive today. What comes next." title="A new chapter for your current car." description="Thinking about a change? Tell us about your vehicle and let’s start with the details." action-label="Tell us about your car" action-href="#trade-in-request" />
    <section class="site-section bg-white"><div class="site-container"><div class="section-header"><h2 class="heading-lg">Your car has<br>a <span class="serif-accent">story.</span></h2><p class="body-muted max-w-sm">Give us the useful details. You can keep exploring the inventory while we start the conversation.</p></div><div class="values-grid"><article v-for="(step, index) in steps" :key="step[0]"><span class="eyebrow">0{{ index + 1 }}</span><h3>{{ step[0] }}</h3><p>{{ step[1] }}</p></article></div></div></section>
    <section id="trade-in-request" class="site-section"><div class="site-container trade-form-grid"><div><p class="eyebrow">A practical first step</p><h2 class="heading-lg mt-5">Tell us<br><span class="serif-accent">the story.</span></h2><p class="body-muted mt-6 max-w-sm">Share the information you know. Your request starts a discussion with {{ site.name }} about your vehicle and the next steps.</p><Link href="/inventory" class="text-link mt-7">Thinking about your next drive? <Icon name="arrow-right" /></Link></div><div class="form-sheet"><TradeInForm /></div></div></section>
    <section class="site-section border-t border-border bg-white"><div class="site-container grid gap-10 lg:grid-cols-[.8fr_1.2fr]"><div><p class="eyebrow">Before you send</p><h2 class="heading-lg mt-4">A few <span class="serif-accent">answers.</span></h2></div><FaqAccordion :items="faqs" /></div></section>
</template>
