<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import Reveal from '@/Components/Reveal.vue';

const site = computed(() => usePage().props.site || {});
defineProps({
    members: { type: Array, default: () => [] },
    showCta: { type: Boolean, default: false },
});
</script>

<template>
    <section v-if="members.length" class="team-section" aria-labelledby="team-heading">
        <div class="site-container">
            <div class="team-heading">
                <div>
                    <p class="eyebrow">A friendly place to start</p>
                    <h2 id="team-heading" class="mt-4 heading-lg">People. <span>Conversations.</span></h2>
                </div>
                <p class="max-w-xl text-base leading-7 text-text-muted sm:text-lg">Good questions deserve a real conversation. Here are some of the ways to start yours.</p>
            </div>

            <div class="team-grid">
                <Reveal v-for="(member, index) in members" :key="member.name" :style="{ '--reveal-delay': `${index * 80}ms` }">
                    <article class="team-card">
                        <div class="team-card-media">
                            <img :src="member.image" :alt="member.image_alt" width="600" height="600" loading="lazy">
                            <span class="team-card-number" aria-hidden="true">{{ String(index + 1).padStart(2, '0') }}</span>
                        </div>
                        <div class="team-card-body">
                            <h3>{{ member.name }}</h3>
                            <p>{{ member.role }}</p><p v-if="member.biography" class="team-biography">{{ member.biography }}</p>
                        </div>
                    </article>
                </Reveal>
            </div>

            <div v-if="showCta" class="team-cta">
                <div>
                    <p class="msm-kicker">Talk to the team</p>
                    <h3>Ready to find your next vehicle?</h3>
                </div>
                <p>Explore our current pre-owned inventory or get in touch with the {{ site.name }} team today.</p>
                <Link href="/our-team" class="btn-primary">Meet our team <Icon name="arrow-right" /></Link>
            </div>
        </div>
    </section>
</template>
