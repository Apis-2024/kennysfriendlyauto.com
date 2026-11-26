# Selective Wheels — Meta customer matching verification

Audit date: 2026-11-06. Production was not deployed or reconfigured. No production forms, Basin test submissions or Graph events were sent.

## Scope and repository

Audited the supplied workspace `/home/zaur/Documents/Projects/agrotech/selectivewheelspa.com`; the alternate `Project/AutoProjects` path in the request is not the active workspace. Read repository AGENTS.md and previous Meta/deployment audits. Branch `main`, local starting HEAD `ce7b122f51b92b9e45aa0f886da60b10f03a7430`. No branch switch, commit or push.

Pre-existing Vehicle/VehicleImage modifications and untracked inventory importer, seeder, import documentation and import tests belong to the user's separate work. They were preserved and are not part of this hotfix. The full PHP suite includes that work.

## Findings and root cause

The suspected missing email/phone/name pipeline is **not reproduced**: validated form fields already reached MetaCapiService through LeadSubmissionService → LeadTrackingService. A minimal browser receipt is intentional. However, the requested complete matching contract had genuine gaps:

1. `MetaCapiService::sendLead` never constructed `user_data.external_id`; no existing external-ID mechanism was found. Added SHA-256 of the persisted `lead:<primary-key>`, stable for this business submission, including retries. This is a per-lead identifier, not a claim of cross-session customer identity. It contains no application key/session secret. The internal value is never exposed in browser props or logs.
2. `PrivacyConsent::allowsMarketing` formerly checked only the encrypted consent cookie. GPC did not override a previous grant. Added server `Sec-GPC: 1` and browser `navigator.globalPrivacyControl` enforcement, refusal of marketing consent under GPC and removal of attribution cookies on GPC responses.
3. Phone normalization previously retained international `00` prefixes and prepended US country code to every ten-digit number, including explicitly international numbers. Explicit `+`/`00` country codes are now preserved and `00` removed. Unprefixed ten-digit US numbers receive `1`.
4. Name normalization removed whitespace only. Added punctuation/symbol/digit removal with Unicode-aware matching before lowercase/SHA-256.
5. Matching fields now explicitly come from the persisted Lead, overriding request/tracking copies before CAPI construction.

The separate production configuration blocker prevents any current Pixel/CAPI delivery. Fixing local code does not activate production tracking.

## Current architecture and trace

| Stage | Data and behavior |
|---|---|
| Form | Shared Vue useLeadForm supplies one submission UUID; processing guard prevents simultaneous submit. Contact and inquiry collect first/optional last name, required phone, optional email. No Lead on modal open or submit click. |
| Validation/controller | Form Request validates UUID, contact fields and honeypot; CSRF and route throttles apply. Vehicle context is loaded from an active/available database vehicle. |
| LeadSubmissionService | Session ownership HMAC, payload fingerprint, cache lock and unique submission ID protect replay. Persists Lead and submission before external submission. |
| Basin | Server-side configured Selective Wheels endpoint; positive JSON `success=true` required. Rejection/uncertainty preserves local record and shows a validation error. Timeout is not blindly retried. No Meta conversion on rejection or uncertainty. |
| Matching | After Basin acceptance, persisted Lead contact fields plus permitted request attribution/IP/UA reach the existing tracking service. No second CAPI mechanism added. |
| Graph | Existing MetaCapiService checks consent/config and builds one Lead payload; SHA-256 occurs here exactly once. Sends synchronously using Laravel HTTP client. |
| Browser | Successful server flash contains event_name, event_id and non-PII custom data/consent snapshot. Pixel Lead requires current marketing permission and accepted-event consent. Same submission UUID used as eventID. Memory/sessionStorage suppress repeats. |
| Receipt | Optional POST `/capi.php` acknowledges an already accepted, session-owned submission; does not originate or resend a conversion. Current frontend has no dependency on calling it to deliver CAPI. |

## Browser receipt and security

Permitted body (UUID placeholder):

```json
{"event_name":"Lead","event_id":"<submission UUID>"}
```

No raw email/phone was added. Receipt validation prohibits credentials, user_data, custom_data and unknown keys. POST only, session ownership, CSRF, 4 KiB limit and 30/minute throttle remain. Unknown/pending/foreign submissions return 404, malformed/extra data 422, CSRF failure 419, oversized 413, throttle 429. Repeated owned receipts acknowledge without Graph/Basin/email calls. It may acknowledge without consent because it does no marketing processing.

No new Origin-header allowlist was introduced: the existing boundary is same-origin browser access plus CSRF/session and SameSite cookies; CORS was not opened. CSRF is not replaced by trusting Origin. Logs contain status, exception class, form type and event UUID, never contact values, token, provider body or exception message.

## Actual outgoing HTTP proof

`tests/Feature/MetaCustomerMatchingTest.php` drives real Laravel routes/middleware, disposable SQLite, persisted Lead, actual Basin/tracking/CAPI services and `Http::fake` with stray requests prohibited. It decodes the **serialized HTTP body**, asserts the Graph URL and Bearer header using synthetic credentials, and compares the entire user_data object. This extends the previous service-only tests to the full accepted form lifecycle.

Safe field-presence representation of the intercepted all-fields request (values intentionally replaced; not a real Meta receipt):

```json
{
  "data": [{
    "event_name": "Lead",
    "event_id": "<same submission UUID as browser flash>",
    "event_time": "<integer Unix seconds>",
    "action_source": "website",
    "event_source_url": "<page URL without query or fragment>",
    "user_data": {
      "em": ["<single SHA-256>"],
      "ph": ["<single SHA-256>"],
      "fn": "<single SHA-256>",
      "ln": "<single SHA-256>",
      "external_id": ["<single SHA-256>"],
      "fbp": "<original permitted cookie>",
      "fbc": "<original permitted click cookie>",
      "client_ip_address": "<request IP>",
      "client_user_agent": "<request user agent>"
    },
    "custom_data": "<allowlisted business context>"
  }]
}
```

No invented optional values: organic/missing-email/missing-last-name tests assert exact omission. Names retain the existing scalar representation; email, phone and external_id are arrays. Token only in Authorization, not URL or JSON. Source URLs strip query/fragment. Custom data does not include raw contact fields, free text, VIN or finance data.

Email: trim + lowercase + SHA-256. Phone: digits with supplied international country code, or `1` for local US ten-digit input, then SHA-256. Names: trim/remove whitespace, punctuation, symbols and digits, Unicode lowercase, SHA-256. External ID: hash the internal per-lead identifier once. Exact digest equality tests prevent accidental double hashing. The boundary accepts validated raw fields from the persisted Lead; arbitrary prehashed browser values are not a supported input contract.

Contract sources consulted: [Meta official parameter builder](https://github.com/facebook/capi-param-builder/blob/main/nodejs/README.md), [official PHP SDK normalizer](https://github.com/meta/facebook-php-business-sdk/blob/main/src/FacebookAds/Object/ServerSide/Normalizer.php), [official SDK](https://github.com/meta/facebook-php-business-sdk/blob/main/README.md). Direct Meta customer-information and fbp/fbc documentation returned HTTP 429 to the research tool; API-version-specific live acceptance is not inferred from SDK source.

## FBP and FBC

FBP is read from `_fbp` on the accepted form request, validated and passed unchanged, never hashed or fabricated. Creation remains the official browser Pixel's responsibility after consent and valid configuration. Cookies are excluded from Laravel encryption so official Pixel values survive. Absent or malformed values are omitted. Actual third-party Pixel cookie creation cannot be established while production Pixel is disabled.

FBC: CaptureMetaAttribution/consent endpoint accepts a bounded URL-safe fbclid after marketing permission, creates `fb.1.<milliseconds>.<fbclid>` with 90-day lifetime, path `/`, HTTPS Secure, SameSite=Lax, browser-readable. Existing cookie persists during navigation. CAPI reads it unchanged; query fallback requires a valid fbclid. No fbc on organic traffic. Synthetic click tests run only against local fakes.

Consent is authoritative in the encrypted HTTP-only server cookie. Rejection/revocation prevents CAPI and attribution forwarding; browser events require current permission too. GPC overrides prior consent without requiring the visitor to resave choices. Legacy internal consent storage/cookie names already present in this repository were retained; no other company's cookie configuration or identifiers were imported.

## Deduplication, retry and queue

Browser event_name and server event_name are `Lead`; eventID/event_id match the submission UUID. Accepted duplicate POST and receipt replay do not resend. Graph 429/5xx/connection retries reuse the identical payload, timestamp and UUID, up to three attempts. Permanent 400/401 are not retried. Only successful HTTP plus integer `events_received=1` means Accepted; malformed acknowledgements are rejected. Connection exceptions return Unavailable and log only exception class.

CAPI is synchronous, **not a queued job**. There is no CAPI queue serialization or queue-job retry path to lose matching fields; that checklist item is not applicable. Lead notification email uses the existing queue. Database queue worker is active in production; pending/failed counts were both zero during audit. No job payload/customer records were inspected.

Existing reliability limit: once Basin has accepted, a Graph failure does not fail the business lead or automatically schedule later CAPI delivery. A process crash between external acceptance and recording accepted status can leave `sending` and require operator reconciliation. Duplicate suppression prioritizes avoiding duplicate business submission; this patch does not add an outbox or claim exactly-once third-party delivery.

## Read-only production observations

SSH target/identity/account were derived from this project's deployment configuration, with strict host checking and no agent forwarding. Production path `/var/www/selectivewheelspa.com`. Current SHA `2b11dbc182aa07a543bd56e47a592fa91d145fd0`; clean before and after checks. PHP CLI/FPM is 8.3.6/8.3, not the 8.5 described in the task; dependencies and local tests currently run on PHP 8.3.6.

Active cached configuration: APP_ENV production; Pixel disabled and ID absent; CAPI disabled and access token absent; Graph v25.0; no test event code. This architecture uses the configured pixel_id as the Graph events destination, with no independent dataset_id key. No valid destination can currently be verified. Raw production .env and secret values were not printed or copied; effective config cache was checked without dumping it.

Basin endpoint matches the required provider URL pattern. Its actual delivery was not probed. Queue driver database; `selectivewheelspa_com-queue.service`, nginx and php8.3-fpm services active. Initial guessed queue unit name was absent; actual unit identified from service inventory.

HTTPS GET `/`, `/inventory`, `/contact`, `/up` returned 200. `/admin` redirected to login, final 200. Actual session cookie is Secure, HttpOnly, SameSite=Lax; XSRF cookie Secure/SameSite=Lax, intentionally readable. Cached session_secure=null relies on HTTPS request detection; observed HTTPS response is secure. No production configuration changes or cache rebuilds occurred.

Graph authentication and real Lead delivery **NOT VERIFIED**: missing credentials/disabled integration; no fake production conversion sent. Meta-side deduplication **NOT VERIFIED**. Authentication success would not prove event acceptance.

## Browser acceptance limits

Computer-use inventory was available, but both creating a dedicated Chrome tab and binding the existing Selective Wheels tab failed with the tool's internal `Cannot read properties of undefined (reading 'timeoutMs')`. No browser-side submission occurred. Consequently homepage/inventory/vehicle detail/inquiry modal/contact acceptance at **390 / 768 / 1024 / 1440**, browser Network/console, real Pixel cookies and GPC browser-header behavior are **BLOCKED**, not passed based on old audit artifacts or HTTP smoke tests. Existing earlier browser evidence is historical only.

Node regressions exercise Pixel initialization, denied/revoked permission, GPC, matching event IDs, re-renders/navigation and Lead duplicate suppression with a stubbed fbq. They are not a substitute for live browser or Events Manager acceptance.

## Changed files

- app/Services/Lead/LeadSubmissionService.php — persisted matching data and stable per-lead external ID.
- app/Services/Meta/MetaCapiService.php — external ID hashing, international phone/name normalization.
- app/Support/PrivacyConsent.php — GPC override of existing permission.
- app/Http/Controllers/PrivacyConsentController.php — GPC prevents marketing grant.
- app/Http/Middleware/CaptureMetaAttribution.php — expire attribution cookies under GPC.
- resources/js/Services/privacyConsent.js — browser GPC guard.
- resources/js/Components/CookieConsentBanner.vue — browser GPC clamps consent save.
- tests/Feature/MetaCustomerMatchingTest.php — complete outgoing payload, optional values, international phones, replay, navigation, generated fbc, consent/GPC, real isolated config cache.
- tests/Frontend/metaTracking.test.js — browser GPC regression.
- This audit report.

No migrations, dependency changes, design changes or generated build files added to Git.

## Verification results and checklist mapping

- Full `php artisan test --compact`: **137 passed / 1777 assertions**; isolated SQLite, HTTP fakes for integrations.
- New matching suite: **10 passed / 143 assertions**.
- `node --test --test-reporter=spec --test-isolation=none tests/Frontend/*.test.js`: **6 passed**, zero failures. `npm test` also passed (default reporter counts two test files).
- `python3 -m unittest discover -s tests/Deployment`: **20 passed**.
- Pint on only hotfix PHP files: **PASS**. `git diff --check`: **PASS**. Receipt route confirmed POST only.
- `npm run build`: **PASS**. Two pre-existing unresolved CSS image references (`msm-cta-road[-800].webp`) remain build warnings, outside this tracking patch.
- No separate PHP static-analysis tool is configured; no new dependency added for it.

Requested cases 1–20 and 22–30 are covered collectively by MetaCustomerMatchingTest, MetaCapiServiceTest, MetaReceiptContractTest, LeadSubmissionTest, PrivacyConsentTest and frontend tests: receipt allowlist/ownership/CSRF/limits, outgoing normalization/optional cookies, consent/GPC, ID stability/replay, retry outcomes, Basin rejection/timeout, sanitized logs/token placement and an actual config:cache subprocess at a disposable path. Case 21 (CAPI queue serialization) is N/A because the integration sends synchronously. No claim of queue-driven CAPI verification is made.

## Final status

PASS below refers to isolated implementation checks unless explicitly identified as production.

| Item | Status |
|---|---|
| Pixel configuration | **BLOCKED** — production disabled, ID absent |
| CAPI configuration | **BLOCKED** — production disabled, destination/token absent |
| Customer matching | **PASS** — entire outgoing JSON asserted through accepted form flow |
| FBP | **PASS** — present/absent forwarding; real browser creation BLOCKED |
| FBC | **PASS** — generated only from valid synthetic click after consent, forwarding/absence tested |
| Email/phone hashing | **PASS** |
| Browser/server event_id | **MATCH** — automated flash/Pixel contract; live Meta not verified |
| Consent/GPC | **PASS** — automated server/browser-service checks; new code not deployed |
| UseBasin integration | **PASS** — fake lifecycle and production endpoint configuration; live delivery not verified |
| CAPI security | **PASS** — regression contract |
| Graph event acceptance | **NOT VERIFIED** |
| Meta-side deduplication | **NOT VERIFIED** |
| PHP tests | **137 passed / 1777 assertions** |
| JS tests | **6 passed** |
| Build | **PASS**, existing image warnings |
| Production | **UNCHANGED** |
| Ready for release | **NO** — browser acceptance outstanding; activation requires explicit permission and Selective Wheels credentials |

## Safe deployment instructions (not executed)

1. Review this focused diff separately from the unrelated importer work. Complete the missing browser viewport/network/console acceptance in an isolated local/staging environment with Basin/Graph intercepted. Do not submit synthetic production leads.
2. After explicit release approval, publish a reviewed commit through the normal workflow. Existing deploy wrapper requires clean main synchronized with origin. Verify production backups and migration compatibility with the complete chosen release; the local HEAD and production SHA differ.
3. Deploy via the established wrapper only after approval. Preserve production .env, storage, consent configuration and credentials. This hotfix requires no migration of its own. Rebuild Vite assets, regenerate Laravel caches with the established deployment process, run app:integrations:check and restart the actual queue service through that process.
4. Tracking activation is a separate authorized action. Obtain only Selective Wheels' confirmed destination and token through the secure operator workflow; never use another dealership's values. Keep the production test event code empty. Do not infer dataset ownership from a numeric ID alone. Rebuild config cache/restart workers after any approved environment change.
5. Read-only smoke-check HTTPS, session cookie attributes, catalogue/detail/gallery/modal/contact/admin, consent/GPC, deployed SHA and queue health. With approved isolated credentials, verify matching delivery and Events Manager deduplication. For production, observe a permitted genuine business lead rather than manufacturing a conversion. Keep Graph acceptance NOT VERIFIED until evidence exists.
6. If release health fails, follow existing deployment recovery procedures, check schema compatibility and the saved previous SHA. No destructive Git reset or automatic database rollback. Never overwrite production .env as rollback.
