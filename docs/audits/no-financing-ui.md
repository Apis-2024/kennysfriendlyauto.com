# No Financing UI — 2026-10-28

The shared `NoFinancingNotice` is present in vehicle and general contact dialogs, buyer-information forms, trade-in and the legacy vehicle inquiry component. The notice uses the shared dealer name and appears before inputs, after vehicle identification where applicable.

Exact visible text:

**NO FINANCING AVAILABLE**

**Selective Wheels does not offer financing.**

The former pale background now uses ink `#101318`, a two-pixel brand-gold border, 20px padding, rounded corners and a gold `#e7b56f` bold heading. Supporting text is white. There is no notice animation. The semantic aside has the accessible name “Financing availability”.

Computed browser colors matched the CSS tokens. Calculated WCAG sRGB text contrast: white on ink **18.61:1**; gold heading on ink **9.96:1**, both above 4.5:1. At 320px the box was 265px wide × 116px high and wrapped without clipping; at 390px 335px × 92px; desktop 599px × 92px. No horizontal overflow occurred.

## Acceptance screenshots

- [vehicle-inquiry-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-1440.png)
- [vehicle-inquiry-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-390.png)
- [vehicle-inquiry-320.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-320.png)
- [contact-form-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-form-1440.png)
- [contact-form-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-form-390.png)
- [vehicle-inquiry-provider-error.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-provider-error.png)
- [vehicle-inquiry-success.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/vehicle-inquiry-success.png)
- [contact-success-focus.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/acceptance-20261028/contact-success-focus.png)

Contact uses the existing contact dialog opened by its page CTA; the screenshots show that actual form. Vehicle and contact keyboard traps, Escape, trigger restoration and retained drafts were exercised in the browser. The success heading now receives focus after an accepted submission, avoiding the disabled close-button timing race. Phone validation and provider rejection preserve inputs; no success or Lead event is emitted until provider acceptance. `/finance` remains 410, with no financing application added.
