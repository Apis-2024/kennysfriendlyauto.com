# Reference comparison — 2026-10-27

Scope: current clean `dev` checkout, starting commit `7cb7b77`. Existing Laravel/Vue application and Selective Wheels branding retained. References were read in Chrome; no reference lead was submitted and no credentials, people or copy were transplanted.

| Component | Deal 1 observed | Selective Wheels before | Implemented action |
|---|---|---|---|
| Header / desktop | Inventory, Delivery, Guarantee, Warranty, Our Team, About, Contact | Financing and Trade navigation; separate policy rail | Core buyer links in one navigation; Return Policy label while guarantee is unapproved |
| Mobile | Alternate navigation markup present; existing claimed Chrome tab did not honor viewport override | Drawer missed policy links | Same complete link data for desktop/drawer; Escape, focus cycle, focus restoration, background inert and scroll lock |
| Homepage | Inventory, process, company, reviews and contact sections | Dynamic inventory, no direct policy/team resource group | Preserved page, added compact buyer resources links |
| Team | Hero, introduction, eight portrait cards, help, closing CTA | Config empty; TeamSection existed but no page | `/our-team`; three generated profiles requested by user, biographies, config visibility/order; page labels omitted as explicitly requested |
| About | Company/process/contact sections | Financing copy and CTA | Replaced financing with team/inventory/documentation paths |
| Warranty | Structured coverage, duration, remedy, exclusions, factory/optional coverage and inquiry | Narrow text column and sidebar form | Hero, highlights, coverage cards, remedy/exclusions, full-width inquiry, FAQ and related CTA |
| Return / guarantee | Eligibility/time/mileage/condition/inspection/transport/refund sections | Neutral policy page and safe redirect | Full section structure retained as informational policy; no unapproved guarantee |
| Delivery | Transport, preparation, area, pricing/scheduling and inquiry | Neutral page with simple layout | Shared redesigned policy layout; no unconfirmed service area promises |
| Contact | Business contacts/map and contact entry points | Modal, phone, map; production showed obsolete NY address | Modal preserved; financing warning; corrected example environment and added retired-identity preflight |
| Inventory | Database-like catalogue with filters and 26 displayed results | Production homepage showed empty featured inventory | One isolated local preview record; no production sale listing invented |
| Vehicle details | Gallery/thumbs/lightbox, price/specs/policy links and quote dialog | Dynamic detail/gallery and shared modal existed, financing FAQ/link remained | Removed offers, strengthened modal context, Markdown rendering and hidden-price tracking |
| Inquiry | Quote modal; financing warning | Existing shared modal; no stock/thumbnail warning | Vehicle title/year/make/model/stock/photo, notice, draft protection and provider error handling |
| Footer | Inventory/company/legal/contact groups and financing prohibition | Flat Explore group including financing | Inventory/company/legal grouping and prominent prohibition |
| Meta / CAPI | PageView inline declaration; vehicle scripts for attribution, ViewContent and lead tracking | Protected Laravel implementation already existed | Retained implementation; compared to authorized client specification; exact live receipt/dedup acceptance remains external |

Sources: [Home](https://dealoneautosales.com/), [Team](https://dealoneautosales.com/our-team), [Warranty](https://dealoneautosales.com/warranty), [Return](https://dealoneautosales.com/money-back-guarantee), [Delivery](https://dealoneautosales.com/nationwide-delivery), [About](https://dealoneautosales.com/about/), [Contact](https://dealoneautosales.com/contact/). Actual navigation also uses `.html` aliases. Static web fetches sometimes failed; Chrome rendered the pages.

The reference contains legacy financing text in hidden quick-action forms and a vehicle overview despite a no-finance notice. Those contradictions were not adopted. Page structure was used as a reference, not proof of Selective Wheels business terms.

The [requested Bill’s vehicle reference](https://billsusedcarsma.com/inventory/2026-ford-f150-raptor-r) loaded after a slow initial navigation. Verified gallery, specifications, description/features, related vehicles and Check Availability dialog. The dialog has contact fields and a no-finance notice. No vehicle data was copied into a sale listing.

Chrome’s viewport capability did not change `innerWidth` on claimed reference tabs; reference mobile behavior is not claimed as fully verified. Local responsive verification is recorded separately in the final acceptance report.
