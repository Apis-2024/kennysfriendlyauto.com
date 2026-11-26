<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import SeoHead from '@/Components/SeoHead.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import VehicleCard from '@/Components/VehicleCard.vue';
import Reveal from '@/Components/Reveal.vue';
import MapEmbed from '@/Components/MapEmbed.vue';
import FaqAccordion from '@/Components/FaqAccordion.vue';
import { dealerSchema } from '@/Services/dealerSchema';

defineOptions({ layout: SiteLayout });
const props = defineProps({ featuredVehicles: { type: Array, default: () => [] }, vehicleCategories: { type: Array, default: () => [] } });
const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal');
const categoryNames = { sedan: 'Sedans', suv: 'SUVs', truck: 'Trucks', coupe: 'Coupes', hatchback: 'Hatchbacks', van: 'Vans', wagon: 'Wagons', convertible: 'Convertibles' };
const steps = [
    ['01', 'Find your kind of car.', 'A daily commute, a weekend away, a little more room. Start with what your life calls for.'],
    ['02', 'Get into the details.', 'Explore the photos, mileage and specifications. Put a few possibilities side by side.'],
    ['03', 'Let’s talk it through.', 'Ask about the vehicle that caught your eye. We’re a call or a message away.'],
];
const faqs = computed(() => [
    ['Where can I find Kenny’s?', `Visit us at ${site.value.address}. Call before you travel to confirm the vehicle you want to see.`],
    ['How do I ask about a car?', 'Open any listing and select Ask About This Vehicle. Your message will include the vehicle details so we know where to start.'],
    ['What payment is required?', site.value.financing_notice],
    ['What should I check before buying?', 'Confirm availability, review the vehicle information, and ask for the Buyers Guide and purchase documents. Any coverage or return terms should be confirmed in writing.'],
]);
const schema = computed(() => ({ '@context': 'https://schema.org', ...dealerSchema(site.value) }));
</script>

<template>
    <SeoHead :title="`Pre-Owned Vehicles in ${site.city}, ${site.state}`" :description="`Find your next drive at ${site.name} in ${site.city}, New York. Browse current pre-owned vehicles, explore the details and start a friendly conversation.`" :schema="schema" />
    <section class="kenny-hero">
        <div class="site-container hero-grid">
            <div class="hero-copy">
                <p class="eyebrow"><span class="status-dot"></span> Your local stop · {{ site.city }}, {{ site.state }}</p>
                <h1>Used cars in<br><span class="hero-word">{{ site.city }}, {{ site.state }}.</span></h1>
                <p class="hero-description">Browse available vehicles, compare prices and specifications, and contact {{ site.name }} about the car you want.</p>
                <div class="mt-8 flex flex-wrap gap-3"><Link href="/inventory" class="btn-primary">Browse inventory <Icon name="arrow-right" /></Link><button type="button" class="btn-secondary" @click="openContactModal({ source: 'hero' })">Contact us</button></div>
                <p class="hero-footnote font-semibold">{{ site.financing_notice }}</p>
            </div>
            <div class="hero-visual">
                <picture><source media="(max-width: 767px)" srcset="/images/kennys/open-road-800.webp"><img src="/images/kennys/open-road-1600.webp" srcset="/images/kennys/open-road-800.webp 800w, /images/kennys/open-road-1600.webp 1600w" sizes="(min-width: 1024px) 48vw, 100vw" alt="Silver Toyota Land Cruiser beside a wooded road at sunset" width="1600" height="1067" fetchpriority="high" decoding="async"></picture>
                <div class="hero-photo-note"><span>The next chapter</span><strong>Looks good on you.</strong></div>
                <span class="hero-seal" aria-hidden="true">A FRIENDLY<br><b>hello.</b><br>STARTS HERE ↗</span>
                <div class="hero-photo-bottom"><span>More road ahead.</span><span>01 / Explore</span></div>
            </div>
        </div>
    </section>
    <section class="discovery-rail" aria-label="Start your vehicle search"><div class="site-container discovery-inner"><p><span class="eyebrow">Make yourself at home.</span><strong>What’s your next move?</strong></p><div class="flex flex-wrap gap-2"><Link href="/inventory" class="discovery-link">All vehicles <Icon name="arrow-right" /></Link><Link v-for="category in vehicleCategories" :key="category.type" :href="`/inventory?body_type=${encodeURIComponent(category.type)}`" class="discovery-link">{{ categoryNames[category.type] || category.type }} <span>{{ category.count }}</span></Link></div></div></section>

    <section class="site-section"><div class="site-container">
        <div class="section-header"><div><p class="eyebrow">Worth a closer look</p><h2 class="heading-lg mt-4">Featured inventory</h2></div><div class="max-w-sm"><p class="body-muted">View vehicle prices, photos and specifications. Contact us to confirm availability.</p><Link href="/inventory" class="text-link mt-5">Explore all vehicles <Icon name="arrow-right" /></Link></div></div>
        <div v-if="featuredVehicles.length" class="grid gap-x-7 gap-y-10 sm:grid-cols-2 xl:grid-cols-3"><Reveal v-for="vehicle in featuredVehicles" :key="vehicle.id"><VehicleCard :vehicle="vehicle" /></Reveal></div>
        <div v-else class="inventory-empty"><h3 class="text-2xl font-bold">Let’s talk about what you’re looking for.</h3><p class="mt-4 body-muted">There are no featured listings to show right now. Check the full inventory or ask us about current availability.</p><Link href="/inventory" class="btn-dark mt-6">Browse inventory <Icon name="arrow-right" /></Link></div>
    </div></section>

    <section class="friendly-section"><div class="site-container friendly-grid">
        <Reveal><p class="eyebrow">A little local. A lot more personal.</p><h2 class="heading-lg mt-5">Cars bring<br>us together.<br><span class="serif-accent">People come first.</span></h2></Reveal>
        <div class="friendly-copy"><span class="friendly-symbol" aria-hidden="true">↗</span><p class="text-xl leading-8">Big decisions feel better when you have someone to talk to.</p><p class="mt-5 leading-8 text-white/75">At {{ site.name }}, your search can start right here, at your own pace. Explore a listing, make a shortlist, and bring us the questions that matter to you.</p><p class="mt-5 leading-8 text-white/75">Find us in {{ site.city }}, New York. We’d be glad to hear what you have in mind.</p><Link href="/about" class="text-link mt-7">A little about Kenny’s <Icon name="arrow-right" /></Link></div>
    </div></section>

    <section class="site-section bg-white"><div class="site-container journey-grid"><div><p class="eyebrow">From browsing to “that’s the one”</p><h2 class="heading-lg mt-4">Your pace.<br>Your <span class="serif-accent">possibilities.</span></h2><Link href="/our-team" class="text-link mt-7">Start with a conversation <Icon name="arrow-right" /></Link></div><div class="journey-list"><Reveal v-for="step in steps" :key="step[0]"><article><span>{{ step[0] }}</span><div><h3>{{ step[1] }}</h3><p>{{ step[2] }}</p></div><Icon name="arrow-right" /></article></Reveal></div></div></section>

    <section class="road-banner"><picture><source media="(max-width: 767px)" srcset="/images/kennys/from-the-drivers-seat-800.webp"><img src="/images/kennys/from-the-drivers-seat-1600.webp" srcset="/images/kennys/from-the-drivers-seat-800.webp 800w, /images/kennys/from-the-drivers-seat-1600.webp 1600w" sizes="100vw" alt="An open country road seen from the driver’s seat" width="1600" height="1061" loading="lazy"></picture><div class="site-container road-banner-copy"><p class="eyebrow">For the everyday. And the getaways.</p><h2>Life has places<br>to <span class="serif-accent">take you.</span></h2><Link href="/inventory" class="btn-light mt-8">Find a car for your kind of life <Icon name="arrow-right" /></Link></div></section>

    <section class="site-section"><div class="site-container grid gap-12 lg:grid-cols-[.8fr_1.2fr]"><div><p class="eyebrow">A few good questions</p><h2 class="heading-lg mt-4">Good to know.<br><span class="serif-accent">Easy to ask.</span></h2><p class="body-muted mt-5 max-w-sm">Every search is a little different. If you don’t see your answer here, let’s talk.</p><button class="text-link mt-6" type="button" @click="openContactModal({ source: 'home_faq' })">Ask us a question <Icon name="arrow-right" /></button></div><FaqAccordion :items="faqs" /></div></section>

    <section class="location-section"><div class="site-container location-grid"><div class="location-copy"><p class="eyebrow">Right here in {{ site.city }}</p><h2 class="heading-lg mt-4">Your next stop?<br><span class="serif-accent">Come say hello.</span></h2><address class="mt-7 not-italic leading-7">{{ site.address }}</address><a :href="`tel:${site.phone_tel}`" data-track-source="location" class="mt-5 block text-2xl font-semibold">{{ site.phone }}</a><a :href="`mailto:${site.email}`" class="mt-3 block break-all text-sm">{{ site.email }}</a><p v-if="site.business_hours" class="mt-4 text-sm">{{ site.business_hours }}</p><a :href="site.maps_url" target="_blank" rel="noopener" class="btn-dark mt-7">Get directions <Icon name="external-link" /></a></div><div class="location-map"><MapEmbed :src="site.maps_embed_url" :title="`Map to ${site.name} at ${site.address}`" /></div></div></section>
</template>
