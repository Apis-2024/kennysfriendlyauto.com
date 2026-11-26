<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CONSENT_KEY, removeMarketingCookies, saveLocalConsent, setMarketingConsent, validConsent } from '@/Services/privacyConsent';
import { configureMetaPixel, initializeMetaPixel as initializePixel } from '@/Services/metaPixel';

const page = usePage();
const serverConsent = validConsent(page.props.privacyConsent) ? page.props.privacyConsent : null;
const current = ref(serverConsent);
const visible = ref(!serverConsent);
const requiredChoice = ref(!serverConsent);
const showSettings = ref(false);
const legalDocument = ref(null);
const legalTrigger = ref(null);
const legalFrame = ref(null);
const analytics = ref(serverConsent?.analytics ?? false);
const marketing = ref(serverConsent?.marketing ?? false);
const saving = ref(false);
const error = ref('');
const dialog = ref(null);
const priorFocus = ref(null);
const priorOverflow = ref('');
const tracking = computed(() => page.props.tracking || {});
const legalDocuments = [
    { label: 'Privacy Policy', path: '/privacy-policy' },
    { label: 'Cookie Policy', path: '/cookie-policy' },
    { label: 'Terms of Service', path: '/terms' },
];

setMarketingConsent(Boolean(serverConsent?.marketing));

const focusable = () => [...(dialog.value?.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), iframe, [tabindex]:not([tabindex="-1"])') || [])]
    .filter((element) => element.getClientRects().length && !element.closest('[hidden]'));
const focusFirst = async () => { await nextTick(); focusable()[0]?.focus(); };

configureMetaPixel(tracking.value);
const initializeMetaPixel = () => initializePixel(tracking.value);
watch(tracking, () => initializeMetaPixel(), { deep: true });

const lockBackground = () => {
    priorOverflow.value = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    document.getElementById('app')?.setAttribute('inert', '');
};
const unlockBackground = () => {
    document.body.style.overflow = priorOverflow.value;
    document.getElementById('app')?.removeAttribute('inert');
};
const close = () => {
    if (requiredChoice.value) return;
    legalDocument.value = null;
    visible.value = false;
};
const closeLegal = async () => {
    legalDocument.value = null;
    await nextTick();
    legalTrigger.value?.focus?.();
};
const onLegalMessage = (event) => {
    if (event.origin === window.location.origin && event.source === legalFrame.value?.contentWindow
        && event.data === 'msm-consent-legal-close') closeLegal();
};
const onKeydown = (event) => {
    if (!visible.value) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        if (legalDocument.value) closeLegal();
        else if (!requiredChoice.value) close();
        else if (showSettings.value) { showSettings.value = false; focusFirst(); }
        return;
    }
    if (event.key !== 'Tab') return;
    const items = focusable();
    if (!items.length) return;
    if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1).focus(); }
    else if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus(); }
};

const openSettings = () => {
    priorFocus.value = document.activeElement;
    analytics.value = current.value?.analytics ?? false;
    marketing.value = current.value?.marketing ?? false;
    showSettings.value = true;
    legalDocument.value = null;
    visible.value = true;
};
const openLegal = async (document) => { legalTrigger.value = window.document.activeElement; legalDocument.value = document; await focusFirst(); };
const save = async (choice) => {
    if (saving.value) return;
    choice = { ...choice, marketing: choice.marketing && globalThis.navigator?.globalPrivacyControl !== true };
    saving.value = true;
    error.value = '';
    // Stop further browser events immediately while a revocation is in flight.
    if (!choice.marketing) setMarketingConsent(false);
    try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const response = await fetch('/privacy/consent', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ ...choice, attribution: Object.fromEntries([...new URLSearchParams(location.search)].filter(([key]) => ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid'].includes(key)).map(([key, value]) => [key, value.slice(0, 255)])) }),
        });
        if (!response.ok) throw new Error('Unable to save your preferences. Please try again.');
        const data = await response.json();
        if (!validConsent(data.preferences)) throw new Error('Unable to save your preferences. Please try again.');
        current.value = data.preferences;
        saveLocalConsent(data.preferences);
        if (!data.preferences.marketing) {
            if (typeof window.fbq === 'function') window.fbq('consent', 'revoke');
            removeMarketingCookies();
        } else if (typeof window.fbq === 'function') window.fbq('consent', 'grant');
        setMarketingConsent(data.preferences.marketing);
        requiredChoice.value = false;
        visible.value = false;
        showSettings.value = false;
        window.dispatchEvent(new CustomEvent('cookie-consent-updated', { detail: data.preferences }));
        if (data.preferences.marketing) initializeMetaPixel();
    } catch (caught) {
        error.value = caught.message || 'Unable to save your preferences. Please try again.';
    } finally {
        saving.value = false;
    }
};

watch(visible, async (open) => {
    if (open) { lockBackground(); await focusFirst(); }
    else { unlockBackground(); priorFocus.value?.focus?.(); }
});
watch(() => page.props.privacyConsent, (consent) => {
    if (validConsent(consent) && !visible.value) {
        current.value = consent;
        setMarketingConsent(consent.marketing);
        if (consent.marketing) initializeMetaPixel();
    }
});
onMounted(() => {
    // Local storage is a convenience mirror, never authority for server-side tracking.
    if (serverConsent) saveLocalConsent(serverConsent);
    else {
        try { window.localStorage.removeItem(CONSENT_KEY); } catch { /* unavailable */ }
        removeMarketingCookies();
    }
    if (visible.value) { priorFocus.value = document.activeElement; lockBackground(); focusFirst(); }
    else if (serverConsent?.marketing) initializeMetaPixel();
    window.addEventListener('keydown', onKeydown, true);
    window.addEventListener('message', onLegalMessage);
    window.addEventListener('open-cookie-settings', openSettings);
});
onBeforeUnmount(() => {
    if (visible.value) unlockBackground();
    window.removeEventListener('keydown', onKeydown, true);
    window.removeEventListener('message', onLegalMessage);
    window.removeEventListener('open-cookie-settings', openSettings);
});
</script>

<template>
    <Teleport to="body">
        <Transition name="cookie-consent">
            <div v-if="visible" class="cookie-consent-backdrop" @click.self="close">
                <section ref="dialog" class="cookie-consent-modal" role="dialog" aria-modal="true" :aria-labelledby="legalDocument ? 'cookie-legal-title' : 'cookie-consent-title'" :aria-describedby="legalDocument ? undefined : 'cookie-consent-description'">
                    <template v-if="legalDocument">
                        <div class="cookie-consent-heading"><div><p class="eyebrow">{{ page.props.site?.name }}</p><h2 id="cookie-legal-title" class="cookie-consent-title">{{ legalDocument.label }}</h2></div><button type="button" class="btn-secondary" @click="closeLegal">Back to choices</button></div>
                        <iframe ref="legalFrame" class="cookie-legal-frame" :src="`${legalDocument.path}?consent-view=1`" :title="legalDocument.label" />
                    </template>
                    <template v-else>
                        <div class="cookie-consent-heading"><div><p class="eyebrow">{{ page.props.site?.name }} · Privacy choices</p><h2 id="cookie-consent-title" class="cookie-consent-title">Your Privacy Matters</h2></div><button v-if="!requiredChoice" type="button" class="cookie-consent-close" aria-label="Close cookie settings" @click="close">×</button></div>
                        <p id="cookie-consent-description" class="cookie-consent-copy">We use essential cookies to keep our website working and optional cookies to understand website usage and support advertising. You can accept all cookies, reject optional cookies, or customize your preferences.</p>
                        <div v-if="showSettings" class="cookie-consent-options">
                            <div class="cookie-consent-setting"><div><h3>Strictly Necessary</h3><p>Security, forms, and your privacy choice. Always enabled.</p></div><span class="cookie-consent-badge">Always on</span></div>
                            <label class="cookie-consent-setting"><span><strong>Analytics</strong><small>No separate analytics service is currently configured; this choice is saved for future use and does not load a script.</small></span><input v-model="analytics" type="checkbox" aria-label="Allow analytics cookies"></label>
                            <label class="cookie-consent-setting"><span><strong>Marketing</strong><small>Meta Pixel and server-side advertising conversion measurement when configured.</small></span><input v-model="marketing" type="checkbox" aria-label="Allow marketing cookies"></label>
                        </div>
                        <p v-if="error" class="cookie-consent-error" role="alert">{{ error }}</p>
                        <div v-if="showSettings" class="cookie-consent-actions"><button type="button" class="btn-secondary" @click="showSettings = false">Back</button><button type="button" class="btn-dark" :disabled="saving" @click="save({ analytics, marketing })">{{ saving ? 'Saving…' : 'Save Preferences' }}</button></div>
                        <div v-else class="cookie-consent-actions"><button type="button" class="btn-secondary" :disabled="saving" @click="save({ analytics: true, marketing: true })">Accept All</button><button type="button" class="btn-secondary" :disabled="saving" @click="save({ analytics: false, marketing: false })">Reject Optional</button><button type="button" class="btn-dark" :disabled="saving" @click="showSettings = true; focusFirst()">Customize</button></div>
                        <nav class="cookie-consent-links" aria-label="Legal documents"><button v-for="document in legalDocuments" :key="document.path" type="button" @click="openLegal(document)">{{ document.label }}</button></nav>
                    </template>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>
