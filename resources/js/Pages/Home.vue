<script setup>
import { computed, inject, reactive } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import SeoHead from '@/Components/SeoHead.vue';
import Icon from '@/Components/Icon.vue';
import VehicleCard from '@/Components/VehicleCard.vue';
import GoogleReviewsSection from '@/Components/GoogleReviewsSection.vue';
import LocationSection from '@/Components/LocationSection.vue';

defineOptions({ layout: SiteLayout });

const props = defineProps({
    totalVehicles: { type: Number, default: 0 },
    featuredVehicles: { type: Array, default: () => [] },
    vehicleCategories: { type: Array, default: () => [] },
    googleReviews: { type: Object, default: () => ({ status: 'fallback', reviews: [] }) },
    makes: { type: Array, default: () => [] },
    models: { type: Array, default: () => [] },
    years: { type: Array, default: () => [] },
    catalogPreview: { type: Boolean, default: false },
});

const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal');
const hasInventory = computed(() => props.featuredVehicles.length > 0);
const inventoryPath = computed(() => props.catalogPreview ? '/catalog-preview/inventory' : '/inventory');
const search = reactive({ q: '', make: '', model: '', year_from: '', year_to: '', price_min: '', price_max: '', body_type: '' });
const filteredModels = computed(() => props.models.filter((model) => !search.make || model.make_slug === search.make));
const bodyOptionLabels = {
    sedan: 'Sedan', suv: 'SUV', truck: 'Truck', coupe: 'Coupe', hatchback: 'Hatchback',
    van: 'Van', wagon: 'Wagon', convertible: 'Convertible',
};
const submitSearch = () => router.get(inventoryPath.value, Object.fromEntries(
    Object.entries(search).filter(([, value]) => value !== '' && value !== null),
));
const schema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'AutoDealer',
    name: site.value.name,
    url: `https://${site.value.domain}`,
    telephone: site.value.phone_tel,
    openingHoursSpecification: (site.value.opening_hours || []).map((hours) => ({
        '@type': 'OpeningHoursSpecification',
        dayOfWeek: hours.days,
        opens: hours.opens,
        closes: hours.closes,
    })),
    address: {
        '@type': 'PostalAddress',
        streetAddress: site.value.address?.split(',')[0],
        addressLocality: site.value.city,
        addressRegion: site.value.state,
        postalCode: site.value.zip,
        addressCountry: 'US',
    },
}));
</script>

<template>
    <SeoHead
        :title="`Used Cars in ${site.city}, ${site.state}`"
        :description="`Browse used cars, trucks, and SUVs at ${site.name} in ${site.city}, ${site.state}. See current listings and contact us about the vehicle that fits.`"
        image="/images/kennys/open-road-1600.webp"
        :schema="schema"
        :robots="catalogPreview ? 'noindex,nofollow' : 'index,follow'"
    />

    <section class="kenny-home-hero">
        <div class="site-container kenny-home-hero-grid">
            <div class="kenny-home-intro">
                <p class="kenny-home-locale"><span class="kenny-home-locale-mark" aria-hidden="true">K</span> {{ site.city }}, {{ site.state_name }}</p>
                <h1>Your next car<br><em>starts here.</em><br>Take a look.</h1>
                <p class="kenny-home-intro-text">See what's available, check the details, and make a short list. When a car catches your eye, call us and we'll talk it through.</p>
                <div class="kenny-home-actions">
                    <Link :href="inventoryPath" class="btn-primary">Explore the inventory <Icon name="arrow-right" /></Link>
                    <a :href="`tel:${site.phone_tel}`" class="kenny-home-call" data-track-source="home_hero"><Icon name="phone" /> {{ site.phone }}</a>
                </div>
                <div class="kenny-home-intro-bottom"><span>Used cars, right here in town</span><span>{{ site.city }}, {{ site.state }}</span></div>
            </div>
            <div class="kenny-home-image-wrap">
                <picture class="kenny-home-image">
                    <source media="(max-width: 767px)" srcset="/images/kennys/open-road-800.webp">
                    <img src="/images/kennys/open-road-1600.webp" srcset="/images/kennys/open-road-800.webp 800w, /images/kennys/open-road-1600.webp 1600w" sizes="(max-width: 767px) 100vw, 50vw" alt="Silver Subaru parked beside a wooded road" width="1600" height="1067" fetchpriority="high" decoding="async">
                </picture>
                <div class="kenny-home-image-note"><span>Find a car for your road</span><strong>A fresh set of keys<br>looks good on you.</strong></div>
            </div>
        </div>
    </section>

    <section class="kenny-home-search" aria-label="Find a vehicle">
        <div class="site-container">
            <form v-if="hasInventory" class="dealer-search-form kenny-home-search-form" @submit.prevent="submitSearch">
                <div class="dealer-search-heading"><strong>Start your search</strong><span>Find what's on the lot</span></div>
                <label><span>Keyword or stock #</span><input v-model="search.q" type="search" maxlength="120" placeholder="Make, model, stock #" class="form-input-dark"></label>
                <label><span>Make</span><select v-model="search.make" class="form-select-dark" @change="search.model = ''"><option value="">All makes</option><option v-for="make in makes" :key="make.slug" :value="make.slug">{{ make.name }}</option></select></label>
                <label><span>Model</span><select v-model="search.model" class="form-select-dark" :disabled="!search.make"><option value="">{{ search.make ? 'All models' : 'Choose a make' }}</option><option v-for="model in filteredModels" :key="model.slug" :value="model.slug">{{ model.name }}</option></select></label>
                <label><span>Year</span><select v-model="search.year_from" class="form-select-dark"><option value="">Any year</option><option v-for="year in years" :key="year" :value="year">{{ year }}</option></select></label>
                <label><span>Max price</span><input v-model="search.price_max" type="number" min="0" step="500" placeholder="Any" class="form-input-dark"></label>
                <label><span>Style</span><select v-model="search.body_type" class="form-select-dark"><option value="">All styles</option><option v-for="category in vehicleCategories" :key="category.type" :value="category.type">{{ bodyOptionLabels[category.type] || category.type }}</option></select></label>
                <button type="submit" class="btn-primary"><Icon name="search" /> Find cars</button>
            </form>
            <div v-else class="kenny-home-search-empty">
                <div><span>Have a certain car in mind?</span><strong>Let's hear what you're looking for.</strong></div>
                <button type="button" class="btn-primary" @click="openContactModal({ source: 'home_empty_inventory' })">Get in touch <Icon name="arrow-right" /></button>
            </div>
        </div>
    </section>

    <section class="kenny-home-inventory site-section">
        <div class="site-container">
            <div class="kenny-home-section-head">
                <div><p class="dealer-kicker">Current inventory</p><h2>See what catches your eye.</h2><p>Browse the photos, prices, mileage, and details before you visit.</p></div>
                <Link :href="inventoryPath" class="text-link">View the full inventory <Icon name="arrow-right" /></Link>
            </div>
            <form v-if="hasInventory" class="kenny-home-quick-filter" aria-label="Search available vehicles" @submit.prevent="submitSearch">
                <div class="kenny-home-quick-filter-head">
                    <div><span class="eyebrow">Find your fit</span><h3>Search the lot</h3></div>
                    <p>Choose a few details and see the matching vehicles.</p>
                </div>
                <div class="kenny-home-quick-filter-fields">
                    <label><span>Body style</span><select v-model="search.body_type" class="form-select-dark"><option value="">Any style</option><option v-for="category in vehicleCategories" :key="category.type" :value="category.type">{{ bodyOptionLabels[category.type] || category.type }}</option></select></label>
                    <label><span>Make</span><select v-model="search.make" class="form-select-dark" @change="search.model = ''"><option value="">Any make</option><option v-for="make in makes" :key="make.slug" :value="make.slug">{{ make.name }}</option></select></label>
                    <label><span>Model</span><select v-model="search.model" class="form-select-dark" :disabled="!search.make"><option value="">{{ search.make ? 'Any model' : 'Choose a make' }}</option><option v-for="model in filteredModels" :key="model.slug" :value="model.slug">{{ model.name }}</option></select></label>
                    <fieldset class="kenny-home-quick-range"><legend>Year</legend><label><span>From</span><input v-model="search.year_from" type="number" min="1900" max="2100" inputmode="numeric" placeholder="From" class="form-input-dark"></label><label><span>To</span><input v-model="search.year_to" type="number" min="1900" max="2100" inputmode="numeric" placeholder="To" class="form-input-dark"></label></fieldset>
                    <fieldset class="kenny-home-quick-range"><legend>Price</legend><label><span>Min $</span><input v-model="search.price_min" type="number" min="0" step="500" inputmode="numeric" placeholder="Min" class="form-input-dark"></label><label><span>Max $</span><input v-model="search.price_max" type="number" min="0" step="500" inputmode="numeric" placeholder="Max" class="form-input-dark"></label></fieldset>
                    <button type="submit" class="btn-primary"><Icon name="search" /> Show vehicles</button>
                </div>
            </form>
            <div v-if="featuredVehicles.length" class="vehicle-grid">
                <VehicleCard v-for="vehicle in featuredVehicles" :key="vehicle.id" :vehicle="vehicle" :base-path="inventoryPath" />
            </div>
            <div v-else class="kenny-home-inventory-empty">
                <span class="kenny-home-empty-number">01 /</span>
                <div><h3>Checking for a car?</h3><p>There are no active listings here today. Call first and tell us what you're after before you make the drive.</p></div>
                <a :href="`tel:${site.phone_tel}`" class="btn-dark" data-track-source="home_empty_inventory"><Icon name="phone" /> Call {{ site.phone }}</a>
            </div>
        </div>
    </section>

    <section class="kenny-home-process">
        <div class="site-container kenny-home-process-grid">
            <div class="kenny-home-process-intro"><p class="dealer-kicker">From browsing to visiting</p><h2>Shop at<br>your pace.</h2><p>Start with the listings and take your time with the details. We're here when you want to ask a question or see a car.</p></div>
            <ol class="kenny-home-process-list">
                <li><span>01</span><div><h3>See what's here</h3><p>Use make, year, price, and body style to narrow down the current selection.</p></div></li>
                <li><span>02</span><div><h3>Check the car</h3><p>Look through photos, mileage, features, and the information in each listing.</p></div></li>
                <li><span>03</span><div><h3>Make a plan</h3><p>Call or send a message about the car. Check that it's still available before heading over.</p></div></li>
            </ol>
        </div>
    </section>

    <section class="kenny-home-about site-section">
        <div class="site-container kenny-home-about-grid">
            <div><p class="dealer-kicker">Here in {{ site.city }}</p><h2>Come see it<br>for yourself.</h2><p>We'd be glad to hear what you're looking for. Browse from home, bring your questions, and reach out before visiting to check on the car you want to see.</p><div class="kenny-home-about-links"><Link href="/about" class="btn-secondary">Get to know us <Icon name="arrow-right" /></Link><button type="button" class="btn-dark" @click="openContactModal({ source: 'home_about' })">Ask a question</button></div></div>
            <div class="kenny-home-visit-card"><span class="kenny-home-card-label">Find us in {{ site.city }}</span><h3>Stop in or say hello.</h3><address>{{ site.address }}</address><a :href="`tel:${site.phone_tel}`" data-track-source="home_about" class="kenny-home-visit-phone">{{ site.phone }}</a><p v-if="site.business_hours">{{ site.business_hours }}</p><a :href="site.maps_directions_url || site.maps_url" target="_blank" rel="noopener noreferrer" class="kenny-home-directions">Plan your route <Icon name="external-link" /></a></div>
        </div>
    </section>

    <GoogleReviewsSection :google-reviews="googleReviews" />
    <LocationSection />
</template>
