<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import SeoHead from '@/Components/SeoHead.vue';
import TeamSection from '@/Components/TeamSection.vue';
import PageIntro from '@/Components/PageIntro.vue';
import Icon from '@/Components/Icon.vue';
defineOptions({ layout: SiteLayout });
const site = computed(() => usePage().props.site || {});
</script>
<template>
    <SeoHead title="The People Side of Kenny’s" :description="`Start a conversation with ${site.name} in ${site.city}, New York. Ask about inventory, plan a visit or talk through the purchase details.`" />
    <PageIntro eyebrow="The people side of car shopping" title="A car search. A human connection." description="Bring your questions, your shortlist, or just an idea of what you need. We’re here for the conversation." action-label="Say hello" action-href="/contact" />
    <TeamSection :members="site.team || []" />
    <section class="team-closing"><div class="site-container grid gap-8 lg:grid-cols-2 lg:items-center"><h2 class="heading-lg">Your questions.<br><span class="serif-accent">Our starting point.</span></h2><div><p class="body-muted">Ask about a particular vehicle, discuss a visit, or find out which documents to review. Start with the detail that matters most to you.</p><Link href="/contact" class="btn-dark mt-7">Get in touch <Icon name="arrow-right" /></Link></div></div></section>
</template>
