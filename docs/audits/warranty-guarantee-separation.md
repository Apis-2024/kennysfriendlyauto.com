# Warranty / Guarantee separation — 2026-10-28

## Reference audit

Read in an actual desktop browser and at 390px, without submitting reference forms:

| Reference | Actual title / H1 | Observed section order |
| --- | --- | --- |
| [Bill’s Warranty](https://billsusedcarsma.com/warranty) | 90-day / 3,000-mile limited warranty | Hero with call/inquiry CTA; four process steps; help panel; component table; important conditions; buyer confidence; three FAQs; footer |
| [Bill’s Guarantee](https://billsusedcarsma.com/guarantee) | 72 Hours / 250 Miles Guarantee | Hero; four purchase/return steps; help; time/mileage eligibility table; conditions; buyer confidence; four FAQs; footer |
| [Deal 1 Warranty](https://dealoneautosales.com/warranty) | Title: 90-Day / 3,000-Mile Vehicle Warranty; H1: 90-Day / 3,000-Mile Limited Warranty | Hero; mechanical overview; period/remedy/limits; exclusions; manufacturer; extended options; specific vehicle; vehicle inquiry form; CTA |
| [Deal 1 Guarantee](https://dealoneautosales.com/money-back-guarantee) | Title: 72-Hour / 250-Mile Vehicle Return Policy; H1: Buy Your Next Vehicle With Confidence | Hero; buyer protection; return limits; pricing/documentation; notice/inspection/transport/refund steps; condition restrictions; highlights; written commitment |

Deal 1’s `.html` navigation addresses resolve to the extensionless pages above. Bill’s desktop Warranty dropdown and mobile Warranty accordion expose separate Warranty and Guarantee links; both also appear in its footer. Deal 1 similarly separates them in desktop/mobile navigation and footer.

Bill’s warranty FAQ was opened: its coverage answer ties expiration to the earlier time/mileage limit. Its warranty hero opens an inquiry modal; Guarantee directs to contact. Deal 1 has a specific-vehicle warranty form with name, phone, email, vehicle and questions. Internal coverage/exclusion/process anchors were inspected. References’ numerical terms and seller-paid transport belong to those businesses. Hidden financing forms on the secondary reference are not an implementation requirement.

## Selective Wheels implementation

| Page | Role | Distinct content |
| --- | --- | --- |
| `/warranty` — Warranty Information | Mechanical coverage documents and repair process | Period, vehicle eligibility, remedy, components, manufacturer, extended options, required documents, separate coverage table and exclusions section, four claim/document steps, vehicle inquiry, FAQ, CTA |
| `/guarantee` — Guarantee & Purchase Terms | Purchase commitments and any applicable return/refund agreement | Clear information, eligibility, time/mileage, required items/condition, inspection, transport, refund, exclusions, written agreement, four return-request steps, dedicated inquiry, FAQ, CTA |

Both return 200 and use independent configuration, H1, title, description, subject and canonical. The common rendering component reuses layout and validated lead infrastructure; it does not duplicate warranty content into Guarantee. Header, mobile menu, footer, home resources, vehicle actions and buyer links expose both pages.

`/return-policy` and `/money-back-guarantee` permanently redirect directly to `/guarantee`. `/warranty-return` redirects to `/warranty`. Only canonical 200 pages appear in the sitemap. Observed browser canonical URLs are `https://selectivewheelspa.com/warranty` and `https://selectivewheelspa.com/guarantee`.

Approved commercial position remains informational: no confirmed universal warranty, return program, duration, mileage, repairs, reimbursement, transport payment or refund deadline was supplied. The page describes what to confirm in the individual written agreement; it grants no invented entitlement. Signed dealer terms and material legal assumptions still need owner/legal review before any commercial promise is added.

Warranty submits `Warranty question` → `warranty_inquiry`; Guarantee submits `Guarantee question` → existing `return_inquiry`. Vehicle interest and stock/VIN fields remain validated and saved. Browser acceptance confirmed both successful submissions and shared browser/server Lead IDs, using synthetic provider responses only.

## Evidence

Automated route/content/sitemap/alias and all-form mapping tests pass. Actual five-width browser layout, SEO, mobile navigation, forms and screenshots are in [full browser acceptance](full-browser-acceptance-2026-10-28.md).
