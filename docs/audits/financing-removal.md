# Financing removal — 2026-10-27

Client decision: Selective Wheels does not offer financing.

- GET and POST `/finance` return **410 Gone**. Permanent retirement accurately describes the removed service; a redirect could obscure the removal. Laravel CSRF remains active, so invalid browser POST requests can fail with 419 before route handling.
- Removed Finance Vue page and FinanceForm from the production bundle. Existing backend finance service/request/type remain disconnected, preserving the reusable platform and historical records.
- Removed finance navigation, sitemap entry, About/Trade/Vehicle offers, FAQ answers and legal-template statements about collecting credit applications.
- The contact endpoint rejects known financial application fields and the former Finance question topic. Client `form_type` is prohibited; type is resolved on the server.
- Shared `NoFinancingNotice` appears before fields in ContactModal, ContactForm, TradeInForm and the retained legacy VehicleInquiryModal. It uses brand border and dark text on a light background. No agreement checkbox was added.
- Footer: **NO FINANCING AVAILABLE — We do not offer financing.**
- New homepage modal source values `home_vehicle` and `inventory_empty` are accepted by server validation; previously those existing UI actions could fail validation.

GET `/our-team` replaces finance in the sitemap; no retired finance endpoint can save a lead or call Basin/Meta.

Verification: ClientRequirementsTest checks retirement, forbidden submission, absence from sitemap and no provider calls/lead records. Regression checks all active form types. Frontend source/bundle scan confirms no `/finance` link, old finance component or affirmative offer. Remaining occurrences are the explicit prohibition, legacy backend types or image filenames, not offers.

Reuse: share the notice and retirement pattern, but apply the business decision per dealership. Never delete historical finance leads or platform tables merely to remove an offering.
