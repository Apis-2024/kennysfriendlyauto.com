<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import LegalPageLayout from '@/Components/LegalPageLayout.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';

defineOptions({ layout: SiteLayout });
const site = computed(() => usePage().props.site || {});
const sections = [
    { id: 'acceptance', label: 'Acceptance of Terms' },
    { id: 'website', label: 'About This Website' },
    { id: 'listings', label: 'Vehicle Listings' },
    { id: 'pricing', label: 'Pricing and Availability' },
    { id: 'purchase', label: 'Purchase Terms' },
    { id: 'forms', label: 'Forms and Communications' },
    { id: 'third-party', label: 'Third-Party Services and Links' },
    { id: 'use', label: 'Acceptable Use' },
    { id: 'intellectual-property', label: 'Intellectual Property' },
    { id: 'availability', label: 'Website Availability' },
    { id: 'changes-contact', label: 'Changes and Contact' },
];
</script>

<template>
    <LegalPageLayout title="Terms of Service" :description="`The conditions for using the ${site.name} website, listings, and online inquiry forms.`" seo-title="Terms of Service" :seo-description="`Review the Terms of Service for ${site.name} in ${site.city}, ${site.state_name}, including listings and online forms.`" :last-updated="site.legal_updated" :sections="sections" contact-title="Questions about these terms?">
        <section id="acceptance" class="legal-section"><h2>Acceptance of Terms</h2><p>By accessing or using {{ site.domain }}, you agree to use the website consistently with these Terms of Use. If you do not agree, please do not use the site or submit its forms.</p></section>
        <section id="website" class="legal-section"><h2>About This Website</h2><p>{{ site.name }} provides a public website for browsing available pre-owned vehicles and starting conversations about vehicle inquiries and general dealership questions. Website content is for general shopping and informational purposes.</p></section>
        <section id="listings" class="legal-section"><h2>Vehicle Listings</h2><p>Listings may include vehicle names, photos, descriptions, specifications, mileage, prices, and availability. We aim to present them accurately. Please contact {{ site.name }} to confirm current availability and material vehicle details before traveling to the dealership. Vehicle names and manufacturer marks belong to their respective owners.</p><p>Nothing in these terms changes our duties under applicable vehicle advertising, disclosure, warranty, or consumer-protection law.</p></section>
        <section id="pricing" class="legal-section"><h2>Pricing and Availability</h2><p>Inventory can change as vehicles are sold or added. If a listing is outdated or contains an error, contact us so we can investigate and correct it. Advertised prices and required disclosures remain subject to applicable {{ site.state_name }} and applicable federal law; these terms do not permit us to disregard an accurate advertised price or add undisclosed charges.</p><p>A website inquiry does not reserve a vehicle or itself complete a purchase. Applicable taxes, title, and registration charges, and other transaction terms, should be explained during the transaction in accordance with law.</p></section>
        <section id="purchase" class="legal-section"><h2>Purchase Terms</h2><p>Direct Purchase Only - Full Payment Required at Time of Sale.</p><p>Review our <a href="/warranty">90-day / 3,000-mile limited warranty</a> and <a href="/guarantee">72-hour / 250-mile guarantee</a>. Vehicle eligibility and written conditions apply.</p></section>
        <section id="forms" class="legal-section"><h2>Website Forms and Communications</h2><p>When you submit a contact or vehicle inquiry form, you provide information for {{ site.name }} to respond to the request and discuss relevant next steps. You are responsible for providing information that is accurate to the best of your knowledge and for using forms for genuine requests.</p><p>Submitting a form is not a purchase agreement, vehicle hold, or reservation. The dealership may contact you using the details you provide.</p></section>
        <section id="third-party" class="legal-section"><h2>Third-Party Services and Links</h2><p>The website may link to third-party services such as Google Maps and may rely on configured providers for email delivery, advertising measurement, or review synchronization. Embedded Google Maps loads only after you select it. External services operate under their own terms and privacy practices. See our <a href="/privacy-policy">Privacy Policy</a> and <a href="/cookie-policy">Cookie Policy</a>.</p></section>
        <section id="use" class="legal-section"><h2>Acceptable Use</h2><p>You may not interfere with the website’s operation, seek unauthorized access, submit fraudulent or malicious information, abuse automated requests, introduce harmful code, or use the site in a way that violates applicable law or the rights of others.</p></section>
        <section id="intellectual-property" class="legal-section"><h2>Intellectual Property</h2><p>Website design, original text, branding, logos, and original media are owned by or used by {{ site.name }} or their respective rights holders and may not be copied or reused without permission. Vehicle manufacturer names, logos, and related marks remain the property of their respective owners.</p></section>
        <section id="availability" class="legal-section"><h2>Website Availability and Limitations</h2><p>We work to keep the website available, but temporary interruptions can occur. To the extent permitted by law, we do not accept responsibility for losses caused solely by temporary website unavailability or third-party services outside our control.</p><p>Nothing here limits statutory consumer rights, our obligations concerning truthful advertising and required disclosures, or any remedies that cannot legally be waived.</p></section>
        <section id="changes-contact" class="legal-section"><h2>Applicable Law and Changes</h2><p>These website terms are interpreted under applicable {{ site.state_name }} and applicable federal law, without limiting rights that other mandatory law may provide. We may update them as the website changes; the “Last updated” date shows the current version. Changes apply prospectively to website use after publication and do not alter completed vehicle transactions.</p><h2>Contact Information</h2><p>Questions about these terms can be directed to {{ site.name }} at {{ site.address }} or <a :href="`tel:${site.phone_tel}`">{{ site.phone }}</a><template v-if="site.email">, or <a :href="`mailto:${site.email}`">{{ site.email }}</a></template>.</p></section>
    </LegalPageLayout>
</template>
