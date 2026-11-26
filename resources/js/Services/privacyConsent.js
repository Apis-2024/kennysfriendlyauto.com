export const CONSENT_KEY = 'msm_auto_cookie_consent';
export const CONSENT_VERSION = '2';

let marketingAllowed = false;

export const hasMarketingConsent = () => marketingAllowed && globalThis.navigator?.globalPrivacyControl !== true;
export const setMarketingConsent = (allowed) => { marketingAllowed = allowed === true; };

export const validConsent = (value) => value
    && value.policy_version === CONSENT_VERSION
    && value.necessary === true
    && typeof value.analytics === 'boolean'
    && typeof value.marketing === 'boolean'
    && typeof value.updated_at === 'string';

export const saveLocalConsent = (value) => {
    try { window.localStorage.setItem(CONSENT_KEY, JSON.stringify(value)); } catch { /* The encrypted server cookie remains authoritative. */ }
};

export const removeMarketingCookies = () => {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    for (const name of ['_fbp', '_fbc', 'cookie_marketing_consent', 'cookie_consent_status', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']) {
        document.cookie = `${name}=; Max-Age=0; Path=/; SameSite=Lax${secure}`;
    }
};
