<script setup>
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';

defineProps({
    title: { type: String, default: 'Ready to Talk About Your Next Vehicle?' },
    text: { type: String, default: 'Call us or send an online inquiry to confirm availability and plan your visit.' },
});

const site = computed(() => usePage().props.site || {});
const openContactModal = inject('openContactModal', null);
</script>

<template>
    <section class="final-cta">
        <div class="site-container final-cta-grid">
            <div>
                <p class="eyebrow">{{ site.short_name }} · {{ site.city }}, {{ site.state }}</p>
                <h2>{{ title }}</h2>
                <p>{{ text }}</p>
                <span class="final-cta-policy">Direct Purchase Only - Full Payment Required at Time of Sale.</span>
            </div>
            <div class="final-cta-actions">
                <a :href="`tel:${site.phone_tel}`" class="btn-light" data-track-source="cta_band">
                    <Icon name="phone" />
                    <span>Call {{ site.phone }}</span>
                </a>
                <button
                    v-if="openContactModal"
                    type="button"
                    class="btn-dark"
                    @click="openContactModal({ source: 'cta_band' })"
                >
                    <span>Send an Inquiry</span>
                    <Icon name="send" />
                </button>
                <Link href="/inventory" class="text-link on-dark">
                    <span>Browse All Inventory</span>
                    <Icon name="arrow-right" />
                </Link>
            </div>
        </div>
    </section>
</template>
