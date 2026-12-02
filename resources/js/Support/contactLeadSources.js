export const CONTACT_LEAD_SOURCES = Object.freeze([
    'hero',
    'home_hero',
    'home_empty_inventory',
    'home_about',
    'home_story',
    'home_faq',
    'home_final',
    'home_vehicle',
    'header',
    'mobile_menu',
    'mobile_sticky',
    'footer',
    'contact',
    'cta_band',
    'location',
    'our_team',
    'about',
    'warranty',
    'guarantee',
    'buyer_information',
    'inventory',
    'inventory_empty',
    'inventory_card',
    'vehicle_detail',
    'vehicle_sticky',
]);

export const ALLOWED_CONTACT_LEAD_SOURCES = CONTACT_LEAD_SOURCES;

const ALLOWED_SET = new Set(CONTACT_LEAD_SOURCES);

export const normalizeContactLeadSource = (source, fallback = 'contact') => {
    if (typeof source === 'string') {
        const normalized = source.trim().toLowerCase();
        if (ALLOWED_SET.has(normalized)) {
            return normalized;
        }
    }
    return fallback;
};
