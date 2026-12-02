export const CONSENT_KEY = 'ms_auto_cookie_consent';
export const LEGACY_CONSENT_KEY = 'msm_auto_cookie_consent';
export const ATTRIBUTION_STORAGE_KEY = 'ms_auto_pending_attribution';
export const ATTRIBUTION_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid'];
export const CONSENT_VERSION = '2';

let marketingAllowed = false;
let pendingAttribution = {};

export const hasMarketingConsent = () => marketingAllowed && globalThis.navigator?.globalPrivacyControl !== true;
export const setMarketingConsent = (allowed) => { marketingAllowed = allowed === true; };

export const validConsent = (value) => Boolean(value
    && value.policy_version === CONSENT_VERSION
    && value.necessary === true
    && typeof value.analytics === 'boolean'
    && typeof value.marketing === 'boolean'
    && typeof value.updated_at === 'string');

export const saveLocalConsent = (value) => {
    try {
        window.localStorage.setItem(CONSENT_KEY, JSON.stringify(value));
        window.localStorage.removeItem(LEGACY_CONSENT_KEY);
    } catch { /* The encrypted server cookie remains authoritative. */ }
};

export const clearLocalConsent = () => {
    try {
        window.localStorage.removeItem(CONSENT_KEY);
        window.localStorage.removeItem(LEGACY_CONSENT_KEY);
    } catch { /* unavailable */ }
};

const sanitizeAttributionMap = (raw) => {
    if (!raw || typeof raw !== 'object') return {};
    const out = {};
    for (const key of ATTRIBUTION_KEYS) {
        const val = raw[key];
        if (typeof val !== 'string') continue;
        const trimmed = val.trim().slice(0, 255);
        if (!trimmed) continue;
        if (key === 'fbclid' && !/^[A-Za-z0-9_-]{1,255}$/.test(trimmed)) continue;
        out[key] = trimmed;
    }
    return out;
};

const sessionStore = () => globalThis.window?.sessionStorage || globalThis.sessionStorage;

export const capturePendingAttribution = (search = globalThis.window?.location?.search ?? globalThis.location?.search) => {
    if (globalThis.navigator?.globalPrivacyControl === true) {
        clearPendingAttribution();
        return {};
    }
    let stored = {};
    try {
        const raw = sessionStore()?.getItem?.(ATTRIBUTION_STORAGE_KEY);
        if (raw) stored = sanitizeAttributionMap(JSON.parse(raw));
    } catch { /* sessionStorage optional */ }

    const current = {};
    if (typeof search === 'string' && search.length > 0) {
        for (const [key, value] of new URLSearchParams(search)) {
            if (ATTRIBUTION_KEYS.includes(key) && !(key in current)) {
                current[key] = value;
            }
        }
    }
    const sanitizedCurrent = sanitizeAttributionMap(current);
    const hasExistingUtm = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']
        .some((key) => Boolean(pendingAttribution[key] || stored[key]));

    const merged = { ...stored, ...pendingAttribution };
    for (const key of ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']) {
        if (!hasExistingUtm && sanitizedCurrent[key]) {
            merged[key] = sanitizedCurrent[key];
        }
    }
    if (sanitizedCurrent.fbclid && !merged.fbclid) {
        merged.fbclid = sanitizedCurrent.fbclid;
    }

    pendingAttribution = sanitizeAttributionMap(merged);
    try {
        if (Object.keys(pendingAttribution).length) {
            sessionStore()?.setItem?.(ATTRIBUTION_STORAGE_KEY, JSON.stringify(pendingAttribution));
        }
    } catch { /* sessionStorage optional */ }

    return { ...pendingAttribution };
};

export const getAttributionPayload = (search = globalThis.window?.location?.search ?? globalThis.location?.search) => capturePendingAttribution(search);

export const clearPendingAttribution = () => {
    pendingAttribution = {};
    try {
        sessionStore()?.removeItem?.(ATTRIBUTION_STORAGE_KEY);
    } catch { /* sessionStorage optional */ }
};

export const removeMarketingCookies = () => {
    clearPendingAttribution();
    if (typeof document === 'undefined') return;
    const secure = globalThis.location?.protocol === 'https:' ? '; Secure' : '';
    for (const name of ['_fbp', '_fbc', 'cookie_marketing_consent', 'cookie_consent_status', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']) {
        document.cookie = `${name}=; Max-Age=0; Path=/; SameSite=Lax${secure}`;
    }
};
