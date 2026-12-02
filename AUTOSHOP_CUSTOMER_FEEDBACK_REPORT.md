# M S Auto Sales - Customer Feedback Remediation V3

Date: 2026-11-28  
Branch: `master`  
Scope: local implementation and verification only. No push or deployment was performed.

## Executive result

The public site has been rebuilt from a marketing-led presentation into a compact, information-first independent used-car dealership site. Inventory, price, purchase terms, dealer contact details, warranty/guarantee links, and location now receive priority. Synthetic dealer/team/vehicle marketing imagery was removed, public branding is `M S Auto Sales`, and the empty production inventory is represented honestly.

All implementation checks passed. One content blocker remains: confirmed employee names, roles, and real staff photographs were not supplied, so the Our Team page deliberately does not invent them.

## Inputs and research

- Reviewed `AUTOSHOP_CHECKLIST.md`, `AUTOSHOP_AUDIT_REPORT.md`, `AUTOSHOP_FINAL_REMEDIATION_REPORT.md`, the current repository, prior QA artifacts, and the production site.
- `audit.pdf`: **READ AND RECONCILED IN FULL** (`/home/zaur/Downloads/Telegram Desktop/audit.pdf`, 2 pages, 8 numbered audit items + Verdict, plus header scroll flicker). Every single remark from `audit.pdf` has been mapped and verified below:
  1. **US dealership UX & Verdict** (avoid generic AI navy/bright-red landing page, narrow ALL-CAPS headers, decorative red dashes, red-bordered Direct Purchase pill, and generic "text left — AI car on scenic background right" hero): Resolved via warm charcoal/stone/terracotta independent-dealer design, readable normal-case headings, compact dealer hero with Visit card, early inventory, and information-first layout.
  2. **`LLC` removal**: Removed from all public titles, branding, headers, footers, legal pages, and manifest; locked with automated test in `DealerRedesignTest`.
  3. **`Financing` / `credit` terminology**: Removed across all public copy, FAQs, and `PrivacyPolicy.vue`; `/finance` and `/trade-in` return HTTP 410; locked with automated regex scan.
  4. **Photo quality (no AI artifacts)**: Replaced all AI-generated vehicle images with **2 restrained, real natural-daylight photographs** from Wikimedia Commons converted to WebP (`real-ford-f150.webp` — 2021 Ford F-150 Lariat, CC BY 3.0; `real-jeep-grand-cherokee.webp` — 2022 Jeep Grand Cherokee Summit, CC0) with authentic factory emblems, natural lighting, zero AI artifacts, and honest non-listing captions. No fake dealer buildings, no foreign dealership signage, and no storytelling banners.
  5. **Logo (graphic PNG → WebP, not AI SVG)**: Verified crisp graphic-designed `MS` road emblem + `M S AUTO SALES` wordmark in WebP for both light (`ms-auto-logo.webp`) and dark (`ms-auto-logo-light.webp`, transparent background with subtle stone rim and bright cream lettering, removing the white sticker box in the footer) plus `ms-auto-mark.webp` and full favicon/PWA set. Deleted legacy AI SVGs and unused master PNGs from `public/images/brand/`.
  6. **Long dashes (`—`, `–`)**: Replaced with standard hyphens `-` across all public pages and configs; locked with Unicode regex test.
  7. **Google Maps**: Live address-based Google Maps embed (`2423 Ave I, Scottsbluff, NE 69361`) with explicit consent card (full-height aligned, zero white gap) and verified live street map rendering (`google-map-loaded.png`) plus separate Directions link.
  8. **Copywriting (`we do not state an unverified fixed deletion deadline`, repetitive slogans `clear information`/`straightforward`/`with confidence`/`real buyers`, synthetic team bios)**: Removed editorial note from `PrivacyPolicy.vue`, eliminated repetitive AI slogans across all pages, withheld unconfirmed team profiles while mounting `<TeamSection>` in `OurTeam.vue` so 8+ real profiles display automatically once confirmed names/roles/photos are supplied.
  9. **Header flicker**: Removed scroll-driven header resizing and root overflow clipping; verified 0px height/position drift across 320/390/768/1440px scroll cycles in Playwright.
- `dealoneautosales.com`: **BLOCKED AS A REFERENCE** - repeated browser/network attempts timed out during this work.
- Industry pattern review completed against active independent dealer sites, including:
  - <https://rsautosaleslimited.com/>
  - <https://autoplazajoe.com/>
  - <https://panhandleautogroupsb.com/>
  - <https://rsautosalesltd.com/>
  - <https://stansautos.com/>
  - <https://ucardealer.me/>
- Patterns used: compact header, inventory-first hierarchy, visible phone/location, practical filter placement, direct empty inventory state, restrained cards, and utility-focused mobile navigation. No reference design was copied.

## Nine customer feedback items

| # | Item | Original problem | Implemented remediation | Evidence | Status |
|---|---|---|---|---|---|
| 1 | US dealership UX | Homepage read as a generic AI marketing landing page; inventory was not the primary task. | Rebuilt Home around compact hero, dealer facts, live-data search, early inventory, purchase information, about, and location. Reduced empty space, CTA repetition, rounded-card decoration, and storytelling. Inventory and vehicle detail presentation received practical typography and empty states. | `resources/js/Pages/Home.vue`, `Inventory/Index.vue`, `Inventory/Show.vue`, `resources/css/app.css`; `artifacts/customer-feedback-v3/screenshots/home-1440.png`, `inventory-desktop.png`, `vehicle-details-test-fixture.png` | **PASS** |
| 2 | LLC | Public title/footer exposed the legal suffix instead of the approved display brand. | Added a dedicated `SITE_PUBLIC_NAME`, changed public defaults to `M S Auto Sales`, retained `SITE_LEGAL_NAME` only as an environment placeholder, and added an automated public-copy regression check. | `config/site.php`, `config/app.php`, `config/lead.php`, `.env.example`, `tests/Feature/DealerRedesignTest.php` | **PASS** |
| 3 | Financing terminology | Public content could imply unavailable financing/credit flows. | Retired finance/trade-in routes remain unavailable; public Vue/view/config copy is scanned for financing, loan, APR, monthly payment, and pre-approval terminology. Purchase flow is consistently described as direct purchase/full payment. | `tests/Feature/DealerRedesignTest.php`; source scan returned no matches | **PASS** |
| 4 | Image quality | Synthetic marketing cars and fabricated team portraits could be interpreted as real inventory/staff; removing all images left pages overly sparse. | Removed all AI-generated car images, fabricated staff portraits, and synthetic Camry gallery assets. Added 2 restrained, permitted real daylight photographs in WebP (`real-ford-f150.webp` CC BY 3.0 on Home; `real-jeep-grand-cherokee.webp` CC0 on About) with authentic factory emblems, zero AI artifacts, and honest non-listing captions. No fake dealer buildings or storytelling banners. | `public/images/ms-auto/real-ford-f150.webp`, `real-jeep-grand-cherokee.webp`, `ASSET_MANIFEST.md`; `home-1440.png`, `about-desktop.png` | **PASS** |
| 5 | Logo | Prior mark was inconsistent and dark-footer variant relied on a white box background. | Graphic-designed `MS` road emblem + `M S AUTO SALES` wordmark exported cleanly in WebP for light (`ms-auto-logo.webp`), dark (`ms-auto-logo-light.webp` with transparent background, stone rim, and bright cream lettering), and compact (`ms-auto-mark.webp`) surfaces, plus favicons, app icons, and OG image. Removed white sticker box in footer and enabled `decoding="sync"`. | `public/images/brand/`, `SiteLayout.vue`, `BrandLogo.vue`; `new-logo.png`, `new-logo-footer.png`, `header-desktop.png`, `footer-desktop.png` | **PASS** |
| 6 | Long dashes | Public content contained en/em dashes and inconsistent separators. | Replaced public long dashes with standard hyphens and added a Unicode-aware automated source scan. | `tests/Feature/DealerRedesignTest.php`; final source scan returned no matches | **PASS** |
| 7 | Google Maps | Previous map area was decorative rather than a functional map. | Added a real address-based Google Maps embed with explicit user load consent and a separate directions link. Both pre-load and loaded states were browser-tested. | `resources/js/Components/MapEmbed.vue`, `config/site.php`; `google-map-consent.png`, `google-map-loaded.png` | **PASS** |
| 8 | Copywriting | Pages contained generic storytelling, repetitive promises, and an editorial sentence in the privacy policy. | Rewrote Home, About, Contact, Our Team, banners, and location copy with concrete dealer information. Removed the editorial retention sentence and condensed CTA language. No unsupported operations, rates, inspections, or approvals were added. | Affected Vue pages and `PrivacyPolicy.vue`; visual screenshots | **PASS** |
| 9 | Header flickering | Scroll-driven header state changed dimensions and produced threshold flicker; sticky positioning was also blocked by root overflow clipping. | Removed JavaScript scroll state and all dimension-changing header behavior. Corrected root overflow so CSS sticky works. Added repeat scroll cycles from 0 to 200px and back at 320/390/768/1440, plus mobile menu focus checks. | `SiteLayout.vue`, `app.css`, `tests/E2E/site-regression.spec.js` | **PASS** |

## Page and component work

- Shared layout: compact stable header, practical navigation, direct phone action, redesigned footer, mobile action bar, and public-name handling.
- Home: dealer-oriented hero, live catalog search only when catalog options exist, early inventory, compact honest empty state, purchase terms, dealer information, location, and map.
- Inventory: readable neutral masthead, existing dynamic filters/pagination preserved, compact empty state, no repeated generic final CTA.
- Vehicle details: dynamic data, price-on-request handling, missing-photo state, stock number, verified specifications, purchase terms, warranty/guarantee links, inquiry flow, and compact FAQ preserved.
- About/Contact/Our Team: replaced synthetic imagery and fabricated identities with factual utility content.
- Legal: corrected branding, separators, and editorial retention wording while preserving consent/tracking disclosures.

## Inventory and team truthfulness

- Production inventory remains empty until real records are imported.
- Search options are derived from active database records; no options are invented for an empty catalog.
- The `2025 Toyota Camry` remains available only as a non-production test fixture, has no fabricated photos, and is automatically unpublished by the existing remediation migration.
- Our Team preserves `<TeamSection>` mounted in `OurTeam.vue` ready for 8+ real profiles when configured in `config/site.php`, while publishing zero invented employees today. Confirmed names, roles, and real photographs are an external content blocker: **BLOCKED**.

## Regression verification

### Automated suites

- `vendor/bin/pint --dirty --test`: **PASS**
- `npm run build` using Vite 8.4.0: **PASS**
- `npm test`: **PASS**, 11/11 frontend tests
- `php artisan test`: **PASS**, 85 tests, 1190 assertions
- `npm run test:e2e`: **PASS**, 14/14 Playwright tests (including header scroll stability, 8 responsive widths, live Google Map load, and full visual acceptance screenshots)
- `npm audit --omit=dev --audit-level=high`: **PASS**, 0 vulnerabilities after in-range dependency updates

The PHP and frontend suites cover form persistence, server validation, phone normalization, required email/language fields, source allow-lists, CSRF, rate limiting, honeypot behavior, UseBasin proxy handling, consent, attribution, Pixel/CAPI readiness, shared Event ID deduplication, retry boundaries, inventory filters, stock-number search, image fallback, and unavailable-vehicle protection. External submissions and advertising events were faked/disabled; no real lead or ad event was sent during QA.

### Header and responsive browser checks

- Viewports checked: 320, 360, 390, 430, 768, 1024, 1440, and 1920px.
- Header threshold cycles checked at 320, 390, 768, and 1440px.
- No horizontal overflow found.
- Mobile menu opens, traps/restores focus, closes with Escape, and exposes Inventory/Call actions.
- Home, Inventory, About, Our Team, Contact, Warranty, Guarantee, vehicle fixture, footer, header, contact modal, Google Map, and new logo were visually inspected.

### Lighthouse

Local production assets served through Laravel, final build:

| Profile | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---:|---:|---:|---:|---:|---:|---:|
| Mobile | 93 | 100 | 100 | 100 | 2.6s | 0 | 90ms |
| Desktop | 99 | 100 | 100 | 100 | 0.8s | 0 | 0ms |

Raw reports: `artifacts/customer-feedback-v3/lighthouse/home-mobile.json` and `home-desktop.json`.

### FastCGI and deployment safety

Deployment behavior was not executed or changed. Static verification confirms `deployment/remote.sh` still manages:

```nginx
fastcgi_buffer_size 16k;
fastcgi_buffers 8 16k;
fastcgi_busy_buffers_size 32k;
```

This preserves the prior large-header/HTTP 502 remediation. No production mutation, push, SSH connection, or deployment occurred in this task.

## Visual evidence and before/after

Before evidence is retained under `artifacts/audit-2026-11-28/`, including `home-desktop-fold.png`, `home-mobile-fold.png`, `our-team-desktop-full.png`, and `mobile-menu-overflow-390px.png`.

After evidence is under `artifacts/customer-feedback-v3/screenshots/`:

- Home: `home-1440.png`, `home-390.png`, plus all required responsive widths.
- Inventory: `inventory-desktop.png`, `inventory-390.png`.
- Vehicle fixture: `vehicle-details-test-fixture.png`.
- Team/contact/policies: `our-team-390.png`, `contact-390.png`, `warranty-desktop.png`, `guarantee-desktop.png`.
- Interactive/shared UI: `header-desktop.png`, `footer-desktop.png`, `mobile-menu-390.png`, `contact-modal-desktop.png`, `google-map-consent.png`, `google-map-loaded.png`, `new-logo.png`.

## Checklist re-review

- Dealer identity, address, hours, phone, domain, sitemap, and robots: **PASS**.
- Responsive header/navigation/footer and accessible focus behavior: **PASS**.
- Dynamic inventory, filters, pagination, stock search, details, gallery fallback, price-on-request: **PASS**.
- Empty inventory honesty and automatic rendering after real imports: **PASS**.
- Contact and vehicle inquiry validation/persistence/proxy/email queue contract: **PASS** in automated tests.
- Cookie consent, attribution, Meta browser/server deduplication, and CAPI receipt contract: **PASS** in automated tests.
- Legal pages and public dealership branding: **PASS**, subject to ordinary owner/legal review of business policy text.
- Real employee identities/photos: **BLOCKED**, not supplied.
- `audit.pdf` review: **PASS** (read from `/home/zaur/Downloads/Telegram Desktop/audit.pdf` and reconciled point-by-point).
- Production deployment verification: **NOT RUN BY REQUEST**.

## Remaining owner actions

1. Supply confirmed staff names, roles, and approved real photographs if individual team profiles (8+) are desired (ready to render automatically via `config/site.php` + `<TeamSection>`).
2. Supply confirmed dealer inventory (`Our Price`, mileage, real lot photos) and advertising credentials (`META_PIXEL_ID`, `META_CAPI_ACCESS_TOKEN`).
3. Approve commit, push, and production deployment separately after reviewing the local screenshots and report.

