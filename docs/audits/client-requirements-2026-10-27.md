# Selective Wheels — final client requirements

Date: 2026-10-27. Starting checkout: clean `dev`, commit `7cb7b77`. No branch was created/switched; no commit, push, merge or deployment was performed. Production was inspected read-only.

**Status: technically available local implementation and regression completed; production release and external acceptance remain gated by the explicit items below.** Passing tests do not establish actual dealership policy, inventory ownership or live provider delivery.

## What changed

The reusable Laravel/Inertia application, inventory models, Filament admin, storage/image behavior and existing validated lead pipeline were preserved.

- Retired GET/POST `/finance` with 410, removed its frontend form/page and every active offer/link/FAQ/sitemap entry. Known credit-application fields and the former finance topic are rejected on `/contact`. Historical backend types/services/data remain available to the reusable platform but disconnected from public routes.
- Added a shared high-contrast no-financing block before all active commercial form fields and the required footer notice.
- Added `/our-team`, header/mobile/footer/About/Home links, team overview/help/closing actions and configurable portraits/bios/order/visibility. At the user’s direct request, generated three realistic profiles and omitted temporary/sample labels from the UI. Files and prompts: [image-generation record](team-image-generation.md). The current CMS manages inventory/leads rather than public page content; config was reused instead of adding a new content subsystem or migration.
- Rebuilt Warranty/Return/Delivery presentation with hero, highlights, cards, form, FAQ and related actions. Written terms remain informational; unconfirmed guarantees were not published. Warranty forms now persist/send vehicle-of-interest and stock/VIN context and use exact `warranty_inquiry`.
- Enhanced the shared vehicle modal with vehicle identity/stock/photo, financing notice, focus handling, draft retention, safe backdrop behavior and single inline success feedback. Header/Home/mobile sticky entry points use correct vehicle context where relevant.
- Preserved vehicle gallery controls and dynamic specifications. Added sanitized Markdown/table support, corrected price-on-request tracking/schema behavior and same-page vehicle-change tracking. Included vehicle URL and model-derived details in the dedicated inquiry payload.
- Kept Meta’s accepted-only Lead flow and protected Laravel `/capi.php` receipt. Compared against the authorized client document and public references; recorded adaptations and external limits.
- Removed tracked `.env.deploy` from the index while keeping its local contents. Added ignore rule; retained `.env.deploy.example`. Corrected stale NY identity in `.env.example` and added preflight rejection of configured retired identity terms. No credential or production environment was changed.
- Improved small-text/button contrast with existing gold/dark palette tokens. Portrait WebP assets total about 140 KiB. No dependency or lockfile change.

New UI: `OurTeam.vue`, `NoFinancingNotice.vue`. Updated UI: SiteLayout, BuyerInformation, TeamSection, ContactModal/ContactForm, TradeInForm, retained legacy VehicleInquiryModal, VehicleCard, Home/About/TradeIn/Inventory Show/Terms/Privacy. Shared `SeoHead`, consent and gallery architecture retained.

**New migrations: none. Production records changed: none.** One isolated local preview vehicle plus gallery records was created in `/tmp/sw-acceptance-20261027/database.sqlite` by `inventory:seed-client-preview`. No fabricated sale VIN or price was published; production inventory remains unchanged. The command is idempotent, non-destructive, refuses production/working DBs and supports dry-run.

## Acceptance matrix

| ID | Requirement | Evidence / status |
|---|---|---|
| SW-001 | Remove financing offers | Implemented; source/bundle and 60 browser page/viewport checks find no finance links |
| SW-002 | Prominent warning | Shared form block and footer; desktop and 320 px modal visually inspected |
| SW-003 | Retire finance route | GET/POST 410; tests prove no new lead or outbound request |
| SW-004 | Our Team | Route/config/SEO/sitemap; 3 generated photos and bios; active/order tests |
| SW-005 | Warranty | Full informational structure implemented; actual commercial program approval still required |
| SW-006 | Return/Guarantee | Structured policy; guarantee URL 301; program promises still require approval |
| SW-007 | Navigation | Core links on desktop/drawer, grouped footer; keyboard/focus/scroll checked |
| SW-008 | One listing | One isolated database-backed presentation record; authorized production listing still needed |
| SW-009 | Vehicle detail | Gallery/specs/Markdown/price-on-request/availability checks pass |
| SW-010 | Inquiry popup | Opens/closes, Escape, focus cycle/return, empty backdrop close and draft backdrop protection verified |
| SW-011 | UseBasin vehicle form | Correct server-resolved context/type/UUID; local rejection→retry→accept with one lead; real inbox acceptance pending |
| SW-012 | Pixel audit | Document/public declarations reviewed; browser event unit checks pass; live Events Manager pending |
| SW-013 | CAPI/receipt audit | Payload/security/consent/retry/ownership/replay tests pass; legacy adapter differences documented |
| SW-014 | Deduplication | Shared browser/server ID and submission replay tested; actual Meta-side dedup pending |
| SW-015 | Responsiveness | 12 pages × 5 requested widths; no document overflow, finance link or broken loaded image |
| SW-016 | Regression | Final 49 PHPUnit tests / 510 assertions; JS, build and deployment suite pass |
| SW-017 | Deploy readiness | Read-only server checks pass; release still needs SITE correction, backups, reviewed main and explicit deployment permission |
| SW-018 | External blockers | Documented here and in deployment/policy/Meta reports |

## Verification actually run

```bash
vendor/bin/pint --dirty
php artisan test --compact
npm test
node tests/Frontend/metaTracking.test.js
npm run build
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Deployment -v
bash -n deploy deployment/remote.sh
git diff --check
php artisan route:list --except-vendor
php artisan about --only=environment
# Isolated environment only:
php artisan config:cache
php artisan app:integrations:check
php artisan config:clear
./deploy check
```

Local machine initially had neither PHP nor installed dependencies. Official Ubuntu PHP packages were extracted into `/tmp/sw-php`; Composer’s official checksum was verified and dependencies installed from unchanged locks. PHP command above used that isolated PHP **8.5.4** wrapper; Node **24.22.1**. No system runtime or production package was installed/upgraded.

Final results:

- **PHP: 49 passed, 510 assertions, no remaining warnings/failures.** The first isolated runtime needed standard `short_open_tag=Off` and inherited ini configuration for child processes. The CSRF test was split so middleware is installed before first route resolution. A temporary empty local `.env` removed absent-file test warnings and was deleted afterwards. These setup failures are resolved; they are not reported as passing runs.
- **JS: 2 scenarios passed** in the tracking test file (also run directly to show individual test names). `npm test` reports the file as one passing runner entry in this environment.
- **Vite build passed.** Two existing runtime-asset warnings refer to `msm-cta-road*.webp`; these existing files are present. Generated `public/build` is ignored and was not edited by hand or added to Git.
- **Deployment: 8 tests passed**, with failure subtests. All commands are mocked; production is not the test target. Shell syntax and diff whitespace pass.
- Routes/about and isolated config cache/check/clear passed. `/admin` guest redirect, sitemap, robots, policy redirects, unavailable vehicles, filters/pagination, lead validation/deduplication/CSRF/throttling/Basin/Meta/email mocks are covered by the feature suite.

Browser QA used an isolated SQLite/environment/storage directory and a localhost server with **HTTP mocks**, never actual external form delivery. The temporary QA server was stopped after verification; viewport overrides were reset. Verified Home, Inventory, vehicle, Team, Warranty, Return Policy, Delivery, Contact, About, Trade-In, Privacy and Terms at **320, 390, 768, 1024 and 1440 px**. Each had one H1, no finance links, no document overflow and no broken loaded images. This is browser QA, not a physical-device lab or exhaustive screen-reader audit.

Interactive checks: mobile drawer links and Tab/Shift+Tab/Escape/focus return/scroll; gallery thumbnails/ArrowRight/Tab/Escape/focus return; vehicle dialog info/warning/focus trap; invalid phone error; Escape and draft reopening; mocked provider rejection with preserved fields; successful retry yielding **one** accepted lead; safe backdrop behavior; warranty form acceptance with the new type and context. No warning/error console messages were recorded on the inspected local vehicle page. Optional tracking was rejected during local UI checks; enabled-event behavior is covered by isolated JS/PHP tests, not live Meta reception.

## External acceptance / release blockers

1. **Production identity drift:** live page shows Binghamton/645 Conklin while copy identifies Windber. An authorized operator must review/correct public SITE variables and rebuild config cache. New preflight refuses the retired identity. Production `.env` was not automatically changed.
2. **Commercial terms:** LEO must supply/approve actual warranty, return/refund and delivery terms. Current pages are usable informational pages and do not advertise another dealership’s guarantees. Legal templates require owner/legal review.
3. **Live inventory:** need one authorized Selective Wheels vehicle with current availability and image rights before inserting a real production sale listing. Repository source content from other sellers is not ownership proof. The local preview command cannot run on production.
4. **Generated staff:** three profiles were generated as explicitly requested and look finished in the UI. Their identities/photos/bios are presentation content; confirm or replace before a customer-facing launch. No real staff identity was inferred.
5. **Live integrations:** approved staging Basin inbox/domain/plan acceptance, email delivery and Meta test dataset/Events Manager access are required for end-to-end external acceptance. Source code and mocks do not prove provider delivery or Meta match quality/deduplication. Search and safe deviations from legacy capi.php require client sign-off.
6. **Backups and rollout:** no recoverable backup verified at the two site-specific checked paths. Confirm backup/restore, runtime/FPM/worker alignment and reviewed synchronized main. Deployment remains separately authorized work.

Production read-only findings: clean main `7cb7b77`, applied migrations, strict SSH and server→GitHub read access, storage symlink, active site queue worker, PHP **8.3.6**. Integration config passed on existing production code. No claim that new local features are already live.

Safe release path after blockers/review: `./deploy check`, then **only with explicit permission** `./deploy`. Never `./deploy initial` for this update. Full sequencing and manual recovery limits: [deployment readiness](deployment-readiness.md).

## Reuse in other AutoShop projects

Reuse config-backed team cards/order/visibility and page sections; shared financing prohibition block plus 410 endpoints; policy hero/highlight/card/FAQ/inquiry structure; shared draft-preserving vehicle dialog; database-derived vehicle context; CommonMark + sanitization; hidden-price event handling; accepted-only Basin lead service/UUID and protected CAPI receipt; existing deploy checks. Names, people, contact details, retired terms, policy promises, analytics IDs and inventory authorization remain company-specific. No other repository was touched.

Detailed reports: [reference](reference-comparison.md), [finance removal](financing-removal.md), [policies](warranty-guarantee.md), [vehicle](vehicle-detail.md), [Meta](meta-capi-verification.md), [deployment](deployment-readiness.md), [Basin](usebasin.md).
