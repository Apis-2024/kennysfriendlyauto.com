import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeMetaPixel, configureMetaPixel } from '../../resources/js/Services/metaPixel.js';
import {
    capturePendingAttribution,
    clearPendingAttribution,
    getAttributionPayload,
    removeMarketingCookies,
    setMarketingConsent,
} from '../../resources/js/Services/privacyConsent.js';
import { confirmServerLead, trackPageView, trackVehicleView, trackSearch, trackLead, trackPhoneLead, trackContactFormOpen } from '../../resources/js/Services/metaTracking.js';
import { formatUsPhoneInput, formatUsPhoneValue } from '../../resources/js/Support/usPhone.js';
import { ALLOWED_CONTACT_LEAD_SOURCES, normalizeContactLeadSource } from '../../resources/js/Support/contactLeadSources.js';

test('consent, deduplication, payload and conversion triggers', () => {
    const calls = [];
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    globalThis.window = { fbq: (...args) => calls.push(args), dispatchEvent: () => {} };
    globalThis.location = { pathname: '/inventory/test', search: '' };
    const stored = new Map();
    globalThis.sessionStorage = { getItem: k => stored.get(k), setItem: (k,v) => stored.set(k,v), removeItem: k => stored.delete(k) };
    const vehicle = { id: 1, stock_number: 'SW001', raw_price: 15000 };
    const event = { event_id: 'accepted-lead', meta_language_eligible: true, marketing_consent_at_event: true, form_type: 'vehicle_inquiry', custom_data: { content_ids: ['SW001'], content_type: 'product', value: 15000, currency: 'USD' } };
    setMarketingConsent(false);
    trackPageView(); trackVehicleView(vehicle); trackLead(event); trackSearch({make:'ford'});
    assert.equal(calls.length, 0);
    setMarketingConsent(true);
    initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' });
    calls.length = 0;
    trackPageView(); trackPageView(); trackVehicleView(vehicle); trackVehicleView(vehicle);
    trackLead({...event,marketing_consent_at_event:false}); trackLead(event); trackLead(event);
    trackSearch({make:'ford'}); trackSearch({make:'ford'});
    trackPhoneLead('header'); trackContactFormOpen();
    assert.deepEqual(calls.map(c=>c[1]), ['PageView','ViewContent','Lead','Search','Call']);
    assert.deepEqual(calls[1][2].content_ids, ['SW001']);
    assert.equal(calls[1][2].content_type, 'product');
    assert.equal(calls[2][3].eventID, 'accepted-lead');
    assert.equal(calls[2][2].value, 15000);
    assert.notEqual(calls[0][3].eventID,calls[1][3].eventID);
    location.pathname='/contact'; trackPageView(); location.pathname='/inventory/test'; trackPageView(); trackVehicleView(vehicle);
    assert.equal(calls.filter(c=>c[1]==='ViewContent').length, 2);
    setMarketingConsent(false); trackLead({...event,event_id:'new'}); trackVehicleView({id:2});
    assert.equal(calls.length,8);
});


test('price on request and missing prices never become zero-value vehicle events', () => {
    const calls = [];
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    globalThis.window = { fbq: (...args) => calls.push(args), dispatchEvent: () => {} };
    globalThis.location = { pathname: '/inventory/price-on-request', search: '' };
    setMarketingConsent(true);
    initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' });
    calls.length = 0;
    trackPageView();
    trackVehicleView({ id: 9, stock_number: 'POR-9', name: 'Vehicle on request', raw_price: null });
    trackVehicleView({ id: 9, stock_number: 'POR-9', name: 'Vehicle on request', raw_price: null });
    assert.deepEqual(calls.map(call => call[1]), ['PageView', 'ViewContent']);
    assert.equal('value' in calls[1][2], false);
    assert.deepEqual(calls[1][2].content_ids, ['POR-9']);
    assert.equal(calls[1][2].currency, 'USD');
    assert.equal(calls[1][2].content_name, 'Vehicle on request');
    location.pathname = '/inventory/missing-price';
    trackPageView();
    trackVehicleView({ id: 10 });
    assert.equal('value' in calls.at(-1)[2], false);
});


test('Pixel init is once per document; disabled, invalid and missing config block all browser events', () => {
    const calls = [];
    const events = [];
    const scripts = [];
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    globalThis.window = { fbq: (...args) => calls.push(args), dispatchEvent: event => events.push(event.type) };
    globalThis.document = { createElement: () => ({}), head: { appendChild: script => scripts.push(script) } };
    globalThis.location = { pathname: '/pixel-check', search: '' };
    setMarketingConsent(false);
    assert.equal(initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' }), false);
    setMarketingConsent(true);
    for (const tracking of [ {}, { meta_pixel_enabled: false, meta_pixel_id: '123456789' }, { meta_pixel_enabled: true, meta_pixel_id: '' }, { meta_pixel_enabled: true, meta_pixel_id: 'invalid' } ]) {
        assert.equal(initializeMetaPixel(tracking), false);
        trackPageView(); trackVehicleView({ id: 71 }); trackSearch({ make: 'Ford' });
        trackLead({ event_id: 'config-test', marketing_consent_at_event: true });
    }
    assert.deepEqual(calls, []);
    assert.deepEqual(scripts, []);
    assert.equal(initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' }), true);
    assert.equal(initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' }), true);
    trackPageView(); trackPageView();
    assert.equal(calls.filter(call => call[0] === 'init').length, 1);
    assert.equal(calls.filter(call => call[1] === 'PageView').length, 1);
    assert.deepEqual(events, ['meta-pixel-ready', 'meta-pixel-ready']);
    configureMetaPixel({ meta_pixel_enabled: false, meta_pixel_id: '123456789' });
    trackLead({ event_id: 'disabled-later', marketing_consent_at_event: true });
    assert.equal(calls.filter(call => call[1] === 'Lead').length, 0);
});

test('Pixel loader queues calls without credentials in the script URL', () => {
    const scripts = [];
    globalThis.window = { dispatchEvent: () => {} };
    globalThis.document = { createElement: () => ({}), head: { appendChild: script => scripts.push(script) } };
    globalThis.location = { pathname: '/queued', search: '' };
    setMarketingConsent(true);
    assert.equal(initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' }), true);
    trackPageView(); trackPageView();
    initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' });
    assert.equal(scripts.length, 1);
    assert.equal(scripts[0].src, 'https://connect.facebook.net/en_US/fbevents.js');
    assert.equal(window.fbq.queue.filter(call => call[0] === 'init').length, 1);
    assert.equal(window.fbq.queue.filter(call => call[1] === 'PageView').length, 1);
});

test('GPC overrides prior browser consent and prevents Pixel initialization and Lead', () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    Object.defineProperty(globalThis, 'navigator', { value: { globalPrivacyControl: true }, configurable: true });
    try {
        const calls = [];
        globalThis.window = { fbq: (...args) => calls.push(args), dispatchEvent: () => {} };
        setMarketingConsent(true);
        assert.equal(initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' }), false);
        trackLead({ event_id: 'gpc-lead', marketing_consent_at_event: true });
        trackPageView(); trackVehicleView({ id: 91 });
        assert.deepEqual(calls, []);
    } finally {
        if (original) Object.defineProperty(globalThis, 'navigator', original);
        else delete globalThis.navigator;
        setMarketingConsent(false);
    }
});

test('accepted forms POST the saved receipt to capi.php once, even without a Pixel', async (t) => {
    const originalFetch = globalThis.fetch;
    t.after(() => { globalThis.fetch = originalFetch; setMarketingConsent(false); });
    const requests = [];
    globalThis.window = {};
    globalThis.document = { querySelector: () => ({ content: 'synthetic-csrf' }) };
    globalThis.fetch = async (...args) => { requests.push(args); return { ok: true, json: async () => ({ accepted: true }) }; };
    const id = '18c414f7-ce0e-4bd2-8de2-dcaa14b4d9f4';
    const event = { event_name: 'Lead', event_id: id, meta_language_eligible: true, marketing_consent_at_event: true,
        receipt_data: { email: 'synthetic@example.test', phone: '8145550100', first_name: 'Synthetic', last_name: '',
            fbp: 'fb.1.1793960000000.123', fbc: '', content_id: 'SW001', price: 15000,
            zip: 'excluded', access_token: 'excluded', test_event_code: 'excluded' } };
    setMarketingConsent(false);
    await confirmServerLead(event);
    assert.equal(requests.length, 0);
    setMarketingConsent(true);
    for (const invalid of [null, { ...event, event_name: 'Purchase' }, { ...event, event_id: 'invalid' }, { ...event, marketing_consent_at_event: false }]) {
        await confirmServerLead(invalid);
    }
    await confirmServerLead(event);
    await confirmServerLead(event);
    assert.equal(requests.length, 1);
    const [url, options] = requests[0];
    assert.equal(url, '/capi.php');
    assert.equal(options.method, 'POST');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.keepalive, true);
    assert.equal(options.headers['X-CSRF-TOKEN'], 'synthetic-csrf');
    assert.deepEqual(JSON.parse(options.body), { event_name: 'Lead', event_id: id,
        email: 'synthetic@example.test', phone: '8145550100', first_name: 'Synthetic', last_name: '',
        fbp: 'fb.1.1793960000000.123', fbc: '', content_id: 'SW001', currency: 'USD', price: 15000, test_event_code: '' });
    setMarketingConsent(false);
    await confirmServerLead({ ...event, event_id: '61f79fe7-aacd-4a7f-be96-bd3744b72370' });
    assert.equal(requests.length, 1);
});

test('failed receipt transport can retry, and GPC blocks it', async (t) => {
    const originalFetch = globalThis.fetch;
    const navigatorDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    t.after(() => {
        globalThis.fetch = originalFetch;
        if (navigatorDescriptor) Object.defineProperty(globalThis, 'navigator', navigatorDescriptor);
        else delete globalThis.navigator;
        setMarketingConsent(false);
    });
    const event = { event_name: 'Lead', event_id: '9f847d43-23ec-4132-a380-d15693564040', meta_language_eligible: true, marketing_consent_at_event: true };
    globalThis.window = {};
    globalThis.document = { querySelector: () => null };
    let attempts = 0;
    globalThis.fetch = async () => { attempts++; if (attempts === 1) throw new Error('offline'); return { ok: attempts > 2, json: async () => ({ accepted: true }) }; };
    setMarketingConsent(true);
    Object.defineProperty(globalThis, 'navigator', { value: { globalPrivacyControl: true }, configurable: true });
    await confirmServerLead(event);
    assert.equal(attempts, 0);
    Object.defineProperty(globalThis, 'navigator', { value: {}, configurable: true });
    await confirmServerLead(event);
    await confirmServerLead(event);
    await confirmServerLead(event);
    await confirmServerLead(event);
    assert.equal(attempts, 3);
});


test('accepted receipt updates matching via supported deferred fbq init and preserves the shared Lead ID', () => {
    const calls = [];
    globalThis.window = { fbq: (...args) => calls.push(args), dispatchEvent: () => {} };
    setMarketingConsent(true);
    initializeMetaPixel({ meta_pixel_enabled: true, meta_pixel_id: '123456789' });
    const event = { event_id: '72c27590-6317-4f55-af0f-748517a7c4b4', meta_language_eligible: true, marketing_consent_at_event: true,
        form_type: 'vehicle_inquiry', receipt_data: { email: 'sam@example.test', phone: '3085550100', first_name: 'Sam', external_id: 'lead:123' },
        custom_data: { content_ids: ['MS001'], content_type: 'product', value: 15000, currency: 'USD' } };
    trackLead(event); trackLead(event);
    const inits = calls.filter(call => call[0] === 'init');
    assert.equal(inits.length, 2);
    assert.deepEqual(inits[0], ['init', '123456789']);
    assert.equal(inits[1][1], '123456789');
    assert.equal(inits[1][2].ph, '13085550100');
    assert.equal(inits[1][2].em, 'sam@example.test');
    assert.equal(inits[1][2].fn, 'sam');
    assert.equal(inits[1][2].external_id, 'lead:123');
    assert.equal(calls.find(call => call[0] === 'set' && call[1] === 'userData'), undefined);
    const leads = calls.filter(call => call[1] === 'Lead');
    assert.equal(leads.length, 1);
    assert.equal(leads[0][3].eventID, event.event_id);
    assert.equal(leads[0][2].lead_type, 'quote');
    assert.equal(leads[0][2].content_ids[0], 'MS001');
});

test('US phone input mask normalizes 10-digit and 11-digit +1 numbers cleanly', () => {
    assert.equal(formatUsPhoneValue(''), '');
    assert.equal(formatUsPhoneValue('308'), '+1 (308');
    assert.equal(formatUsPhoneValue('308635'), '+1 (308) 635');
    assert.equal(formatUsPhoneValue('3086357777'), '+1 (308) 635-7777');
    assert.equal(formatUsPhoneValue('13086357777'), '+1 (308) 635-7777');
    assert.equal(formatUsPhoneValue('+1 (308) 635-7777 ext 99'), '+1 (308) 635-7777');

    const form = { phone: '' };
    const target = { value: '3086357777', selectionStart: 10, setSelectionRange: () => {} };
    formatUsPhoneInput({ target }, form);
    assert.equal(form.phone, '+1 (308) 635-7777');
    assert.equal(target.value, '+1 (308) 635-7777');
});

test('contact lead sources normalize all active UI entry points and fall back safely', () => {
    const requiredUiSources = [
        'header',
        'mobile_menu',
        'mobile_sticky',
        'footer',
        'home_hero',
        'home_empty_inventory',
        'home_story',
        'home_faq',
        'cta_band',
        'location',
        'our_team',
        'inventory',
        'inventory_empty',
        'inventory_card',
        'vehicle_detail',
        'vehicle_sticky',
        'contact',
        'warranty',
        'guarantee',
    ];
    for (const source of requiredUiSources) {
        assert.equal(ALLOWED_CONTACT_LEAD_SOURCES.includes(source), true, `Missing source ${source}`);
        assert.equal(normalizeContactLeadSource(source), source);
        assert.equal(normalizeContactLeadSource(`  ${source.toUpperCase()}  `), source);
    }
    assert.equal(normalizeContactLeadSource('unknown_custom_source'), 'contact');
    assert.equal(normalizeContactLeadSource(''), 'contact');
    assert.equal(normalizeContactLeadSource(null), 'contact');
});

test('first-visit attribution survives navigation before consent and clears on rejection', () => {
    const session = new Map();
    globalThis.window = {
        location: { search: '?utm_source=facebook&utm_medium=paid_social&utm_campaign=fall_trucks&fbclid=IwAR123456789' },
        sessionStorage: {
            getItem: (k) => session.get(k) ?? null,
            setItem: (k, v) => session.set(k, v),
            removeItem: (k) => session.delete(k),
        },
    };
    globalThis.location = globalThis.window.location;
    clearPendingAttribution();

    const captured = capturePendingAttribution();
    assert.equal(captured.utm_source, 'facebook');
    assert.equal(captured.fbclid, 'IwAR123456789');

    // Navigate to another page without query params before accepting consent
    globalThis.window.location.search = '';
    const payload = getAttributionPayload();
    assert.deepEqual(payload, {
        utm_source: 'facebook',
        utm_medium: 'paid_social',
        utm_campaign: 'fall_trucks',
        fbclid: 'IwAR123456789',
    });

    // Rejecting or revoking consent clears pending attribution
    removeMarketingCookies();
    assert.deepEqual(getAttributionPayload(), {});
});
