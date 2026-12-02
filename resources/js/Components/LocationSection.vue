<script setup>
import { computed, inject } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import MapEmbed from '@/Components/MapEmbed.vue';

const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal', null);
</script>

<template>
    <section class="location-section">
        <div class="site-container location-grid">
            <div class="location-copy">
                <p class="dealer-kicker">Location and hours</p>
                <h2>Visit {{ site.short_name }} in {{ site.city }}.</h2>
                <p>Call before traveling to confirm that the vehicle you want to see is still available.</p>

                <div class="location-details-cards">
                    <div class="location-detail-item">
                        <Icon name="pin" />
                        <div>
                            <span>Dealership Address</span>
                            <address>{{ site.address }}</address>
                        </div>
                    </div>
                    <div v-if="site.business_hours" class="location-detail-item">
                        <Icon name="clock" />
                        <div>
                            <span>Business Hours</span>
                            <p class="business-hours">{{ site.business_hours }}</p>
                        </div>
                    </div>
                    <div class="location-detail-item">
                        <Icon name="phone" />
                        <div>
                            <span>Direct Sales Line</span>
                            <a :href="`tel:${site.phone_tel}`" data-track-source="location">{{ site.phone }}</a>
                        </div>
                    </div>
                </div>

                <div class="button-row">
                    <a :href="site.maps_directions_url || site.maps_url" target="_blank" rel="noopener noreferrer" class="btn-primary">Get Directions <Icon name="external-link" /></a>
                    <button v-if="openContactModal" type="button" class="btn-secondary" @click="openContactModal({ source: 'location' })">Send Message <Icon name="send" /></button>
                </div>
            </div>
            <MapEmbed :src="site.maps_embed_url || ''" :title="`${site.short_name} location in ${site.city}`" />
        </div>
    </section>
</template>
