import { hasMarketingConsent } from './privacyConsent.js';
import { isMetaPixelReady } from './metaPixel.js';

const ready = () => isMetaPixelReady() && hasMarketingConsent();
const uuid = () => globalThis.crypto.randomUUID();
const sentLeadIds = new Set();
const serverLeadIds = new Set();
const validEventId = (value) => typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
let pageKey = '';
let searchKey = '';
let searchTime = 0;
let vehicleKey = '';

const cleanEmail = (value) => (typeof value === 'string' ? value.trim().toLowerCase() : '');
const cleanName = (value) => (typeof value === 'string' ? value.trim().toLowerCase() : '');
const cleanPhone = (value) => {
    if (typeof value !== 'string') return '';
    const digits = value.replace(/\D/g, '');
    if (!digits) return '';
    return digits.length === 10 ? `1${digits}` : digits;
};

export const trackPageView = () => {
    if (!ready()) return;
    const key = location.pathname + location.search;
    if (key === pageKey) return;
    pageKey = key;
    vehicleKey = '';
    window.fbq('track', 'PageView', {}, { eventID: uuid() });
};
// Form opens and phone clicks are not confirmed conversions in the customer specification.
export const trackContactFormOpen = () => {};
export const trackPhoneLead = (source = 'unknown') => {
    if (!ready()) return;
    const callSource = typeof source === 'string' && source.trim() ? source.trim().slice(0, 80) : 'unknown';
    window.fbq('trackCustom', 'Call', { call_source: callSource }, { eventID: uuid() });
};
export const trackLead = (event) => {
    if (!ready() || event?.meta_language_eligible !== true || !event?.marketing_consent_at_event || !event?.event_id || sentLeadIds.has(event.event_id)) return;
    const key = `meta-lead:${event.event_id}`;
    try { if (sessionStorage.getItem(key)) return; } catch { /* memory fallback */ }
    sentLeadIds.add(event.event_id);
    try { sessionStorage.setItem(key, '1'); } catch { /* memory fallback */ }
    const receipt = event.receipt_data && typeof event.receipt_data === 'object' ? event.receipt_data : {};
    const advancedMatching = {
        em: cleanEmail(receipt.email),
        external_id: typeof receipt.external_id === 'string' ? receipt.external_id.trim() : '',
        fbp: typeof receipt.fbp === 'string' && /^fb\.[0-9]+\.[0-9]+\.[A-Za-z0-9_-]{1,255}$/.test(receipt.fbp) ? receipt.fbp : '',
        fbc: typeof receipt.fbc === 'string' && /^fb\.[0-9]+\.[0-9]+\.[A-Za-z0-9_-]{1,255}$/.test(receipt.fbc) ? receipt.fbc : '',
        fn: cleanName(receipt.first_name),
        ln: cleanName(receipt.last_name),
        ph: cleanPhone(receipt.phone),
    };
    const matchingData = Object.fromEntries(Object.entries(advancedMatching)
        .filter(([, value]) => typeof value === 'string' && value.length > 0));
    if (Object.keys(matchingData).length && window.__msAutoMetaPixelId) {
        // Supported Meta Pixel Manual Advanced Matching API for deferred user data (Selective Wheels reference & Leo CAPI v2.0 Section 5.2).
        window.fbq('init', window.__msAutoMetaPixelId, matchingData);
    }
    const customData = {
        ...(event.custom_data || {}),
        ...(event.vehicle_name ? { content_name: event.vehicle_name } : {}),
        lead_type: event.form_type === 'vehicle_inquiry' ? 'quote' : (event.lead_type || 'form'),
    };
    delete customData.form_type;
    window.fbq('track', 'Lead', customData, { eventID: event.event_id });
};
export const confirmServerLead = (event) => {
    if (typeof window === 'undefined' || !hasMarketingConsent() || event?.event_name !== 'Lead'
        || event.meta_language_eligible !== true || !event.marketing_consent_at_event || !validEventId(event.event_id) || serverLeadIds.has(event.event_id)) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const receipt = { event_name: 'Lead', event_id: event.event_id };
    if (event.receipt_data && typeof event.receipt_data === 'object') {
        for (const key of ['email', 'phone', 'first_name', 'last_name', 'fbp', 'fbc', 'content_id']) {
            receipt[key] = typeof event.receipt_data[key] === 'string' ? event.receipt_data[key] : '';
        }
        receipt.currency = 'USD';
        receipt.price = event.receipt_data.price != null && Number.isFinite(Number(event.receipt_data.price))
            && Number(event.receipt_data.price) > 0 ? Number(event.receipt_data.price) : null;
        receipt.test_event_code = '';
    }
    serverLeadIds.add(event.event_id);
    // No Pixel dependency: CAPI must also work when the Pixel script is blocked.
    return fetch('/capi.php', {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(receipt),
    }).then(async (response) => {
        if (!response.ok) {
            serverLeadIds.delete(event.event_id);
            return;
        }
        // Consume the receipt body so DevTools and the browser retain the CAPI result.
        return response.json();
    }).catch(() => { serverLeadIds.delete(event.event_id); });
};
export const trackVehicleView = (vehicle) => {
    if (!ready()) return;
    const key = `${location.pathname}:${vehicle.id}`;
    if (vehicleKey === key) return;
    vehicleKey = key;
    const data = { content_ids: [String(vehicle.stock_number || vehicle.id)], content_name: vehicle.name, content_type: 'product', currency: 'USD' };
    if (vehicle.raw_price != null && vehicle.raw_price !== '' && Number.isFinite(Number(vehicle.raw_price)) && Number(vehicle.raw_price) >= 0) data.value = Number(vehicle.raw_price);
    window.fbq('track', 'ViewContent', data, { eventID: uuid() });
};
// Local extension to the documented contract; emitted only after applied inventory filters.
export const trackSearch = (filters) => {
    if (!ready()) return;
    const query = Object.fromEntries(Object.entries(filters).filter(([key, value]) => key !== 'sort' && value !== '' && value !== null));
    const key = JSON.stringify(query);
    if (!Object.keys(query).length || key === searchKey || Date.now() - searchTime < 1000) return;
    searchKey = key; searchTime = Date.now();
    window.fbq('track', 'Search', { content_category: 'inventory', search_string: Object.entries(query).map(([k, v]) => `${k}:${v}`).join(' ').slice(0, 500) }, { eventID: uuid() });
};
