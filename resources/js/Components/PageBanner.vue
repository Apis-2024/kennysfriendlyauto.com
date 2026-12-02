<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';

defineProps({
    eyebrow: { type: String, required: true },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    actionLabel: { type: String, default: '' },
    actionHref: { type: String, default: '' },
    breadcrumb: { type: String, default: '' },
    variant: { type: String, default: 'default' },
});

const site = computed(() => usePage().props.site || {});
</script>

<template>
    <section class="page-banner page-banner-compact" :class="`page-banner-${variant}`">
        <div class="site-container">
            <nav class="breadcrumbs" aria-label="Breadcrumb">
                <Link href="/">Home</Link><span aria-hidden="true">/</span><span>{{ breadcrumb || title }}</span>
            </nav>
            <div class="page-banner-compact-grid">
                <div class="page-banner-copy">
                    <p class="dealer-kicker">{{ eyebrow }}</p>
                    <h1>{{ title }}</h1>
                    <p v-if="description" class="page-banner-description">{{ description }}</p>
                    <div class="page-banner-actions">
                        <Link v-if="actionLabel && actionHref" :href="actionHref" class="btn-primary">{{ actionLabel }} <Icon name="arrow-right" /></Link>
                        <a v-if="site.phone_tel" :href="`tel:${site.phone_tel}`" class="btn-secondary" data-track-source="banner"><Icon name="phone" /> {{ site.phone }}</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
