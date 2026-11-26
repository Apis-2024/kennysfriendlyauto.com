<script setup>
import {computed} from 'vue';
import {usePage} from '@inertiajs/vue3';
import LegalPageLayout from '@/Components/LegalPageLayout.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';

defineOptions({layout: SiteLayout});
const site = computed(() => usePage().props.site || {});
const sections = [
    {id: 'overview', label: 'Overview'},
    {id: 'necessary', label: 'Strictly Necessary'},
    {id: 'analytics', label: 'Analytics'},
    {id: 'marketing', label: 'Marketing'},
    {id: 'maps', label: 'Google Maps'},
    {id: 'choices', label: 'Manage Your Choices'},
];
const openSettings = () => window.dispatchEvent(new CustomEvent('open-cookie-settings'));
</script>

<template>
    <LegalPageLayout title="Cookie Policy"
                     description="A guide to cookies, browser storage, and optional tracking on the Kenny’s Friendly Services website."
                     seo-title="Cookie Policy"
                     seo-description="Learn which cookies and similar technologies kennysfriendlyauto.com uses and how to change your privacy choices."
                     last-updated="November 18, 2026" :sections="sections" contact-title="Questions about cookies?">
        <section id="overview" class="legal-section"><h2>Overview</h2>
            <p>This policy describes cookies and similar technologies used on {{ site.domain }}. A cookie is a small
                value stored by your browser. Browser storage, pixels, embedded content, and server-to-server events can
                also process information even when they are not themselves cookies. Actual cookie names and lifetimes
                may vary with browser settings and whether optional tools are enabled.</p></section>
        <section id="necessary" class="legal-section"><h2>Strictly Necessary</h2>
            <p>Our Laravel application uses a configurable session cookie and <code>XSRF-TOKEN</code> to support forms,
                session state, and request protection. The session cookie's name and lifetime follow our server
                configuration. Our encrypted, HttpOnly <code>msm_privacy_preferences</code> cookie stores your choice
                for up to 180 days. A copy is kept in LocalStorage as <code>msm_auto_cookie_consent</code> so the
                interface can remember your selection. These are first-party technologies provided by Kenny’s Friendly Services
                and its hosting platform. They remain active when you reject optional cookies so the site and forms can
                work.</p></section>
        <section id="analytics" class="legal-section"><h2>Analytics</h2>
            <p>No separate Google Analytics, Google Tag Manager, or other analytics script is currently installed in
                this website's public code. The Analytics setting can be saved, but enabling it does not currently load
                an analytics provider. If we introduce one, this policy and consent version must be updated before it is
                used.</p></section>
        <section id="marketing" class="legal-section"><h2>Marketing</h2>
            <p>With your Marketing choice, and only when configured, Meta Pixel may load from Meta Platforms and use
                identifiers such as <code>_fbp</code> and <code>_fbc</code> to measure page views, vehicle views, and
                successful lead actions. Meta controls its own technology and retention periods; identifier lifetimes
                depend on Meta and browser settings. The site may also use first-party <code>utm_source</code>, <code>utm_medium</code>,
                <code>utm_campaign</code>, <code>utm_content</code>, and <code>utm_term</code> cookies to retain
                campaign attribution for up to 30 days. We send eligible lead events through Meta Conversions API from
                our server only while a valid Marketing choice is present. Rejecting or withdrawing Marketing prevents
                new Pixel and CAPI events and removes first-party marketing and attribution cookies for this site.
                Browser or Meta-side records of events already sent cannot be recalled by changing this setting.</p>
        </section>
        <section id="maps" class="legal-section"><h2>Google Maps and Other Content</h2>
            <p>Our location map is not loaded automatically. Selecting “Load Google Map” requests an embedded map from
                Google, which may set its own cookies or process information under Google's policies. The map does not
                require you to enable Marketing. You can instead use the directions link, which opens Google Maps
                separately. Google Fonts stylesheets load with the site's design; those requests are not controlled by
                the optional categories and may disclose ordinary network information to Google. No chat widget or
                embedded video is currently installed in the public pages.</p></section>
        <section id="choices" class="legal-section"><h2>Manage Your Choices</h2>
            <p>You can reopen the preferences panel at any time using Cookie Settings in the footer. Necessary
                technology cannot be turned off through this panel; your browser settings may block it, but forms or
                other features may then stop working. Optional categories may be enabled or disabled independently. You
                can also clear site data using your browser, which may cause us to ask for your choice again.</p>
            <button type="button" class="btn-secondary mt-5" @click="openSettings">Open Cookie Settings</button>
            <p class="mt-5">For questions, contact {{ site.name }} at <a :href="'mailto:' + site.email">{{
                    site.email
                }}</a> or <a :href="'tel:' + site.phone_tel">{{ site.phone }}</a>.</p></section>
    </LegalPageLayout>
</template>
