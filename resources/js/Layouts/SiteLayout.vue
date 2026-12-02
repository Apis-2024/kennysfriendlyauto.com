<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue';
import CookieConsentBanner from '@/Components/CookieConsentBanner.vue';
import ContactModal from '@/Components/ContactModal.vue';
import Icon from '@/Components/Icon.vue';
import BrandLogo from '@/Components/BrandLogo.vue';
import { confirmServerLead, trackContactFormOpen, trackLead, trackPageView, trackPhoneLead } from '@/Services/metaTracking';

const page = usePage();
const consentDocumentView = typeof window !== 'undefined' && window.self !== window.top
    && new URLSearchParams(window.location.search).has('consent-view')
    && ['/privacy-policy', '/cookie-policy', '/terms'].includes(window.location.pathname);
const handleConsentViewEscape = (event) => {
    if (consentDocumentView && event.key === 'Escape') window.parent.postMessage('ms-auto-consent-legal-close', window.location.origin);
};
const site = computed(() => page.props.site || {});
const contactOpen = ref(false);
const contactContext = ref({ source: 'contact' });
const openContactModal = (context = {}) => {
    contactContext.value = { ...context, page_type: context.page_type || page.component };
    contactOpen.value = true;
    trackContactFormOpen(contactContext.value);
};
provide('openContactModal', openContactModal);
const mobileMenuOpen = ref(false);
const menuButton = ref(null);
const menuPanel = ref(null);
const successFlash = computed(() => page.props.flash?.success || '');
const errorFlash = computed(() => page.props.flash?.error || '');
const showSuccessFlash = ref(false);
const showErrorFlash = ref(false);
let flashTimeout;

const primaryNav = [
    { label: 'Home', href: '/' },
    { label: 'Inventory', href: '/inventory' },
    { label: 'About Us', href: '/about' },
    { label: 'Our Team', href: '/our-team' },
    { label: 'Warranty', href: '/warranty' },
    { label: 'Guarantee', href: '/guarantee' },
    { label: 'Contact', href: '/contact' },
];
const footerNav = [...primaryNav];
const catalogPreview = computed(() => Boolean(page.props.catalogPreview));
const navHref = (href) => catalogPreview.value && (href === '/' || href === '/inventory' || href === '/our-team')
    ? `/catalog-preview${href === '/' ? '' : href}`
    : href;
const isActive = (href) => {
    const path = page.url.split('?')[0];
    const target = navHref(href);
    return href === '/' ? path === target : path === target || path.startsWith(`${target}/`);
};
const closeMenu = (restoreFocus = true) => {
    if (!mobileMenuOpen.value) return;
    mobileMenuOpen.value = false;
    if (restoreFocus) nextTick(() => menuButton.value?.focus());
};
const toggleMenu = async () => {
    mobileMenuOpen.value = !mobileMenuOpen.value;
    if (mobileMenuOpen.value) {
        await nextTick();
        menuPanel.value?.querySelector('a,button')?.focus();
    }
};
const openContactFromMobileMenu = () => {
    closeMenu(false);
    openContactModal({ source: 'mobile_menu' });
};
const handleKeydown = (event) => {
    if (!mobileMenuOpen.value) return;
    if (event.key === 'Escape') {
        closeMenu();
        menuButton.value?.focus();
        return;
    }
    if (event.key !== 'Tab') return;
    const focusable = [...(menuPanel.value?.querySelectorAll('a[href], button:not([disabled])') || [])];
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    }
    if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
};
const handleTrackedClick = (event) => {
    if (consentDocumentView) {
        const legalLink = event.target.closest?.('a[href="/privacy-policy"], a[href="/cookie-policy"], a[href="/terms"]');
        if (legalLink) {
            event.preventDefault();
            window.location.assign(`${legalLink.getAttribute('href')}?consent-view=1`);
            return;
        }
    }
    const link = event.target.closest?.('a[href^="tel:"]');
    if (!link) return;
    const source = link.dataset.trackSource || (link.closest('.contact-modal') ? 'contact_modal' : link.closest('.mobile-action-bar') ? 'mobile_sticky' : page.component === 'Inventory/Show' ? 'vehicle' : link.closest('footer') ? 'footer' : link.closest('#mobile-navigation') ? 'mobile_menu' : 'header');
    trackPhoneLead(source);
};
const openCookieSettings = () => window.dispatchEvent(new CustomEvent('open-cookie-settings'));

watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});
watch(() => page.url, () => closeMenu(false));
watch(() => [successFlash.value, errorFlash.value], () => {
    showSuccessFlash.value = Boolean(successFlash.value) && !contactOpen.value && !['Contact', 'Finance', 'TradeIn', 'Inventory/Show'].includes(page.component);
    showErrorFlash.value = Boolean(errorFlash.value);
    clearTimeout(flashTimeout);
    if (showSuccessFlash.value || showErrorFlash.value) flashTimeout = setTimeout(() => {
        showSuccessFlash.value = false;
        showErrorFlash.value = false;
    }, 5000);
}, { immediate: true });
const sendMetaLead = (event) => { confirmServerLead(event); trackLead(event); };
const handleMetaPixelReady = () => { trackPageView(); sendMetaLead(page.props.flash?.meta_event); };
if (typeof window !== 'undefined') window.addEventListener('meta-pixel-ready', handleMetaPixelReady);
watch(() => page.url, () => trackPageView());
watch(() => page.props.flash?.meta_event, sendMetaLead, { immediate: true });
onBeforeUnmount(() => {
    document.body.style.overflow = '';
    clearTimeout(flashTimeout);
    window.removeEventListener('meta-pixel-ready', handleMetaPixelReady);
});
onMounted(() => {
    document.addEventListener('click', handleTrackedClick, true);
    if (consentDocumentView) window.addEventListener('keydown', handleConsentViewEscape);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', handleTrackedClick, true);
    window.removeEventListener('keydown', handleConsentViewEscape);
});
</script>

<template>
    <div class="site-shell" :class="{ 'consent-document-view': consentDocumentView }">
        <a v-if="!consentDocumentView" class="skip-link" href="#main-content">Skip to content</a>

        <header v-if="!consentDocumentView" class="site-header" data-testid="site-header">
            <div class="site-container header-inner">
                <Link :href="navHref('/')" class="header-logo" :aria-label="`${site.name} home`">
                    <BrandLogo compact light />
                </Link>

                <nav class="desktop-nav" aria-label="Primary navigation">
                    <Link
                        v-for="item in primaryNav"
                        :key="item.href"
                        :href="navHref(item.href)"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        :class="{ 'is-active': isActive(item.href) }"
                    >{{ item.label }}</Link>
                </nav>

                <div class="header-actions">
                    <a
                        :href="`tel:${site.phone_tel}`"
                        :aria-label="`Call ${site.short_name} at ${site.phone}`"
                        class="header-phone"
                        data-track-source="header"
                    >
                        <Icon name="phone" />
                        <span>{{ site.phone }}</span>
                    </a>
                    <button
                        type="button"
                        class="btn-primary header-cta-btn"
                        @click="openContactModal({ source: 'header' })"
                    >
                        <span>Ask us anything</span>
                        <Icon name="arrow-right" />
                    </button>
                    <button
                        ref="menuButton"
                        type="button"
                        class="menu-trigger"
                        :aria-expanded="mobileMenuOpen"
                        aria-controls="mobile-navigation"
                        aria-label="Open navigation"
                        @click="toggleMenu"
                    >
                        <span>Menu</span>
                        <Icon name="menu" />
                    </button>
                </div>
            </div>
        </header>

        <Teleport to="body">
            <Transition name="menu">
                <div v-if="mobileMenuOpen" class="navigation-backdrop" @click.self="closeMenu" @keydown="handleKeydown">
                    <section id="mobile-navigation" ref="menuPanel" class="mobile-navigation" role="dialog" aria-modal="true" aria-label="Site navigation">
                        <div class="mobile-navigation-head">
                            <BrandLogo />
                            <button type="button" class="icon-close" aria-label="Close menu" @click="closeMenu">×</button>
                        </div>

                        <div class="mobile-quick-actions">
                            <Link :href="navHref('/inventory')" class="btn-dark" @click="closeMenu">Browse Inventory <Icon name="car" /></Link>
                            <button type="button" class="btn-primary" @click="openContactFromMobileMenu">Send Inquiry <Icon name="send" /></button>
                        </div>

                        <nav aria-label="Mobile navigation">
                            <Link
                                v-for="item in primaryNav"
                                :key="item.href"
                                :href="navHref(item.href)"
                                :aria-current="isActive(item.href) ? 'page' : undefined"
                                :class="{ 'is-active': isActive(item.href) }"
                                @click="closeMenu"
                            >
                                {{ item.label }}
                                <Icon name="arrow-right" />
                            </Link>
                        </nav>

                        <div class="mobile-navigation-contact">
                            <p class="eyebrow">Dealership Contact</p>
                            <a :href="`tel:${site.phone_tel}`" class="mobile-menu-phone" data-track-source="mobile_menu"><Icon name="phone" /> {{ site.phone }}</a>
                            <address>{{ site.address }}</address>
                            <p v-if="site.business_hours" class="mobile-menu-hours">{{ site.business_hours }}</p>
                            <p class="mobile-menu-policy">Call before visiting to confirm availability.</p>
                            <a :href="site.maps_directions_url || site.maps_url" target="_blank" rel="noopener noreferrer" class="text-link">Get directions on Google Maps <Icon name="external-link" /></a>
                        </div>
                    </section>
                </div>
            </Transition>
        </Teleport>

        <div v-if="showSuccessFlash || showErrorFlash" class="flash-container" aria-live="polite">
            <div v-if="showSuccessFlash && successFlash" class="flash-message">
                <p>{{ successFlash }}</p>
                <button class="icon-close" aria-label="Dismiss notification" @click="showSuccessFlash = false">×</button>
            </div>
            <div v-if="showErrorFlash && errorFlash" class="flash-message is-error" role="alert">
                <p>{{ errorFlash }}</p>
                <button class="icon-close" aria-label="Dismiss error" @click="showErrorFlash = false">×</button>
            </div>
        </div>

        <main id="main-content" tabindex="-1"><slot /></main>

        <footer v-if="!consentDocumentView" class="site-footer">
            <div class="site-container">
                <div class="kenny-footer-intro">
                    <div>
                        <span class="kenny-footer-eyebrow">Ready when you are</span>
                        <h2>See something you like?<br><em>Let's talk cars.</em></h2>
                    </div>
                    <button type="button" class="kenny-footer-contact-btn" @click="openContactModal({ source: 'footer' })">Send us a message <Icon name="arrow-right" /></button>
                </div>
                <div class="footer-grid">
                    <div class="footer-brand">
                        <Link :href="navHref('/')" :aria-label="`${site.name} home`"><BrandLogo light /></Link>
                        <p>Used cars, trucks, and SUVs in {{ site.city }}, {{ site.state_name }}. Take a look online, then call us about the one on your list.</p>
                        <div class="footer-policy-box">
                            <strong>Planning a visit?</strong>
                            <span>Call ahead to check that your car is still here.</span>
                        </div>
                    </div>

                    <div>
                        <h3 class="footer-label">Find your way</h3>
                        <nav class="footer-nav" aria-label="Footer navigation">
                            <Link v-for="item in footerNav" :key="item.href" :href="navHref(item.href)">{{ item.label }}</Link>
                        </nav>
                    </div>

                    <div>
                        <h3 class="footer-label">Good to know</h3>
                        <nav class="footer-nav" aria-label="Visit planning links">
                            <Link href="/warranty">Warranty information</Link>
                            <Link href="/guarantee">Guarantee information</Link>
                            <Link :href="navHref('/inventory')">Browse current inventory</Link>
                            <Link href="/contact">Call or send a message</Link>
                            <Link href="/about">About {{ site.short_name }}</Link>
                        </nav>
                        <div v-if="site.business_hours" class="footer-hours-box">
                            <span class="footer-label">Business Hours</span>
                            <p>{{ site.business_hours }}</p>
                        </div>
                    </div>

                    <div class="footer-contact">
                        <h3 class="footer-label">Come find us</h3>
                        <a :href="`tel:${site.phone_tel}`" data-track-source="footer" class="footer-phone"><Icon name="phone" /> {{ site.phone }}</a>
                        <address>{{ site.address }}</address>
                        <a v-if="site.email" :href="`mailto:${site.email}`" class="footer-email">{{ site.email }}</a>
                        <a :href="site.maps_url" target="_blank" rel="noopener noreferrer" class="footer-map-link">
                            <div class="footer-map-badge"><Icon name="pin" /><span>{{ site.city }}, {{ site.state }}</span></div>
                            <span class="footer-map-action">Open in Google Maps <Icon name="external-link" /></span>
                        </a>
                    </div>
                </div>

                <div class="footer-bottom">
                    <p>© {{ new Date().getFullYear() }} {{ site.name }}. All rights reserved.</p>
                    <nav aria-label="Legal navigation">
                        <Link href="/privacy-policy">Privacy Policy</Link>
                        <Link href="/cookie-policy">Cookie Policy</Link>
                        <Link href="/terms">Terms of Service</Link>
                        <button type="button" @click="openCookieSettings">Cookie Settings</button>
                        <a href="/sitemap.xml">Sitemap</a>
                    </nav>
                </div>
            </div>
        </footer>

        <CookieConsentBanner v-if="!consentDocumentView" />

        <div v-if="!consentDocumentView" class="mobile-action-bar">
            <a :href="`tel:${site.phone_tel}`" class="btn-dark" data-track-source="mobile_sticky"><Icon name="phone" />Call Now</a>
            <button
                type="button"
                class="btn-primary"
                @click="openContactModal(page.component === 'Inventory/Show' ? { source: 'vehicle_detail', vehicle: { id: page.props.vehicle?.id, name: page.props.vehicle?.name }, preview: Boolean(page.props.catalogPreview) } : { source: 'mobile_sticky' })"
            >
                {{ page.component === 'Inventory/Show' ? 'Inquire About Vehicle' : 'Contact Dealer' }}
                <Icon name="arrow-right" />
            </button>
        </div>

        <ContactModal v-if="!consentDocumentView" :open="contactOpen" :context="contactContext" @close="contactOpen = false" />
    </div>
</template>
