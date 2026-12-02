<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import SeoHead from '@/Components/SeoHead.vue';
import Icon from '@/Components/Icon.vue';
import VehicleCard from '@/Components/VehicleCard.vue';
import VehicleGallery from '@/Components/VehicleGallery.vue';
import SectionHeading from '@/Components/SectionHeading.vue';
import FaqAccordion from '@/Components/FaqAccordion.vue';
import { trackVehicleView } from '@/Services/metaTracking';

defineOptions({ layout: SiteLayout });

const props = defineProps({
    vehicle: { type: Object, required: true },
    relatedVehicles: { type: Array, default: () => [] },
    catalogPreview: { type: Boolean, default: false },
});

const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal');
const inventoryPath = computed(() => props.catalogPreview ? '/catalog-preview/inventory' : '/inventory');
const homePath = computed(() => props.catalogPreview ? '/catalog-preview' : '/');

const openInquiry = () =>
    openContactModal({
        source: 'vehicle_detail',
        vehicle: { id: props.vehicle.id, name: props.vehicle.name },
        preview: props.catalogPreview,
    });

const gallery = computed(() => {
    const images = props.vehicle.main_image
        ? [{ url: props.vehicle.main_image, alt: props.vehicle.name }]
        : [];
    for (const image of props.vehicle.images || []) {
        if (image.url && !images.some((item) => item.url === image.url)) {
            images.push({ url: image.url, alt: image.alt || props.vehicle.name });
        }
    }
    return images;
});

const displayValue = (value) => (value ? String(value).replace(/_/g, ' ') : '');

const stockNumber = computed(() =>
    props.vehicle.stock_number && !props.vehicle.is_demo ? `#${String(props.vehicle.stock_number).replace(/^#/, '')}` : null,
);

const featuresExpanded = ref(false);
const canToggleFeatures = computed(() => (props.vehicle.features?.length || 0) > 8);
const visibleFeatures = computed(() =>
    featuresExpanded.value || !canToggleFeatures.value
        ? props.vehicle.features || []
        : (props.vehicle.features || []).slice(0, 8),
);

const specs = computed(() =>
    [
        ['Condition', props.vehicle.condition],
        ['Mileage', props.vehicle.mileage === '-' ? null : props.vehicle.mileage],
        ['Transmission', props.vehicle.transmission],
        ['Drivetrain', props.vehicle.drivetrain],
        ['Engine', props.vehicle.engine],
        ['Body style', props.vehicle.body_type],
        ['Fuel type', props.vehicle.fuel_type],
        ['Exterior color', props.vehicle.exterior_color],
        ['Interior color', props.vehicle.interior_color],
        ['Stock number', stockNumber.value],
    ].filter(([, value]) => value),
);

const keySpecs = computed(() =>
    specs.value.filter(([label]) =>
        ['Mileage', 'Transmission', 'Drivetrain', 'Engine', 'Body style', 'Condition'].includes(label),
    ),
);

const faqs = [
    [
        'What should I confirm before visiting?',
        'Call or send an inquiry to confirm availability, current pricing, and any vehicle details important to you before making the trip.',
    ],
    [
        'How do I pay for a vehicle?',
        'Direct Purchase Only - Full Payment Required at Time of Sale.',
    ],
    [
        'Does this vehicle qualify for the warranty or guarantee?',
        'Qualifying vehicles include a 90-day / 3,000-mile limited warranty and a 72-hour / 250-mile guarantee. Ask our team for the written terms and Buyers Guide applicable to this specific vehicle.',
    ],
];

const origin = computed(() => `https://${site.value.domain}`);

const schema = computed(() => ({
    '@context': 'https://schema.org',
    '@graph': [
        {
            '@type': 'Vehicle',
            name: props.vehicle.name,
            image: gallery.value
                .filter((image) => !image.url.includes('/product-placeholder.'))
                .map((image) => image.url),
            vehicleModelDate: props.vehicle.year,
            ...(props.vehicle.mileage && props.vehicle.mileage !== '-'
                ? {
                      mileageFromOdometer: {
                          '@type': 'QuantitativeValue',
                          value: Number(String(props.vehicle.mileage).replace(/[^\d]/g, '')),
                          unitCode: 'SMI',
                      },
                  }
                : {}),
            ...(!props.vehicle.is_demo && !props.vehicle.price_on_request && props.vehicle.raw_price !== null
                ? {
                      offers: {
                          '@type': 'Offer',
                          url: `${origin.value}/inventory/${props.vehicle.slug}`,
                          price: props.vehicle.raw_price,
                          priceCurrency: 'USD',
                          availability: 'https://schema.org/InStock',
                          seller: {
                              '@type': 'AutoDealer',
                              name: site.value.name,
                              telephone: site.value.phone_tel,
                              address: {
                                  '@type': 'PostalAddress',
                                  streetAddress: site.value.address?.split(',')[0],
                                  addressLocality: site.value.city,
                                  addressRegion: site.value.state,
                                  postalCode: site.value.zip,
                                  addressCountry: 'US',
                              },
                          },
                      },
                  }
                : {}),
        },
        {
            '@type': 'BreadcrumbList',
            itemListElement: [
                { '@type': 'ListItem', position: 1, name: 'Home', item: origin.value },
                { '@type': 'ListItem', position: 2, name: 'Inventory', item: `${origin.value}/inventory` },
                {
                    '@type': 'ListItem',
                    position: 3,
                    name: props.vehicle.name,
                    item: `${origin.value}/inventory/${props.vehicle.slug}`,
                },
            ],
        },
    ],
}));

const trackView = () => trackVehicleView(props.vehicle);
onMounted(() => {
    window.addEventListener('meta-pixel-ready', trackView);
    trackView();
});
onBeforeUnmount(() => window.removeEventListener('meta-pixel-ready', trackView));
watch(() => props.vehicle.id, trackView);
</script>

<template>
    <SeoHead
        :title="vehicle.seo_title"
        :description="vehicle.seo_description"
        :image="vehicle.main_image"
        type="product"
        :schema="schema"
        :robots="catalogPreview ? 'noindex,nofollow' : 'index,follow'"
    />

    <!-- Vehicle Masthead -->
    <section class="vehicle-masthead">
        <div class="site-container">
            <nav class="breadcrumbs" aria-label="Breadcrumb">
                <Link :href="homePath">Home</Link>
                <span aria-hidden="true">/</span>
                <Link :href="inventoryPath">Inventory</Link>
                <span aria-hidden="true">/</span>
                <span>{{ vehicle.name }}</span>
            </nav>

            <div class="vehicle-title-row">
                <div>
                    <div class="vehicle-meta-badges">
                        <span class="vehicle-badge-condition">{{ vehicle.condition || 'Pre-Owned' }}</span>
                        <span v-if="stockNumber" class="vehicle-badge-stock">Stock {{ stockNumber }}</span>
                        <span v-if="vehicle.body_type" class="vehicle-badge-body">{{ displayValue(vehicle.body_type) }}</span>
                    </div>
                    <h1>{{ vehicle.name }}</h1>
                </div>

                <div class="vehicle-heading-price">
                    <span>Our Price</span>
                    <strong>{{ vehicle.price }}</strong>
                    <p>Direct Purchase Only - Full Payment Required at Time of Sale.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Main Vehicle Detail Section -->
    <section class="vehicle-body">
        <div class="site-container">
            <div class="vehicle-main-grid">
                <!-- Left Column: Gallery, Quick Specs, Description, Specifications, Features -->
                <div class="vehicle-main-column">
                    <VehicleGallery :images="gallery" :name="vehicle.name" />

                    <!-- Quick Highlights Strip -->
                    <dl v-if="keySpecs.length" class="vehicle-key-strip">
                        <div v-for="([label, value]) in keySpecs" :key="label">
                            <dt>{{ label }}</dt>
                            <dd>{{ displayValue(value) }}</dd>
                        </div>
                    </dl>

                    <!-- Vehicle Description -->
                    <section
                        v-if="vehicle.short_description || vehicle.description_html"
                        class="vehicle-content-section"
                    >
                        <div class="vehicle-section-header">
                            <p class="eyebrow">Vehicle Overview</p>
                            <h2>About This {{ vehicle.name }}</h2>
                        </div>
                        <p v-if="vehicle.short_description" class="vehicle-short-description">
                            {{ vehicle.short_description }}
                        </p>
                        <div
                            v-if="vehicle.description_html"
                            class="vehicle-description"
                            v-html="vehicle.description_html"
                        ></div>
                    </section>

                    <!-- Specifications Table -->
                    <section class="vehicle-content-section">
                        <div class="vehicle-section-header">
                            <p class="eyebrow">Verified Vehicle Data</p>
                            <h2>Vehicle Specifications</h2>
                        </div>
                        <dl class="vehicle-spec-grid">
                            <div v-for="([label, value]) in specs" :key="label">
                                <dt>{{ label }}</dt>
                                <dd>{{ displayValue(value) }}</dd>
                            </div>
                        </dl>
                    </section>

                    <!-- Features & Highlights -->
                    <section v-if="vehicle.features?.length" class="vehicle-content-section">
                        <div class="vehicle-section-header">
                            <p class="eyebrow">Equipment &amp; Options</p>
                            <h2>Features &amp; Highlights</h2>
                        </div>
                        <div
                            class="vehicle-features-shell"
                            :class="{ 'is-expanded': featuresExpanded || !canToggleFeatures }"
                        >
                            <ul class="vehicle-features">
                                <li v-for="(feature, index) in visibleFeatures" :key="index">
                                    <Icon name="check" />
                                    <span>{{ typeof feature === 'string' ? feature : feature.label || feature.name }}</span>
                                </li>
                            </ul>
                        </div>
                        <button
                            v-if="canToggleFeatures"
                            type="button"
                            class="vehicle-features-toggle"
                            :aria-expanded="featuresExpanded"
                            @click="featuresExpanded = !featuresExpanded"
                        >
                            <span>{{ featuresExpanded ? 'Show fewer features' : `Show all ${vehicle.features.length} features` }}</span>
                            <Icon name="chevron-down" />
                        </button>
                    </section>
                </div>

                <!-- Right Sticky Inquiry & Conversion Panel -->
                <aside class="vehicle-inquiry-panel">
                    <div class="vehicle-panel-price-box">
                        <div>
                            <span class="vehicle-panel-label">Our Price</span>
                            <strong class="vehicle-panel-price">{{ vehicle.price }}</strong>
                        </div>
                        <span v-if="stockNumber" class="vehicle-panel-stock">{{ stockNumber }}</span>
                    </div>

                    <div class="vehicle-panel-direct-notice">
                        <Icon name="shield" />
                        <span>Direct Purchase Only - Full Payment Required at Time of Sale.</span>
                    </div>

                    <div class="vehicle-panel-cta-stack">
                        <button type="button" class="btn-primary w-full" @click="openInquiry">
                            <span>Contact Dealer About This Car</span>
                            <Icon name="send" />
                        </button>

                        <a
                            :href="`tel:${site.phone_tel}`"
                            class="vehicle-call"
                            data-track-source="vehicle"
                        >
                            <Icon name="phone" />
                            <span>Call {{ site.phone }}</span>
                        </a>
                    </div>

                    <div class="vehicle-panel-protections">
                        <Link href="/warranty" class="vehicle-protection-item">
                            <Icon name="shield" />
                            <div>
                                <strong>90-Day / 3,000-Mile Limited Warranty</strong>
                                <span>View written coverage terms →</span>
                            </div>
                        </Link>
                        <Link href="/guarantee" class="vehicle-protection-item">
                            <Icon name="clock" />
                            <div>
                                <strong>72-Hour / 250-Mile Guarantee</strong>
                                <span>View return policy conditions →</span>
                            </div>
                        </Link>
                    </div>

                    <div class="vehicle-panel-location">
                        <p class="eyebrow">Dealership Location</p>
                        <address>{{ site.address }}</address>
                        <p v-if="site.business_hours" class="vehicle-panel-hours">{{ site.business_hours }}</p>
                        <a
                            :href="site.maps_directions_url || site.maps_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-link"
                        >
                            Get Directions <Icon name="external-link" />
                        </a>
                    </div>

                    <small class="vehicle-panel-disclaimer">
                        Availability, pricing, and listing details may change. Please confirm with our team before visiting.
                    </small>
                </aside>
            </div>

            <!-- Bottom Conversion Banner -->
            <div class="vehicle-next-step">
                <div>
                    <p class="eyebrow">Interested in this {{ vehicle.name }}?</p>
                    <h2>Confirm availability or schedule your visit today.</h2>
                </div>
                <div class="vehicle-next-step-actions">
                    <button type="button" class="btn-primary" @click="openInquiry">
                        Send a Vehicle Inquiry <Icon name="arrow-right" />
                    </button>
                    <a :href="`tel:${site.phone_tel}`" class="btn-outline-light" data-track-source="vehicle">
                        <Icon name="phone" /> {{ site.phone }}
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Related Vehicles -->
    <section v-if="relatedVehicles.length" class="site-section related-vehicles">
        <div class="site-container">
            <SectionHeading eyebrow="Continue Browsing" title="More Vehicles to Explore">
                <Link :href="inventoryPath" class="text-link">
                    View full inventory <Icon name="arrow-right" />
                </Link>
            </SectionHeading>
            <div class="vehicle-grid">
                <VehicleCard v-for="related in relatedVehicles" :key="related.id" :vehicle="related" :base-path="inventoryPath" />
            </div>
        </div>
    </section>

    <!-- Buying FAQ -->
    <section class="faq-section site-section">
        <div class="site-container faq-grid">
            <div>
                <p class="eyebrow">Before You Visit</p>
                <h2>Frequently Asked Questions</h2>
                <p class="mt-4 text-text-muted">
                    Have a specific question about {{ vehicle.name }}? Reach out to our team at {{ site.phone }}.
                </p>
            </div>
            <FaqAccordion :items="faqs" />
        </div>
    </section>
</template>
