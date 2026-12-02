# GitHub Copilot instructions — AutoShop

Read the repository-root `AGENTS.md`, `docs/project/PROJECT_PROFILE.md`, and the relevant `docs/standards/*.md` before proposing edits. Follow the documented lead/consent/CAPI invariants and prefer existing architectural patterns. `docs/reference/production-reference-2026-12-01.md` describes MS Auto Sales only; never reuse its site identity, Pixel ID, secrets, or inventory assets in another dealership.

Do not rewrite forms, UseBasin, consent, Meta tracking, vehicle availability, production secrets, or deployment behavior during design work unless explicitly required. Preserve source-backed vehicle data and validate mobile UX, accessibility, routes, SEO, and tracking. Report tested versus untested outcomes; use `docs/standards/07-qa-acceptance.md`.
