<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import SeoHead from '@/Components/SeoHead.vue';
import MapEmbed from '@/Components/MapEmbed.vue';
import Icon from '@/Components/Icon.vue';

defineOptions({ layout: SiteLayout });

const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal', null);
const teamPreview = computed(() => (Array.isArray(site.value.team) ? site.value.team.slice(0, 4) : []));

const offerings = [
    {
        icon: 'car',
        title: 'Pre-owned vehicles',
        text: 'Browse the available cars, trucks, and SUVs shown in the current inventory.',
    },
    {
        icon: 'phone',
        title: 'Direct local contact',
        text: 'Call or send a message when you want help with a vehicle or plan to visit the dealership.',
    },
    {
        icon: 'check',
        title: 'Your preferred language',
        text: 'Choose a preferred contact language when you send an inquiry.',
    },
    {
        icon: 'shield',
        title: 'Purchase information',
        text: 'Ask for the Buyers Guide and written terms that apply to the specific vehicle before buying.',
    },
];

const purchaseSteps = [
    {
        title: 'Find a vehicle',
        text: 'Browse online or contact our team with the type of car, truck, or SUV you need.',
    },
    {
        title: 'Ask questions',
        text: 'Call or send an inquiry about the vehicle, pricing, features, or a convenient time to visit.',
    },
    {
        title: 'See it in person',
        text: 'Visit the dealership during business hours and look over the vehicle and its Buyers Guide.',
    },
    {
        title: 'Review and purchase',
        text: 'Review the written terms for the vehicle and keep your signed purchase documents.',
    },
];
</script>

<template>
    <SeoHead
        :title="`About ${site.name} in ${site.city}, ${site.state}`"
        :description="`Learn about ${site.name} in ${site.city}, ${site.state_name}. Browse vehicles, ask questions, and plan a visit.`"
    />

    <!-- Editorial About Header (distinct from generic PageBanner) -->
    <section class="about-editorial-hero">
        <div class="site-container about-editorial-grid">
            <div>
                <nav class="breadcrumbs" aria-label="Breadcrumb">
                    <Link href="/">Home</Link>
                    <span aria-hidden="true">/</span>
                    <span>About Us</span>
                </nav>
                <p class="dealer-kicker">Independent used car dealer in {{ site.city }}, {{ site.state }}</p>
                <h1>About {{ site.name }}</h1>
                <p class="about-hero-lead">
                    Browse available vehicles, take a closer look at the details, and call us when you want to talk through your options.
                </p>
                <div class="button-row">
                    <Link href="/inventory" class="btn-primary">Browse Inventory <Icon name="arrow-right" /></Link>
                    <a :href="`tel:${site.phone_tel}`" class="btn-secondary" data-track-source="about"><Icon name="phone" /> {{ site.phone }}</a>
                    <button v-if="openContactModal" type="button" class="btn-dark" @click="openContactModal({ source: 'about' })">Ask a Question</button>
                </div>
            </div>

            <div class="about-hero-location">
                <div class="about-hero-location-topline">
                    <span><Icon name="pin" /> Find us in {{ site.city }}</span>
                    <strong>{{ site.name }}</strong>
                </div>
                <MapEmbed :src="site.maps_embed_url || ''" :title="`${site.name} location in ${site.city}`" />
            </div>
        </div>
    </section>

    <!-- Shopping With Us -->
    <section class="site-section about-local-section">
        <div class="site-container about-shopping-grid">
            <figure class="about-shopping-photo">
                <img src="/images/kennys/weekend-drive-1600.webp" srcset="/images/kennys/weekend-drive-800.webp 800w, /images/kennys/weekend-drive-1600.webp 1600w" sizes="(max-width: 1024px) 100vw, 48vw" alt="SUV traveling on a road after dark" width="1600" height="1067" loading="lazy" decoding="async">
            </figure>
            <div class="about-local-copy">
                <p class="dealer-kicker">Shopping with us</p>
                <h2>Find Your Next Vehicle</h2>
                <p>Start with the current inventory, then call or send a message when a vehicle catches your eye. We can answer questions and help you plan a weekday visit.</p>
                <ul class="about-shopping-list">
                    <li><Icon name="check" /> Clear vehicle information and pricing</li>
                    <li><Icon name="check" /> Direct help by phone or online inquiry</li>
                    <li><Icon name="check" /> A preferred contact language in the inquiry form</li>
                    <li><Icon name="check" /> A chance to review written vehicle terms</li>
                </ul>
                <div class="about-local-callout">
                    <Icon name="clock" />
                    <div>
                        <strong>Plan your visit</strong>
                        <p>{{ site.business_hours }} Call <a :href="`tel:${site.phone_tel}`" data-track-source="about">{{ site.phone }}</a> with questions.</p>
                    </div>
                </div>
                <Link href="/inventory" class="btn-primary">Browse Inventory <Icon name="arrow-right" /></Link>
            </div>
        </div>
    </section>

    <!-- What We Offer -->
    <section class="site-section about-offerings-section">
        <div class="site-container">
            <div class="dealer-section-head">
                <div>
                    <p class="dealer-kicker">What we offer</p>
                    <h2>What We Offer</h2>
                </div>
                <p class="about-section-note">Call before visiting to confirm availability.</p>
            </div>
            <div class="about-offerings-grid">
                <article v-for="item in offerings" :key="item.title" class="about-offering-card">
                    <span class="about-offering-icon"><Icon :name="item.icon" /></span>
                    <h3>{{ item.title }}</h3>
                    <p>{{ item.text }}</p>
                </article>
            </div>
        </div>
    </section>

    <!-- How to Purchase -->
    <section class="site-section about-steps-section">
        <div class="site-container">
            <div class="dealer-section-head">
                <div>
                    <p class="dealer-kicker">How to purchase</p>
                    <h2>A simple path from shopping to purchase.</h2>
                </div>
                <Link href="/inventory" class="text-link">Start in Inventory <Icon name="arrow-right" /></Link>
            </div>
            <ol class="about-steps-grid">
                <li v-for="item in purchaseSteps" :key="item.title" class="about-step-item">
                    <h3>{{ item.title }}</h3>
                    <p>{{ item.text }}</p>
                </li>
            </ol>
        </div>
    </section>

    <!-- Meet Our Team Preview -->
    <section v-if="teamPreview.length" class="site-section about-team-preview">
        <div class="site-container">
            <div class="dealer-section-head">
                <div>
                    <p class="dealer-kicker">Meet our team</p>
                    <h2>Meet Our Team</h2>
                </div>
                <Link href="/our-team" class="btn-secondary">View Our Team <Icon name="arrow-right" /></Link>
            </div>
            <div class="about-team-strip">
                <article v-for="member in teamPreview" :key="member.name" class="about-team-mini">
                    <img :src="member.image" :alt="site.team_demo ? `Illustrative portrait for ${member.name}` : `${member.name}, ${member.role} at ${site.name}`" width="640" height="800" loading="lazy" decoding="async">
                    <div>
                        <p class="team-card-role">{{ member.role }}</p>
                        <h3>{{ member.name }}</h3>
                    </div>
                </article>
            </div>
        </div>
    </section>

</template>
