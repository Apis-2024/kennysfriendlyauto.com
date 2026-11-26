# Full browser and production-readiness acceptance — 2026-10-28

## Scope and result

Implementation and local acceptance completed on the existing `main` checkout, starting from clean `4279dcc`. No commit, push, merge, branch switch, production deployment, production seed, real administrator creation, production `.env` edit, or external conversion submission occurred. Changes remain available for review in the working tree.

The new `/guarantee` separates purchase/return terms from mechanical `/warranty`. Legacy policy URLs redirect to the relevant canonical page. Both pages have independent content, steps, FAQ and inquiry subjects. No unapproved commercial duration, mileage allowance, repair entitlement or refund program is advertised. Navigation is updated across desktop/mobile, footer, home and dynamic vehicle detail.

Safe deploy flags, allowlisted additive seeding, non-destructive storage checks, interactive admin creation and runtime Meta guards are implemented. Real-world provider delivery, approved live inventory and production verification remain external release prerequisites; they are not represented as passed local tests.

## Automated results

| Check actually executed | Result |
| --- | --- |
| PHP 8.5.4 `php artisan test --compact` | **PASS: 89 tests, 762 assertions** |
| `python3 -m unittest discover -s tests/Deployment` with local PHP on PATH | **PASS: 15 tests**, including actual isolated Artisan PTY echo/cancellation checks; SSH and remote system commands mocked |
| `node --test --test-isolation=none tests/Frontend/metaTracking.test.js` | **PASS: 4 scenarios** |
| `npm run build` | **PASS**; existing two runtime-resolved CTA image URL warnings, referenced files exist |
| `vendor/bin/pint --dirty` | **PASS** |
| `bash -n deploy deployment/remote.sh`, `git diff --check` | **PASS** |
| Two successive `inventory:seed-production --force` against isolated local SQLite | **PASS**, additive taxonomy, existing vehicle/gallery/leads preserved |

The test PHP runtime was extracted from official Ubuntu packages into `/tmp/sw-php`; no system PHP installation or dependency-lock change was needed. Unit/feature tests use SQLite, not a production PostgreSQL database.

## Actual browser environment

Chrome was used to inspect both public references on desktop. The in-app Chromium browser supplied real viewport overrides at **320, 390, 768, 1024 and 1440px**. Both references were also inspected at 390px. Local app acceptance used `http://127.0.0.1:8101`, `/tmp/sw-acceptance-20261028/database.sqlite` and an isolated runtime/storage directory. Requests to Basin and Graph were intercepted with Laravel `Http::fake`; a pre-existing `fbq` stub captured browser events without loading the external SDK. No test form reached a real dealership/provider inbox.

One private DB-backed vehicle from the existing repository photo dataset drove the real controller, catalog and detail page. Its stock is `PREVIEW-001`, VIN unset, price on request; it is not claimed as verified sale inventory. No static Vue listing was added. The restricted preview command cannot target production or an ordinary working database.

## Browser checklist

| Area | Observed result |
| --- | --- |
| Warranty / Guarantee | Independent H1, title, copy, form subject and canonical; all five widths without document overflow; mobile/desktop screenshots saved |
| SEO | Canonical URLs use configured `https://selectivewheelspa.com/warranty` and `/guarantee`; aliases excluded from sitemap by feature test |
| Navigation | Both policies present in header/mobile/footer/home/vehicle/buyer links; mobile route navigation and Escape trigger-focus restoration exercised |
| Home | Correct Selective Wheels H1 and buyer-resource URLs; no desktop horizontal overflow |
| Dynamic inventory | Filter panel opens on mobile; applying mileage filter keeps the database listing; server tests cover 13 visible records, pagination, sorting and unpublished/sold exclusion |
| Vehicle detail | Main image, three thumbnails, stock, mileage, condition, price-on-request, specs, Markdown description/table, features, inquiry and separate policy/delivery links render from DB |
| Vehicle responsiveness | All five widths without document overflow; summary static on mobile and sticky at 1024/1440; image frame computes to 16/10 (1.6) |
| Gallery | Thumbnail changes, previous/next buttons, ArrowRight/ArrowLeft, Escape, Tab wrap and trigger-focus restoration exercised; desktop/mobile lightbox screenshots saved |
| Vehicle images | All three unique public WebP images complete with positive natural width at every viewport; thumbnail lazy-loading and stable dimensions remain in markup; no image 404 observed |
| Vehicle inquiry | Correct vehicle/stock context; native required fields and server phone validation; loading disables submit/close; rejected provider preserves draft and emits no Lead; accepted retry shows one confirmation |
| Contact dialog | Desktop/mobile notice screenshots; Tab and Shift+Tab wrap; Escape restores Contact Us trigger; reopening preserves draft; accepted result focuses confirmation heading |
| Policy forms | Warranty and Guarantee submit correct subjects and retain vehicle-reference fields; accepted result shown; separate synthetic browser/server Lead pairs verified |
| Admin protection | `/admin` redirects to `/admin/login`, showing Sign in; actual authentication/access contract covered by isolated PHP/PTY tests |
| Browser console | No error/warning entries on the recorded local acceptance session |

Mobile swipe gestures are not implemented; accessible previous/next controls are available. The single-listing browser database has no related vehicle; the existing dynamic related query is preserved rather than fabricating public stock. This run does not claim a measured Web Vitals/CLS score or physical-device touch test.

## Meta acceptance

The client document mapping remains in [Meta specification](meta-specification.md); the current matrix, guards, failure cases and activation steps are in [Meta/CAPI verification](meta-capi-verification.md). Reference-site tracking is not used as authority to add events to this dealership.

Observed browser calls: one init, one PageView per navigation, one ViewContent for the vehicle, zero Search while editing a filter and one after apply, and one Lead after each accepted vehicle/contact/warranty/guarantee request. Opening/rerendering forms did not create another PageView/ViewContent conversion. Rejected Basin response emitted no Lead. Marketing consent denied, Pixel disabled and enabled-with-missing-ID each produced zero Pixel calls and no SDK script insertion. Automated cases cover retry, revocation, deduplication, missing/invalid configuration, Graph failures, receipt validation and independent server delivery.

Four accepted form IDs matched the server’s captured outgoing Graph payload exactly. [Browser/server comparison](browser-meta-acceptance.json) records those synthetic IDs and existing form types. [Raw synthetic browser event log](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/browser-meta-events.json) preserves the browser calls. [Synthetic CAPI examples](meta-synthetic-payloads.json) contain normalized/hashed test data, not credentials or real customer records.

**Automated technical status: PASS. Local browser stub status: PASS. Live Meta Events Manager/delivery status: BLOCKED — real Pixel/token/access were not supplied or exercised.** Real Basin inbox delivery and email queue/provider delivery also require external acceptance; local results use mocks. Do not equate an HTTP fake’s `events_received` with actual Meta receipt.

## Screenshots and observations

| Evidence | Desktop | Mobile |
| --- | --- | --- |
| Warranty full page | [1440px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/warranty-desktop.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/warranty-mobile.png) |
| Guarantee full page | [1440px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/guarantee-desktop.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/guarantee-mobile.png) |
| Vehicle full page | [1440px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-desktop.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-mobile.png) |
| Gallery | [Desktop](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/gallery-desktop.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/gallery-mobile.png) |
| Vehicle inquiry notice | [1440px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-1440.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-390.png), [320px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-320.png) |
| Contact form notice | [1440px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-form-1440.png) | [390px](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-form-390.png) |

Additional evidence: [separate warranty exclusions](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/warranty-exclusions.png), [provider rejection](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-provider-error.png), [accepted retry](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-success.png), [focused confirmation](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-success-focus.png), [guarantee success](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/guarantee-form-success.png), [mobile navigation](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/mobile-navigation.png), [five-width measurements](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/responsive-observations.json).

## Storage, deployment and independent review

[Storage audit](storage-images.md) records actual source directories, public-versus-storage path strategy, missing-image diagnostics, conflicts, atomic copy and seed restrictions. The previously missing local `public/storage` link was safely created to the normal repository `storage/app/public`; the QA vehicle’s four recorded references resolve to prepared public files. Actual uploaded `/storage/vehicles/...` recovery and URL mapping are covered by isolated filesystem/DB tests, not misrepresented as this public-image browser dataset.

[Deployment flags](deployment-flags.md) documents exact order and failure behavior. Default deploy seeds no data and creates no users. `--seed` is an explicit transactionally applied taxonomy allowlist; absent approved stock/photo rights, it creates **zero vehicle listings**. `--admin` requires local TTY and a separate verified `ssh -tt` session after successful health checks. Existing emails are refused; password entry is hidden and never an argument/environment value. `initial --seed --admin` is supported, subject to real integration configuration; a fresh placeholder `.env` deliberately stops at integration validation until securely configured.

Three independent reviews covered deployment/admin, storage/seeds, and tracking/frontend. They found and resolved a concurrent-upload copy race (now stage-and-atomic-link without overwrite), missing production Filament authentication contract, runtime Meta configuration/event gates, and a report-only Guarantee form-type mismatch. The parent also fixed success-focus timing and verified it in the browser. No remaining runtime blocker was reported in these scoped reviews.

## Release handoff

Before a separately approved release: establish restorable DB/storage/config backups; review this diff and migrations; synchronize a reviewed clean `main` with `origin/main`; configure the actual Basin endpoint and intended Meta settings on the server; approve vehicle ownership/image rights and commercial terms; verify production runtime/Nginx/HTTPS/queue and then perform live external acceptance. None of these production state checks was silently inferred from local tests.

Operator commands after that review/authorization:

```bash
./deploy --help
./deploy check
./deploy --seed --admin
```

Use ordinary `./deploy` for routine updates without seed/admin. Use `initial --seed --admin` only for a new server; see its configuration-resume instructions. Credentials activate Meta through existing environment variables, cache clear/integration validation and worker restart; no code change is required. A real Events Manager test must still confirm delivery/deduplication after activation.
