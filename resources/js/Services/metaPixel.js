import { hasMarketingConsent } from './privacyConsent.js';

let configuredPixelId = null;

export const configureMetaPixel = (tracking = {}) => {
    const id = String(tracking.meta_pixel_id ?? '');
    configuredPixelId = tracking.meta_pixel_enabled === true && /^[0-9]+$/.test(id) ? id : null;
};

export const isMetaPixelReady = () => typeof window !== 'undefined'
    && configuredPixelId !== null
    && window.__msAutoMetaPixelId === configuredPixelId
    && typeof window.fbq === 'function';

export const initializeMetaPixel = (tracking = {}) => {
    configureMetaPixel(tracking);
    if (!configuredPixelId || !hasMarketingConsent() || typeof window === 'undefined') return false;
    if (window.__msAutoMetaPixelId === configuredPixelId && typeof window.fbq === 'function') {
        window.fbq('consent', 'grant');
        window.dispatchEvent(new CustomEvent('meta-pixel-ready'));
        return true;
    }
    if (typeof window.fbq !== 'function') {
        const fbq = function (...args) { fbq.callMethod ? fbq.callMethod(...args) : fbq.queue.push(args); };
        window.fbq = fbq;
        window._fbq ??= fbq;
        fbq.push = fbq;
        fbq.loaded = true;
        fbq.version = '2.0';
        fbq.queue = [];
        const script = document.createElement('script');
        script.async = true;
        script.src = 'https://connect.facebook.net/en_US/fbevents.js';
        script.id = 'meta-pixel-script';
        document.head.appendChild(script);
    }
    window.fbq('consent', 'grant');
    window.fbq('init', configuredPixelId);
    window.__msAutoMetaPixelId = configuredPixelId;
    window.dispatchEvent(new CustomEvent('meta-pixel-ready'));
    return true;
};
