# Meta / CAPI verification — 2026-10-28

## Contract and event matrix

The authorized [client specification](https://docs.google.com/document/d/1sWTvct6-DwGewp9Te25gz1JkHd8ICHXc/edit), v2.0 / 2026, was reviewed in the previous acceptance run. Its example is for another company; no identifiers or credentials were copied. The detailed [source mapping](meta-specification.md) records the architectural differences. Meta's [official Business SDK](https://github.com/facebook/facebook-php-business-sdk/blob/main/README.md) and [server event schema](https://github.com/facebookarchive/Facebook-Server-Side-API-Swagger/blob/main/server-side-api.yaml) corroborate the server event fields and shared event-name/event-ID deduplication contract. Source visibility cannot prove a reference site's server-side delivery.

All optional tracking requires valid Marketing consent. Browser Pixel and server CAPI may be enabled independently.

| Action | Event | Browser trigger / parameters | Server trigger | ID / duplicate behavior |
|---|---|---|---|---|
| Page opened / Inertia navigation | PageView | Pixel ready, once per URL transition | None required by client document | New UUID; duplicate ready/render suppressed |
| Vehicle opened | ViewContent | Current vehicle: stock fallback ID, title, product, USD, public price when available | None required by client document | UUID per visit; re-render suppressed |
| Applied inventory filters succeed | Search | Applied response, nonempty nonsort filter values; no keystroke event | None | Repeated identical search suppressed; minimum one-second interval |
| Contact accepted | Lead | Server accepted flash, contact form_type | Only after Basin positively acknowledges acceptance | Submission UUID is browser eventID and server event_id |
| Vehicle inquiry accepted | Lead | Accepted flash plus database-backed stock/product/value/USD | Same | Stable UUID across Graph retries, accepted submission replay and receipt replay |
| Warranty inquiry accepted | Lead | Accepted flash, warranty_inquiry | Same | Same accepted-only deduplication |
| Guarantee inquiry accepted | Lead | Accepted flash, return_inquiry (subject: Guarantee question) | Same | Same accepted-only deduplication |
| Delivery / trade inquiry accepted | Lead | Accepted flash, delivery / trade_in | Same | Same |
| Modal open / submit click / validation rejection / Basin rejection or uncertainty / phone click | None | No conversion | None | No premature Lead |
| Financing | None | Public flow retired | Finance public endpoint is 410 | No active finance conversion |

Search remains an existing local extension: it is explicitly requested as an acceptance scenario by the current addendum, but is absent from the Google document. Its business-contract approval remains distinct from technical verification. No custom events, Schedule, completed-call Contact or financing events were added. The canonical Guarantee question and legacy Return policy question both use the existing return_inquiry form type, preserving the reusable lead contract.

## Configuration and failure behavior

The existing environment contract remains META_PIXEL_ENABLED, META_PIXEL_ID, META_CAPI_ENABLED, META_CAPI_ACCESS_TOKEN, META_CAPI_API_VERSION and META_CAPI_TEST_EVENT_CODE. Nonproduction requires the existing META_ALLOW_NON_PRODUCTION allowance (or a CAPI test code). Secrets are server-side only.

Pixel initialization is now a testable shared service. Missing/invalid IDs or a disabled flag prevent initialization and **all** browser tracking even if some other script defines fbq. A valid numeric ID initializes once per document. Consent revocation immediately stops browser events.

MetaCapiService validates numeric Pixel ID, nonblank token and API version before constructing a Graph request. Its internal MetaDeliveryStatus distinguishes disabled, consent_required, invalid_configuration, accepted, rejected and unavailable; this outcome is not exposed as a public provider-delivery claim. Only HTTP success with events_received=1 is Accepted. Missing credentials and Meta failures do not turn an accepted Basin lead into a failed lead.

Graph retry policy is bounded to three attempts for 429, 5xx and connection failures. Permanent 400/401 errors are not retried. The complete payload and event ID remain identical through retries. Errors log status/type/ID or exception class without token, raw contact data, provider body or exception message. Production rejects a test event code. app:integrations:check fails explicitly when enabled credentials are incomplete; it makes no external requests.

## Payload evidence

[Four synthetic outgoing payloads](meta-synthetic-payloads.json) were captured by calling the real MetaCapiService against Laravel Http::fake: contact, vehicle, warranty and guarantee. Warranty and Guarantee form types were obtained through ContactLeadFormTypeResolver; Guarantee question resolves to return_inquiry. All inputs are synthetic, the IP is reserved TEST-NET, the email is example.test, and the numeric Pixel ID is a placeholder. The Authorization header is deliberately excluded. These are mock payload examples, not evidence of delivery to Meta.

Payload assertions cover event_name/time/ID, website action_source, source URL without query/fragment, SHA-256 normalized email/US phone/first and last name, un-hashed IP/UA/fbp/fbc, invalid-cookie omission, fbclid fallback and minimal custom data. Price on request omits a stored price in public props and events; missing prices cannot become zero-value events. Raw message, VIN and financing data are excluded from Meta custom data.

## `/capi.php` trust boundary

The Laravel POST route is a compatibility **receipt** for an already accepted submission owned by the current session. It is not a browser-supplied conversion proxy. It accepts only event_name=Lead and a UUID event_id, enforces CSRF/session, limits requests to 30/minute and 4 KiB, and rejects client credentials, PII, custom data and unknown keys. The exact Nginx location forwards to Laravel rather than a public PHP script and has a matching 4 KiB bound.

Pending/nonexistent/foreign-session submissions return 404. An accepted owned receipt returns only accepted=true and event_id. Replays never send another Graph/Basin/email request. A receipt can acknowledge a business submission without marketing consent because it performs no marketing processing; the actual originating CAPI service always enforces consent. Missing CSRF returns 419, invalid event data 422, excess size 413, and throttling 429.

The client document's raw-PII browser-to-capi.php protocol is deliberately adapted: conversion originates in the trusted server acceptance flow, inline confirmation replaces thank-you.php, and PII is not stored in public cookies or passed to Pixel advanced-matching reinitialization. Production test codes cannot be supplied by visitor URL/cookie. These differences require client architectural acceptance; byte-for-byte legacy compatibility is not claimed.

## Verification status

| Layer | Status / evidence |
|---|---|
| Automated server tests | **PASS**: 41 tests / 247 assertions across MetaCapiServiceTest, ContactLeadTrackingTest, PrivacyConsentTest and MetaReceiptContractTest (PHP 8.5.4, isolated test database); final focused Guarantee resolver/payload regression: 1 test / 5 assertions passed |
| Graph mock matrix | **PASS**: 200, malformed success acknowledgement, 400, 401, 429 recovery/exhaustion, 500 recovery/exhaustion, timeout, network failure/recovery, missing/blank token, invalid/missing Pixel ID, invalid API version, disabled, consent and production test-code guard |
| Browser service stub tests | **PASS**: four Node test scenarios; init once, ready/rerender deduplication, PageView/ViewContent/Search/Lead, shared ID, rejected consent, revocation, disabled/missing/invalid config, missing prices, loader queue |
| Receipt contract | **PASS**: POST-only, CSRF, validation/unknown fields, size, throttle, pending/ownership, idempotent receipt; accepted Basin survives missing CAPI token |
| Local browser acceptance | **PASS** against the localhost browser with fbq and Graph/Basin stubs: [captured browser/server pairs](browser-meta-acceptance.json) match for vehicle, contact, warranty and Guarantee (return_inquiry); search occurs after Apply, denied/disabled/missing-ID cases record zero calls. This is local browser evidence, not live Meta delivery |
| Live Meta Events Manager / Pixel Helper / actual matching and deduplication | **BLOCKED**: approved staging credentials/dataset and Events Manager access are required; no real Meta delivery claimed |

Commands run: `php artisan test --compact tests/Unit/MetaCapiServiceTest.php tests/Feature/ContactLeadTrackingTest.php tests/Feature/PrivacyConsentTest.php tests/Feature/MetaReceiptContractTest.php`; `node --test --test-reporter=spec --test-isolation=none tests/Frontend/metaTracking.test.js`; Pint on changed PHP files; `git diff --check`.

## Future activation (configuration only)

With approved staging credentials, fill the existing server environment keys, set a staging test event code, explicitly allow nonproduction, clear/configure the cache and run app:integrations:check. Restart queue workers after configuration changes. Then complete real browser Pixel Helper and Events Manager acceptance: one PageView, correct ViewContent, and one accepted lead whose browser/server IDs match and deduplicate. Test failure/revocation too. Production requires an empty test event code and another configuration check. No source-code rewrite or copying another dealership's identifiers is needed. No credentials were activated and production was not changed during this audit.
