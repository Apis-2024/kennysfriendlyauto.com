import { expect, test } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const artifactDirectory = path.resolve('artifacts/v6/screenshots');
const previewToken = 'v6-preview-token-for-local-visual-qa-only';
const enterPreview = async (page) => {
    await page.goto(`/catalog-preview?preview_token=${previewToken}`);
    await expect(page.locator('h1')).toContainText('Your next car');
};

const acceptConsent = async (page) => {
    const acceptButton = page.getByRole('button', { name: 'Accept All' });
    if (await acceptButton.isVisible()) {
        await acceptButton.click();
        await expect(acceptButton).toBeHidden();
    }
};

const rejectConsent = async (page) => {
    const rejectButton = page.getByRole('button', { name: 'Reject Optional' });
    if (await rejectButton.isVisible()) {
        await rejectButton.click();
        await expect(rejectButton).toBeHidden();
    }
};

const waitForPageImages = async (page) => {
    await page.locator('img').evaluateAll(async (images) => {
        await Promise.all(images.map(async (image) => {
            image.loading = 'eager';

            if (!image.complete) {
                await new Promise((resolve) => {
                    image.addEventListener('load', resolve, { once: true });
                    image.addEventListener('error', resolve, { once: true });
                });
            }

            await image.decode?.().catch(() => {});
        }));
    });
};

test.beforeAll(async () => {
    await mkdir(artifactDirectory, { recursive: true });
});

test('redesigned cookie banner supports desktop, mobile, settings, accept and reject', async ({ page }) => {
    // Desktop Cookie Banner + Customize Settings
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const banner = page.getByRole('dialog', { name: /Cookie & Privacy Settings/i });
    await expect(banner).toBeVisible();
    await page.screenshot({ path: path.join(artifactDirectory, 'cookie-banner-desktop.png') });

    await page.getByRole('button', { name: 'Customize' }).click();
    await expect(page.getByRole('heading', { name: 'Strictly Necessary' })).toBeVisible();
    await expect(page.getByLabel('Allow marketing cookies')).toBeVisible();
    await page.screenshot({ path: path.join(artifactDirectory, 'cookie-settings-desktop.png') });
    await page.getByRole('button', { name: 'Back' }).click();

    // Mobile Cookie Banner compactness across 320px, 360px, 390px, and 430px
    for (const width of [320, 360, 390, 430]) {
        await page.setViewportSize({ width, height: 844 });
        await expect(banner).toBeVisible();
        const mobileOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(mobileOverflow).toBeLessThanOrEqual(1);
        await page.screenshot({ path: path.join(artifactDirectory, `cookie-banner-mobile-${width}.png`) });
    }

    // Reject Optional pauses auto-loading map (privacy respected)
    await rejectConsent(page);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/contact');
    const mapPanel = page.locator('.map-panel');
    await expect(mapPanel.getByRole('button', { name: 'Load Google Map' })).toBeVisible();
    await mapPanel.screenshot({ path: path.join(artifactDirectory, 'google-map-rejected-fallback.png') });
});

test('google map auto-loads cleanly without extra click once optional cookies are accepted', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/contact');
    await acceptConsent(page);

    const mapPanel = page.locator('.map-panel');
    const iframe = mapPanel.locator('iframe');
    await expect(iframe).toBeVisible({ timeout: 10000 });
    await expect(iframe).toHaveAttribute('src', /maps\/embed\?pb=.*M%20S%20Auto%20Sales/);
    await expect(mapPanel.getByRole('link', { name: /Open in Google Maps/i })).toHaveAttribute('href', /place_id:ChIJi58Zc8lRZYcRRYAt-SjbvPU/);
    await expect(mapPanel.getByRole('link', { name: /Get Directions/i })).toHaveAttribute('href', /destination_place_id=ChIJi58Zc8lRZYcRRYAt-SjbvPU/);
    const directionsLinks = page.getByRole('link', { name: /Get Directions/i });
    await expect(directionsLinks).toHaveCount(2);
    for (const link of await directionsLinks.all()) {
        await expect(link).toHaveAttribute('href', /destination_place_id=ChIJi58Zc8lRZYcRRYAt-SjbvPU/);
    }
    await iframe.evaluate((node) => new Promise((resolve) => {
        if (node.contentWindow) {
            node.addEventListener('load', () => resolve(), { once: true });
            setTimeout(resolve, 3500);
        } else {
            resolve();
        }
    }));
    await page.waitForTimeout(1800);
    await mapPanel.screenshot({ path: path.join(artifactDirectory, 'google-map-auto-loaded.png') });
});

test('home image alternatives match the photography and Shopping with Us keeps the approved responsive order', async ({ page }) => {
    const widths = [320, 360, 390, 430, 768, 820, 1024, 1440];

    for (const width of widths) {
        await page.setViewportSize({ width, height: width <= 430 ? 900 : 1080 });
        await page.goto('/');
        await rejectConsent(page);

        const heroImage = page.locator('.dealer-hero-photo img');
        await expect(heroImage).toHaveAttribute('alt', 'Audi interior with a view of the dashboard and steering wheel');

        if (width === 1440) {
            await page.locator('.dealer-hero').screenshot({ path: path.join(artifactDirectory, 'final-home-hero-alt-1440.png') });
        }

        await page.goto('/about');
        await waitForPageImages(page);
        const shoppingSection = page.locator('.about-local-section');
        const copyBox = await page.locator('.about-local-copy').boundingBox();
        const photoBox = await page.locator('.about-shopping-photo').boundingBox();
        expect(copyBox).not.toBeNull();
        expect(photoBox).not.toBeNull();

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(1);

        if (width <= 1024) {
            expect(copyBox.y).toBeLessThan(photoBox.y);
        } else {
            expect(photoBox.x).toBeLessThan(copyBox.x);
        }

        if (width === 1440) {
            await shoppingSection.screenshot({ path: path.join(artifactDirectory, 'final-about-desktop-1440.png') });
        } else if (width === 820) {
            await shoppingSection.screenshot({ path: path.join(artifactDirectory, 'final-about-shopping-tablet-820.png') });
        } else if (width === 390) {
            await shoppingSection.screenshot({ path: path.join(artifactDirectory, 'final-about-shopping-mobile-390.png') });
        }
    }
});

for (const width of [320, 390, 768, 1440]) {
    test(`header remains stable through slow 1-2px and threshold scroll cycles at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/');
        await rejectConsent(page);

        const header = page.getByTestId('site-header');
        await expect(header).toBeVisible();
        const baseline = await header.boundingBox();
        expect(baseline).not.toBeNull();

        const scrollPositions = [
            ...Array.from({ length: 60 }, (_, index) => index * 2),
            ...Array.from({ length: 60 }, (_, index) => 120 - index * 2),
            20, 50, 90, 120, 160, 200, 160, 110, 60, 0, 120, 0,
        ];
        for (const y of scrollPositions) {
            await page.evaluate((position) => window.scrollTo({ top: position, behavior: 'instant' }), y);
            const box = await header.boundingBox();
            expect(box).not.toBeNull();
            expect(Math.abs(box.height - baseline.height)).toBeLessThanOrEqual(1);
            expect(Math.abs(box.y)).toBeLessThanOrEqual(1);
        }

        if (width < 768) {
            const menuButton = page.getByRole('button', { name: 'Open navigation' });
            await menuButton.click();
            await expect(page.getByRole('dialog', { name: 'Site navigation' })).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(page.getByRole('dialog', { name: 'Site navigation' })).toBeHidden();
            await expect(menuButton).toBeFocused();
        }
    });
}

test('private team preview displays 8 profiles with loaded WebP portraits and responsive grid columns', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await enterPreview(page);
    await page.goto('/catalog-preview/our-team');
    await rejectConsent(page);

    const cards = page.locator('.team-card');
    await expect(cards).toHaveCount(8);

    for (let i = 0; i < 8; i += 1) {
        const img = cards.nth(i).locator('img');
        await img.scrollIntoViewIfNeeded();
        await expect.poll(async () => img.evaluate((node) => node.complete && node.naturalWidth > 0)).toBe(true);
    }

    const desktopCols = await page.locator('.team-grid').evaluate((grid) => getComputedStyle(grid).gridTemplateColumns.split(' ').length);
    expect(desktopCols).toBe(4);
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(artifactDirectory, 'our-team-desktop-1440.png'), fullPage: true });

    await page.setViewportSize({ width: 768, height: 1024 });
    const tabletCols = await page.locator('.team-grid').evaluate((grid) => getComputedStyle(grid).gridTemplateColumns.split(' ').length);
    expect(tabletCols).toBe(2);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
    await page.screenshot({ path: path.join(artifactDirectory, 'our-team-tablet-768.png'), fullPage: true });

    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        const mobileCols = await page.locator('.team-grid').evaluate((grid) => getComputedStyle(grid).gridTemplateColumns.split(' ').length);
        expect(mobileCols).toBe(1);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
    }
    await page.setViewportSize({ width: 390, height: 900 });
    await page.screenshot({ path: path.join(artifactDirectory, 'our-team-mobile-390.png'), fullPage: true });
});

test('homepage quick search replaces category pills and carries make and model to inventory', async ({ page }) => {
    await enterPreview(page);
    await rejectConsent(page);

    const quickSearch = page.locator('.kenny-home-quick-filter');
    await expect(quickSearch).toBeVisible();
    await expect(page.locator('.kenny-home-inventory-categories')).toHaveCount(0);
    const selects = quickSearch.locator('select');
    await expect(selects.nth(2)).toBeDisabled();
    await selects.nth(1).selectOption('toyota');
    await expect(selects.nth(2)).toBeEnabled();
    await selects.nth(2).selectOption('camry');
    await quickSearch.getByRole('button', { name: 'Show vehicles' }).click();

    await expect(page).toHaveURL(/\/catalog-preview\/inventory\?.*make=toyota.*model=camry/);
    await expect(page.locator('.results-summary-text')).toContainText('Showing 1 vehicle');
});

for (const width of [320, 360, 390, 430, 768, 1024, 1440, 1920]) {
    test(`homepage has no horizontal overflow and captures at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto('/');
        await acceptConsent(page);
        await expect(page.locator('main')).toBeVisible();

        // Scroll through page so lazy images load before full-page screenshot
        await page.evaluate(async () => {
            for (let y = 0; y <= document.body.scrollHeight; y += 600) {
                window.scrollTo(0, y);
                await new Promise((r) => setTimeout(r, 60));
            }
            window.scrollTo(0, 0);
        });
        await page.waitForTimeout(300);

        const dimensions = await page.evaluate(() => ({
            clientWidth: document.documentElement.clientWidth,
            scrollWidth: document.documentElement.scrollWidth,
        }));
        expect(dimensions.scrollWidth).toBeLessThanOrEqual(dimensions.clientWidth + 1);

        await page.screenshot({
            path: path.join(artifactDirectory, `home-${width}.png`),
            fullPage: true,
        });
    });
}

test('inventory, demo camry details, stock search, single-photo gallery, and mobile pages work cleanly', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await enterPreview(page);
    await page.goto('/catalog-preview/inventory?q=%23MS-DEMO-001');
    await rejectConsent(page);

    await expect(page.getByText('2022 Toyota Camry SE').first()).toBeVisible();
    await expect(page.locator('.category-chips-bar.is-inventory')).toHaveCount(0);
    await expect(page.getByText('Private catalog preview')).toHaveCount(0);
    const filterDropdowns = page.locator('details.inventory-filter-dropdown');
    await filterDropdowns.nth(0).locator('summary').click();
    await expect(filterDropdowns.nth(0)).toHaveAttribute('open', '');
    await filterDropdowns.nth(1).locator('summary').click();
    await expect(filterDropdowns.nth(0)).not.toHaveAttribute('open', '');
    await expect(filterDropdowns.nth(1)).toHaveAttribute('open', '');
    await page.keyboard.press('Escape');
    await expect(filterDropdowns.nth(1)).not.toHaveAttribute('open', '');
    await page.screenshot({ path: path.join(artifactDirectory, 'inventory-demo-camry-desktop.png'), fullPage: true });

    // Open Vehicle Details for Toyota Camry SE (no public "demo" wording)
    await page.goto('/catalog-preview/inventory/2022-toyota-camry-se-ms-demo-001');
    await expect(page.getByRole('heading', { name: '2022 Toyota Camry SE', exact: true })).toBeVisible();
    await expect(page.locator('main')).not.toContainText('Demo Preview');
    await expect(page.locator('main')).not.toContainText('Illustrative demonstration listing');
    await expect(page.locator('.gallery-arrows')).toHaveCount(0);
    await expect(page.locator('.gallery-thumbnails')).toHaveCount(0);

    const galleryImg = page.locator('.gallery-main-image img');
    await expect.poll(async () => galleryImg.evaluate((node) => node.complete && node.naturalWidth > 0)).toBe(true);

    const moreInfo = page.locator('details.vehicle-more-info');
    expect(await moreInfo.evaluate((el) => el.open)).toBe(false);
    await moreInfo.locator('summary').click();
    expect(await moreInfo.evaluate((el) => el.open)).toBe(true);
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(artifactDirectory, 'vehicle-details-camry-desktop.png'), fullPage: true });

    // Open Vehicle Inquiry Modal on Demo Camry
    await page.getByRole('button', { name: /Contact Dealer About This Car/i }).click();
    const modal = page.getByRole('dialog');
    await expect(modal).toBeVisible();
    await expect(modal).toContainText('2022 Toyota Camry SE');
    await expect(modal).toContainText('Direct Purchase Only - Full Payment Required at Time of Sale.');
    await expect(modal).toContainText('Online Inquiry Unavailable');
    await modal.screenshot({ path: path.join(artifactDirectory, 'vehicle-inquiry-modal-desktop.png') });
    await page.keyboard.press('Escape');

    // Mobile 390px pass for Inventory, VDP, About, Contact
    await page.setViewportSize({ width: 390, height: 900 });
    for (const [route, filename] of [
        ['/catalog-preview/inventory', 'inventory-preview-camry-390.png'],
        ['/catalog-preview/inventory/2022-toyota-camry-se-ms-demo-001', 'vehicle-details-camry-mobile-390.png'],
        ['/about', 'about-390.png'],
        ['/contact', 'contact-390.png'],
    ]) {
        await page.goto(route);
        await expect(page.locator('main')).toBeVisible();
        await page.evaluate(async () => {
            for (let y = 0; y <= document.body.scrollHeight; y += 600) {
                window.scrollTo(0, y);
                await new Promise((r) => setTimeout(r, 50));
            }
            window.scrollTo(0, 0);
        });
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
        await page.screenshot({ path: path.join(artifactDirectory, filename), fullPage: true });
    }
});

test('captures versioned logos, policy layout, compact review fallback state, contact, and mobile menu', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto('/');
    await acceptConsent(page);

    // Confirm the current v6 logo is rendered and loaded in Header & Footer.
    const headerLogoSrc = await page.locator('.header-logo img').getAttribute('src');
    const footerLogoSrc = await page.locator('.footer-brand .brand-logo img').getAttribute('src');
    expect(headerLogoSrc).toContain('ms-auto-logo-v6.png');
    expect(footerLogoSrc).toContain('ms-auto-logo-v6.png');
    await expect.poll(async () => page.locator('.header-logo img').evaluate((n) => n.complete && n.naturalWidth > 0)).toBe(true);
    await expect.poll(async () => page.locator('.footer-brand .brand-logo img').evaluate((n) => n.complete && n.naturalWidth > 0)).toBe(true);

    await page.getByTestId('site-header').screenshot({ path: path.join(artifactDirectory, 'header-desktop.png') });
    await page.locator('.header-logo').screenshot({ path: path.join(artifactDirectory, 'new-logo-v6.png') });
    await page.locator('.footer-brand .brand-logo').screenshot({ path: path.join(artifactDirectory, 'new-logo-footer-v6.png') });
    await page.locator('footer').screenshot({ path: path.join(artifactDirectory, 'footer-desktop.png') });
    await expect(page.locator('.reviews-section')).toHaveCount(0);
    await page.locator('.dealer-about').scrollIntoViewIfNeeded();
    await waitForPageImages(page);
    await page.getByTestId('site-header').evaluate((header) => { header.style.visibility = 'hidden'; });
    await page.locator('.dealer-about').screenshot({ path: path.join(artifactDirectory, 'home-local-dealership.png') });
    await page.locator('.location-section').screenshot({ path: path.join(artifactDirectory, 'google-reviews-unavailable-google-link.png') });
    await page.getByTestId('site-header').evaluate((header) => { header.style.visibility = ''; });
    await page.evaluate(() => window.scrollTo(0, 0));

    await page.getByRole('button', { name: 'Inquire Now' }).click();
    await expect(page.getByRole('dialog', { name: /contact/i })).toBeVisible();
    await page.getByRole('dialog', { name: /contact/i }).screenshot({ path: path.join(artifactDirectory, 'contact-modal-desktop.png') });
    await page.keyboard.press('Escape');

    for (const [route, name] of [
        ['/about', 'about-desktop'],
        ['/contact', 'contact-desktop'],
        ['/warranty', 'warranty-desktop'],
        ['/guarantee', 'guarantee-desktop'],
    ]) {
        await page.goto(route);
        await page.evaluate(async () => {
            for (let y = 0; y <= document.body.scrollHeight; y += 600) {
                window.scrollTo(0, y);
                await new Promise((r) => setTimeout(r, 60));
            }
            window.scrollTo(0, 0);
        });
        await page.waitForTimeout(300);
        await page.screenshot({ path: path.join(artifactDirectory, `${name}.png`), fullPage: true });
    }

    // Close-up of fixed Warranty "Before You Complete Your Purchase" section
    await page.goto('/warranty');
    const processSection = page.locator('.buyer-process');
    await expect(processSection.locator('.buyer-process-panel')).toBeVisible();
    await processSection.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await page.waitForTimeout(150);
    await processSection.screenshot({ path: path.join(artifactDirectory, 'warranty-before-purchase-fixed.png') });

    // Mobile Navigation screenshot
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto('/');
    await page.getByRole('button', { name: 'Open navigation' }).click();
    const menu = page.getByRole('dialog', { name: 'Site navigation' });
    await expect(menu).toBeVisible();
    await menu.screenshot({ path: path.join(artifactDirectory, 'mobile-menu-390.png') });
});

for (const width of [320, 390, 768, 1024, 1440, 1920]) {
    test(`V6 acceptance pages are complete and balanced at ${width}px`, async ({ page, context }) => {
        test.setTimeout(180_000);
        await page.setViewportSize({ width, height: width <= 390 ? 900 : 1080 });

        await context.clearCookies();
        await page.goto('/');
        const cookieBanner = page.getByRole('dialog', { name: /Cookie & Privacy Settings/i });
        await expect(cookieBanner).toBeVisible();
        await cookieBanner.screenshot({ path: path.join(artifactDirectory, `cookie-banner-${width}.png`) });
        await acceptConsent(page);

        await enterPreview(page);
        const routes = [
            ['/catalog-preview/inventory', 'inventory-preview'],
            ['/catalog-preview/inventory/2022-toyota-camry-se-ms-demo-001', 'vehicle-details-preview'],
            ['/', 'home'],
            ['/about', 'about'],
            ['/our-team', 'our-team'],
            ['/warranty', 'warranty'],
            ['/guarantee', 'guarantee'],
            ['/contact', 'contact'],
        ];

        for (const [route, name] of routes) {
            await page.goto(route);
            await expect(page.locator('main')).toBeVisible();
            await page.evaluate(async () => {
                for (let y = 0; y <= document.body.scrollHeight; y += 700) {
                    window.scrollTo(0, y);
                    await new Promise((resolve) => setTimeout(resolve, 35));
                }
                window.scrollTo(0, 0);
            });
            await page.waitForTimeout(150);
            await waitForPageImages(page);

            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            expect(overflow).toBeLessThanOrEqual(1);
            await page.screenshot({ path: path.join(artifactDirectory, `${name}-${width}.png`), fullPage: true });
        }

        if (width === 1440) {
            await page.goto('/about');
            await page.locator('.about-editorial-hero').screenshot({ path: path.join(artifactDirectory, 'about-banner.png') });
            await page.locator('.about-local-section').screenshot({ path: path.join(artifactDirectory, 'about-shopping-with-us.png') });
            await page.locator('.about-team-preview').screenshot({ path: path.join(artifactDirectory, 'about-meet-our-team.png') });

            for (const [route, selector, filename] of [
                ['/our-team', '.page-banner', 'our-team-banner.png'],
                ['/warranty', '.page-banner', 'warranty-banner.png'],
                ['/guarantee', '.page-banner', 'guarantee-banner.png'],
                ['/contact', '.contact-utility-header', 'contact-banner.png'],
                ['/catalog-preview/inventory', '.inventory-masthead', 'inventory-banner.png'],
            ]) {
                await page.goto(route);
                await page.locator(selector).screenshot({ path: path.join(artifactDirectory, filename) });
            }
        }
    });
}
