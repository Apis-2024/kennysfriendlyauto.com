<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';

defineProps({
    members: { type: Array, default: () => [] },
    showCta: { type: Boolean, default: false },
    showHeading: { type: Boolean, default: true },
    illustrative: { type: Boolean, default: false },
});
const site = computed(() => usePage().props.site || {});
</script>

<template>
    <section v-if="members.length" class="site-section team-section" :class="{ 'team-portraits': !showHeading }" :aria-labelledby="showHeading ? 'team-heading' : undefined">
        <div class="site-container">
            <div v-if="showHeading" class="dealer-section-head team-section-head">
                <div>
                    <p class="dealer-kicker">Dealership staff</p>
                    <h2 id="team-heading">Meet the {{ site.short_name }} team</h2>
                </div>
                <p class="team-section-intro">Contact our team in {{ site.city }}, {{ site.state }} by phone or through an inquiry.</p>
            </div>

            <div class="team-grid">
                <article v-for="(member, index) in members" :key="member.name" class="team-card">
                    <div class="team-card-photo">
                        <img
                            :src="member.image"
                            :alt="illustrative ? `Illustrative portrait for ${member.name}` : `${member.name}, ${member.role} at ${site.name}`"
                            width="640"
                            height="800"
                            sizes="(max-width: 639px) calc(100vw - 28px), (max-width: 1024px) 46vw, 292px"
                            :loading="index === 0 ? 'eager' : 'lazy'"
                            :fetchpriority="index === 0 ? 'high' : undefined"
                            decoding="async"
                        >
                    </div>
                    <div class="team-card-body">
                        <p class="team-card-role">{{ member.role }}</p>
                        <component :is="showHeading ? 'h3' : 'h2'" class="team-card-name">{{ member.name }}</component>
                        <p v-if="member.bio" class="team-card-bio">{{ member.bio }}</p>
                    </div>
                </article>
            </div>

            <div v-if="showCta" class="team-cta-banner">
                <div>
                    <p class="eyebrow">Talk with our staff</p>
                    <h3>Have a question about a vehicle on our lot?</h3>
                    <p>Explore our current pre-owned inventory or contact the {{ site.short_name }} team in {{ site.city }} today.</p>
                </div>
                <div class="button-row">
                    <Link href="/inventory" class="btn-primary">Browse Inventory <Icon name="arrow-right" /></Link>
                    <a :href="`tel:${site.phone_tel}`" class="btn-outline-light" data-track-source="team"><Icon name="phone" /> {{ site.phone }}</a>
                </div>
            </div>
        </div>
    </section>
</template>
