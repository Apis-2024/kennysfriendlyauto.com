# Change report — 2026-12-02 — kennysfriendlyauto.com

## Scope

Redesigned the homepage, shared header and footer; created a new logo and matching site icons; restored Kenny editorial imagery already present in the repository history; and configured a local `.env` for development. Removed MS Auto Sales identity from the shared site configuration and key public surfaces reached from the homepage. No lead, CAPI, consent, inventory query, or route logic was changed.

## Git

- Started and ended on branch `main`, HEAD `ef6ffb8`.
- The working tree already contained a large copied-project diff when work began. Existing changes were preserved.
- No commit, push, migration, seed, or deployment was performed.

## Files and behavior

- `resources/js/Pages/Home.vue`, `resources/css/app.css`: revised homepage in navy, vivid blue, sunshine yellow, pale blue, and warm white. The main container is capped at 1440 px. The hero, vehicle search, dynamic inventory, buyer steps, contact CTA, reviews, and location keep their original order and behavior; all homepage display copy was rewritten. Major sections now have distinct backgrounds and less repetitive container treatment. No MS dealership photo or MS-specific promises on the homepage.
- `resources/js/Layouts/SiteLayout.vue`: dark blue header with a yellow information strip and clear contact action; footer has a new editorial contact lead-in, revised link-group headings and practical copy. Existing navigation links, legal links, phone tracking, consent controls, and contact modal sources remain wired.
- `public/images/brand/kennys-friendly-auto-*.svg`, favicon PNG/ICO files, `public/site.webmanifest`, `resources/views/app.blade.php`, `resources/js/Components/BrandLogo.vue`: after user review, the first custom square car logo was replaced with a faithful blue/yellow adaptation of the user's supplied prior Kenny's Friendly Auto logo. It has light and dark variants for header/footer, plus a separate compact car mark for icons and small screens. Icon URLs were bumped to `?v=9` for cache refresh.
- `config/site.php`, `config/app.php`, `config/lead.php`, `config/services.php`, `.env.example`: Kenny's Friendly Services defaults and removal of copied MS place ID. The team array is empty because the copied staff identities and portraits belong to MS Auto Sales.
- `.env` (ignored): preserved existing APP_KEY and configured local SQLite, file session/cache, sync queue, log mailer, Kenny's contact data, and disabled Meta/Google integrations. A pre-edit backup was kept outside the repository at `/tmp/kennysfriendlyauto-env-before-redesign`.
- `resources/js/Pages/About.vue`, `Contact.vue`, `OurTeam.vue`, `Inventory/Index.vue`, `Inventory/Show.vue`, `BuyerInformation.vue`, shared location/map/CTA/SEO components and layout: removed copied MS location/name/photo references and unsupported staff presentation without changing public routes or form contracts.
- `tests/Feature/DealerRedesignTest.php`, `tests/Feature/ExampleTest.php`: updated identity and asset expectations while retaining lead and inventory assertions.
- `docs/project/PROJECT_PROFILE.md`: records known sources and unresolved dealer data.

The first logo exploration used `imagegen`; the user rejected the resulting square-car design. Two edits of the user's attached prior logo with `imagegen` were inspected and discarded because of blurred edges and extra rendered detail. The selected artwork preserves the supplied lettering and car/road composition, remapping its colors in a self-contained SVG asset with an embedded lossless copy of the user image. The standalone icon is a simple native SVG car. The public display name was aligned to the supplied logo: Kenny's Friendly Auto. The former repository and directory listings use Kenny's Friendly Services, so that legal/business identity still needs owner verification before production.

## Invariants

Lead persistence, UseBasin dispatch, UUID idempotency, Pixel/CAPI receipt, consent and English-only Meta gate were not edited. Dynamic available-vehicle scopes and VDP routes are intact. No inventory or team media was fabricated or replaced.

## Verification

- `php artisan test --compact`: PASS, 93 tests and 1469 assertions.
- `npm test`: PASS, 11 tests.
- `npm run build`: PASS.
- Local browser: `/` returned 200 at 1600×900 and 390×844; the desktop content container measured 1440 px. After the final logo change, header and footer logo images loaded at both viewport sizes, the page title used Kenny's Friendly Auto, and there were no JavaScript page errors, broken images, or horizontal overflow. Mobile nav and contact modal opened after rejecting optional cookies. `/inventory` and `/contact` also returned 200 with the revised shared header/footer. Screenshots: `/tmp/kennys-new-logo-desktop.png`, `/tmp/kennys-new-logo-mobile.png`, `/tmp/kennys-clean-header-desktop.png`, `/tmp/kennys-clean-footer.png`.
- `php artisan app:integrations:check`: FAIL, `USEBASIN_FORM_ENDPOINT is missing or invalid`. No Kenny endpoint was available, so no unrelated endpoint was configured.
- Meta Events Manager/Test Events, real business lead delivery, live site, production FPM/queue: NOT VERIFIED.

## Risks and next data needed

- Local SQLite has no active available inventory. The real Kenny vehicle feed/table and photos still need to be connected and checked before launch.
- Business form delivery needs Kenny's UseBasin endpoint and a confirmed notification recipient. Local mail uses the log driver; Meta remains disabled without Kenny credentials.
- Former Kenny repository hours (weekdays 9–5, weekends closed) conflict with some third-party listings. Confirm them with the dealer before production. Confirm the customer email and warranty/guarantee terms as well.

## Follow-up — local homepage preview with vehicles

- Ran `php artisan db:seed --class=Database\\Seeders\\KennyLocalPreviewSeeder` on the local SQLite database after copying it to `/tmp/kennys-local-before-preview-seed-2026-12-02.sqlite`. No migration, reset, production seed, admin user, commit, push, or deploy was performed.
- Added `KennyLocalPreviewSeeder`: the existing Camry preview plus Ford F-150 and Subaru Outback sample records. All three are inactive and isolated from public `/` and `/inventory`; no live Kenny stock, VIN, price, or mileage was invented for the two new cards. Each uses an existing matching image in the repository. The local database now has four vehicle rows in total, three preview images, zero active available vehicles, zero users, and zero leads.
- Expanded the private catalog scope in `HomeController`, `InventoryController`, and `VehicleController` from one sample stock number to the `MS-DEMO-` prefix. The preview notice now describes multiple vehicles. Local loopback access to `/catalog-preview` is enabled for review; nonlocal environments retain the token requirement. `VehicleCard.vue` omits the year separator when a preview vehicle has no verified year.
- `.env` (ignored, mode 600) enables the local preview and contains a random private preview token. Secrets were not added to Git or printed. The local server is running at `http://127.0.0.1:8092` for review.
- Verification: `php artisan test` PASS, 94 tests / 1521 assertions; `npm test` PASS, 11; `npm run build` PASS. Focused test confirms idempotence, three private cards, private VDP and public isolation. Browser at 1440×900 and 390×844: three image cards loaded, no horizontal overflow, preview notice visible. `app:integrations:check` still fails on the missing Kenny UseBasin endpoint; real Meta delivery and production remain unverified.

## Follow-up — homepage inventory block and categories

- The homepage inventory block now displays all currently available body-type categories immediately above its vehicle cards, with links to the matching inventory filters. The vehicle query remains capped at six cards and requires both `is_active` and `status=available` on the public site. The category query no longer cuts off after six types.
- Header, mobile, and footer Home/Inventory links keep visitors inside `/catalog-preview` while reviewing sample vehicles. On local loopback only, `/` uses the marked sample preview when there are no active public listings. This makes the homepage reviewable at the URL the user opened while keeping sample stock inactive and absent from production inventory.
- Verification: `php artisan test --compact` PASS, 96 tests / 1550 assertions; `npm test` PASS, 11; `npm run build` PASS. Browser at 1440×900 and 390×844 showed three cards, four category links, three loaded photos, no horizontal overflow, and an explicit sample-data notice. The SUV category link opened `/catalog-preview/inventory?body_type=suv` and returned one matching card. `app:integrations:check` still fails because the Kenny UseBasin endpoint is missing. Production deployment and real inventory import were not performed.

## Follow-up — wide catalog and private team preview

- `Inventory/Index.vue` and `app.css`: the catalog results now span the available page width. Filters sit above the cards in a horizontal bar: make, model, and body style use selects; price, year, mileage, and extra attributes open as dropdown panels. Existing search fields, URL parameters, apply/reset actions, and server queries remain unchanged. Cards use four columns on wide screens, then three, two, and one as the viewport narrows.
- Added eight named, photo-backed cards to the access-controlled `/catalog-preview/our-team` route. The portrait assets came from this repository's prior Kenny team assets and are illustrative. `site.team` stays empty on the public `/our-team` route until the dealer supplies verified staff identities and photos. The preview is marked, excluded from indexing, and uses the existing preview access middleware; the preview navbar links to it.
- Updated the responsive team E2E case to target the private preview and added a feature assertion for preview access, eight profiles, and public isolation. No inventory, lead, form, consent, Meta, or business delivery logic changed.
- Verification: `php artisan test --compact` PASS, 96 tests / 1573 assertions; focused feature test PASS, 9 tests / 317 assertions. `npm test` PASS, 11; `npm run build` PASS; `git diff --check` PASS. Manual browser checks at 1440 and 390 px: body-type and price filters update results and URL, no horizontal overflow. Team preview at 1440/768/390 px: eight cards, eight loaded portraits, 4/2/1 columns, no overflow, `noindex,nofollow`. `app:integrations:check` remains blocked by the missing Kenny UseBasin endpoint; live delivery and production deployment were not checked.

## Follow-up — eight new team portraits for local review

- Generated eight distinct documentary-style portrait images using the built-in image generation tool, then saved optimized 640×800 WebP assets under `public/images/kennys/team/`. The former team portraits are no longer referenced by the active profile data. Names, roles, and short biographies in `config/team_preview.php` are temporary design content, not verified employee identities.
- The local `.env` now sets `TEAM_DEMO_ENABLED=true`. `config/site.php` enables these profiles only when `APP_ENV=local` and that flag is true. This makes `/our-team` and the About team strip reviewable at their ordinary URLs in local development. Other environments leave the public team empty; the access-controlled preview route still shows the design. The local team page has `noindex,nofollow`, and portrait alt text identifies the images as illustrative. No public text calls them generated.
- Browser verification at 1440 and 390 px: eight cards and eight photos loaded, zero horizontal overflow, and the expected `noindex,nofollow` meta directive. Runtime check returned eight team members in local mode and zero with `APP_ENV=production` even when `TEAM_DEMO_ENABLED=true`. `php artisan test --compact` passed (96 tests, 1573 assertions), `npm test` passed (11), `npm run build`, Pint, and `git diff --check` passed. `app:integrations:check` still reports a missing Kenny UseBasin endpoint. The page did not alter forms, lead delivery, inventory, consent, or Meta tracking. Full generation prompts are in `docs/project/TEAM_PORTRAIT_PROMPTS.md`.

## Follow-up — team leadership and catalog search layout

- Jordan Hale is now Sales Manager and Marcus Reed is General Manager in the temporary local team data. The other six roles and all portrait assets remain in place.
- Inventory masthead and results now use a maximum 1440 px container. The rounded category links in the homepage inventory section were replaced by a compact search form with body style, make, dependent model, year range, and price range. It navigates to the existing inventory filter path. The inventory page retains its category shortcuts and full filter bar; server query contracts are unchanged.
- Removed visible private-preview banners from the homepage, inventory page, vehicle detail, and team page; removed the unused banner component and styles. Temporary stock IDs with `MS-DEMO-` no longer appear on vehicle cards or the vehicle detail page. The preview vehicle inquiry remains disabled, with neutral availability wording in its modal. Preview routes retain token/loopback access control and `noindex,nofollow`; demo vehicles remain inactive and outside public inventory.
- Verification after the homepage placement correction: `php artisan test --compact` passed (96 tests, 1567 assertions), `npm test` passed (11), `npm run build` and `git diff --check` passed. Browser at 1600 px measured a 1440 px inventory content container; at 1440 and 390 px there was no horizontal overflow. The homepage quick form replaced the rounded links, while four inventory category shortcuts remained. Selecting Toyota enabled only the Camry model; applying make/model navigated to the matching inventory URL and returned one car. Homepage and VDP no longer rendered the preview banner. Existing integration limitation remains the missing Kenny UseBasin endpoint; production and live delivery were not checked.

## Follow-up — About map, catalog shortcuts, buyer policy pages

- Removed the redundant body-style chip row from `Inventory/Index.vue`; the horizontal body-style filter and existing query behavior remain. Updated the E2E expectation for that row.
- Replaced the About hero photo with the existing privacy-aware `MapEmbed`, added a company/location frame, and removed the duplicate lower map section. The map action bar and consent fallback now lead with the site display name while retaining the exact address and directions. `config/site.php`, `.env.example`, and the ignored local `.env` point map links and embeds to the business listing in the user's Google Maps link. That listing currently says Kenny's Friendly Services, not Kenny's Friendly Auto; only the listing owner can change Google's own label.
- Reworked Warranty and Guarantee with a distinct policy hero, prominent limits, compact document-style detail cards, and a clearer buyer checklist. All policy strings in `config/buyer_information.php`, routes, modal actions, and purchase links were retained.
- No lead, UseBasin, CAPI, consent, Meta deduplication, inventory query, VDP, SEO, or PWA logic changed. No migration, seed, deploy, commit, or push was performed. Branch remains `main` at `ef6ffb8`; earlier working-tree changes were preserved.
- Verification: `php artisan test --compact` PASS (96 tests, 1567 assertions), `npm test` PASS (11), `npm run build` PASS, `git diff --check` PASS. Manual Playwright checks at 1440 and 390 px found the About map, no inventory chips, no JavaScript errors, and no horizontal overflow. Manually loading the Google iframe showed the Bolivar business point and Google listing card. `php artisan app:integrations:check` remains FAIL because `USEBASIN_FORM_ENDPOINT` is missing locally. Real Meta delivery, public lead delivery, and production availability were not verified.

## Follow-up — filter dropdown behavior and one-row header

- `Inventory/Index.vue`: opening Price, Year, Mileage, or More now closes any other open filter panel. Panels also close on outside pointer input and Escape, which returns focus to the active summary. Filter values, query parameters, and server-side search remain unchanged. Added an E2E assertion for exclusive opening and Escape behavior.
- `SiteLayout.vue` and `app.css`: removed the yellow hours/address topbar. Primary navigation is aligned to the right, uses slightly larger text, a soft hover fill, and a light active capsule instead of an underline. Header phone and contact CTA remain available at desktop widths; mobile menu remains intact. Business hours and address remain on the Contact page, in the mobile menu, and in the footer.
- Verification: `php artisan test --compact` PASS (96 tests, 1567 assertions), `npm test` PASS (11), `npm run build` PASS, `git diff --check` PASS. Browser checks at 1440, 1160, 1120, and 390 px found one open dropdown at a time, Escape/outside-close behavior, no topbar, no JavaScript errors, and no horizontal overflow. A body-style selection updated the URL and returned one matching card; the header contact action opened its modal. No migration, seed, commit, push, or deploy was performed. Lead, CAPI, consent, inventory backend, and production configuration were not changed.
