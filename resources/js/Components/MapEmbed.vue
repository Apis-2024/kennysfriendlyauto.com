<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import { validConsent } from '@/Services/privacyConsent';

const props = defineProps({
    src: { type: String, default: '' },
    title: { type: String, required: true },
});

const page = usePage();
const site = computed(() => page.props.site || {});
const containerRef = ref(null);
const inView = ref(false);
const manualLoad = ref(false);
const loadFailed = ref(false);
const consentState = ref(validConsent(page.props.privacyConsent) ? page.props.privacyConsent : null);

let observer = null;

// Accept only verified Google Maps embed endpoints; ordinary place links remain links.
const embedUrl = computed(() => {
    try {
        const url = new URL(props.src);
        if (url.protocol !== 'https:' || !['www.google.com', 'maps.google.com', 'maps.googleusercontent.com'].includes(url.hostname)) {
            return '';
        }

        return url.pathname.startsWith('/maps/embed') || (url.pathname === '/maps' && url.searchParams.get('output') === 'embed')
            ? url.href
            : '';
    } catch {
        return '';
    }
});

const gpcEnabled = () => typeof navigator !== 'undefined' && navigator.globalPrivacyControl === true;

// Auto-load when user consented to optional third-party services, without bypassing explicit rejection or GPC.
const autoLoadPermitted = computed(() => {
    if (!embedUrl.value || gpcEnabled()) return false;
    if (!consentState.value) return false;

    return Boolean(consentState.value.marketing || consentState.value.analytics);
});

const shouldRenderMap = computed(() => {
    if (!embedUrl.value || loadFailed.value) return false;
    if (manualLoad.value) return true;

    return autoLoadPermitted.value;
});

const directionsUrl = computed(() => {
    if (site.value.maps_directions_url) {
        return site.value.maps_directions_url;
    }

    const query = encodeURIComponent(site.value.address || '191 Wellsville St, Bolivar, NY 14715, USA');

    return `https://www.google.com/maps/dir/?api=1&destination=${query}`;
});

const onConsentUpdated = (event) => {
    if (validConsent(event?.detail)) {
        consentState.value = event.detail;
        loadFailed.value = false;
    }
};

watch(
    () => page.props.privacyConsent,
    (next) => {
        if (validConsent(next)) {
            consentState.value = next;
        }
    },
);

onMounted(() => {
    window.addEventListener('cookie-consent-updated', onConsentUpdated);

    if (typeof IntersectionObserver !== 'undefined' && containerRef.value) {
        observer = new IntersectionObserver(
            ([entry]) => {
                if (entry?.isIntersecting) {
                    inView.value = true;
                    observer?.disconnect();
                }
            },
            { rootMargin: '280px 0px' },
        );
        observer.observe(containerRef.value);
    } else {
        inView.value = true;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('cookie-consent-updated', onConsentUpdated);
    observer?.disconnect();
});
</script>

<template>
    <div ref="containerRef" class="map-panel" :class="{ 'has-map': shouldRenderMap }">
        <template v-if="shouldRenderMap">
            <iframe
                :src="embedUrl"
                :title="title"
                width="600"
                height="400"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
                @error="loadFailed = true"
            />
            <div class="map-panel-bar">
                <span><Icon name="pin" /> <strong>{{ site.name }}</strong><small>{{ site.address }}</small></span>
                <div class="map-panel-bar-links">
                    <a :href="site.maps_url" target="_blank" rel="noopener noreferrer">Open in Google Maps <Icon name="external-link" /></a>
                    <a :href="directionsUrl" target="_blank" rel="noopener noreferrer">Get Directions <Icon name="arrow-right" /></a>
                </div>
            </div>
        </template>
        <div v-else class="map-consent-card">
            <Icon name="pin" />
            <div>
                <p class="dealer-kicker">{{ site.short_name }} location</p>
                <h3>{{ site.name }}</h3>
                <address>{{ site.address }}</address>
                <p v-if="loadFailed">The embedded Google Map could not be loaded right now. Use the links below to view our location or get driving directions.</p>
                <p v-else-if="consentState && !autoLoadPermitted">Interactive map loading is paused based on your privacy settings. You can load Google Maps for this view or open directions directly.</p>
                <p v-else>Interactive Google Map will load automatically once privacy preferences allow external media, or load it directly below.</p>
                <div class="button-row">
                    <button v-if="embedUrl" type="button" class="btn-primary" @click="loadFailed = false; manualLoad = true">Load Google Map</button>
                    <a :href="site.maps_url" target="_blank" rel="noopener noreferrer" class="btn-secondary">Open in Google Maps <Icon name="external-link" /></a>
                    <a :href="directionsUrl" target="_blank" rel="noopener noreferrer" class="text-link">Get Directions <Icon name="arrow-right" /></a>
                </div>
            </div>
        </div>
    </div>
</template>
