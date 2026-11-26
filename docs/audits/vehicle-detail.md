# Vehicle detail and inquiry — 2026-10-27

Existing model, make/model relationships, public inventory query, image ordering/fallback and lead pipeline are reused. Sold/inactive records still return 404 and cannot receive purchase inquiries.

Changes:

- Removed finance link and affirmative FAQ. Added condition/model to specifications and the explicit Ask About This Vehicle action.
- Preserved gallery, thumbnail selection, arrows, lightbox, Escape, focus cycle and return to trigger. Thumbnails lazy-load; image aspect ratios remain stable.
- Added safe Markdown conversion using existing CommonMark/Laravel dependency followed by HTML sanitization. Headings, bold, paragraphs, lists, tables and links render; scripts and unsafe link schemes are removed. Tables scroll inside their container.
- Price on request hides the stored price from public `raw_price`, schema offers, ViewContent and lead tracking. Missing prices are not converted to zero.
- Shared modal shows title/year/make/model, stock and thumbnail when available. Main vehicle and homepage entry points supply context. Backend ignores forged title/stock/URL fields and resolves active available vehicle data itself.
- Drafts survive validation/provider errors and closing/reopening the same context. Backdrop closes only an empty form; Escape/explicit close retain the draft. Closing is disabled during the in-flight request. Focus skips the hidden honeypot.
- Normalized valid phone formatting without guessing country codes. The server keeps message limits, CSRF, honeypot, throttling and submission UUID locking.
- Dedicated legacy vehicle endpoint now also enriches Basin/email payload with the vehicle URL/year/make/model from the model.

## Presentation listing

`inventory:seed-client-preview` creates one Ford F-250 presentation record using existing repository dataset/images. VIN is omitted; price is on request. It is explicitly identified as a preview and is **not production inventory**. No new third-party imagery was downloaded or committed.

The command requires local/testing, SQLite and an existing isolated `/tmp/sw-acceptance-*` database (or in-memory PHPUnit DB). It refuses production and normal working databases. Dry-run validates assets without mutations. A stable stock number makes repeated runs a no-op; it never deletes, overwrites or reseeds inventory, leads or image files. This is a separate command, not DatabaseSeeder or `inventory:rebuild`.

A live sale listing remains blocked on LEO’s authorized vehicle data, ownership/availability and image rights. Existing repository import content includes other sellers and locations; its presence does not establish dealership ownership. Never run the broad destructive import/rebuild commands for this acceptance record.

New migration: **none**. No production data was inserted or altered. Private browser QA database and mock requests are outside the repository under `/tmp`.


## 2026-10-28 acceptance update

Separate Guarantee link is now present beside Warranty and Delivery. Actual five-width DB-backed detail/gallery/modal/image acceptance, synthetic accepted/rejected lead behavior and screenshots are recorded in [full browser acceptance](full-browser-acceptance-2026-10-28.md). No approved live inventory import was performed.
