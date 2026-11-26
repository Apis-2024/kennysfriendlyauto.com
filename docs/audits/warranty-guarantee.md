# Warranty, return and delivery — 2026-10-27 client correction

No signed Selective Wheels warranty, return program or delivery agreement was supplied. The reference’s time, mileage, repair, refund and seller-paid transport promises are **not approved for this dealership**.

`config/buyer_information.php` remains the authoritative policy-content source. `BuyerInformation.vue` now presents a commercial page with a two-part hero, three highlights, numbered responsive cards, a dedicated inquiry section, accordion FAQ and clear closing/related actions. Branding and existing contact pipeline are retained.

| URL | Behavior |
|---|---|
| `/warranty` | Overview, highlights, coverage period, eligibility, covered components, seller’s remedy, exclusions/obligations, manufacturer coverage, optional contracts, vehicle-specific questions, inquiry, FAQ, CTA |
| `/return-policy` | Overview/highlights, eligibility, period, mileage, condition, request, inspection, transport, refund, exclusions, contract priority, inquiry, FAQ, CTA |
| `/money-back-guarantee` | Existing permanent redirect to `/return-policy`; no duplicate indexed guarantee page |
| `/warranty-return` | Existing permanent redirect to `/warranty` |
| `/nationwide-delivery` | Revised presentation of availability, process, estimate, scheduling and receiving the vehicle; no nationwide-service promise inferred from URL |
| `/delivery` | Existing permanent redirect to `/nationwide-delivery` |

Warranty form fields: first/last name, email, phone, vehicle of interest, stock/VIN if known, message. `vehicle_interest` and `vehicle_reference` are validated and persisted in lead payload, sent to Basin and included in notification data. The server resolves `Warranty question` to exact **`warranty_inquiry`**. Return questions resolve to `return_inquiry`; delivery remains `delivery`. Existing `Warranty or return question` is retained as a non-finance compatibility topic.

All inquiries include the no-financing notice. A typed stock/VIN in a policy inquiry is free-text context, never proof of ownership, eligibility or an actual inventory ID. Vehicle purchase inquiries independently resolve the vehicle from the database.

Before publishing concrete guarantees LEO must approve: eligible vehicles; start date, time/mileage limits; coverage/remedy/claims/exclusions and administrator; optional contract availability/provider; return eligibility/notice window/mileage/condition/inspection; transport responsibility; refundable amounts/deductions/timing; actual delivery coverage, carrier/insurance and scheduling. Applicable legal rights are not reduced by informational text. Terms and Privacy templates need owner/legal review of real operations.

Reuse: the configurable hero/highlights/section/FAQ/inquiry layout is independent of dealership identity. Do not copy one dealership’s business promises into another.
