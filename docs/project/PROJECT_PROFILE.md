# Kenny's Friendly Auto — project profile

Updated 2026-12-02. This profile records the current local configuration and remaining verification work. It is not a production deployment approval.

## Identity and content

| Item | Current value | Evidence / status |
|---|---|---|
| Public name | Kenny's Friendly Auto | The user supplied the prior logo with this exact name on 2026-12-02 and requested it as the basis for the new logo. Former repository config and public directory listings say Kenny's Friendly Services; confirm the legal/business name before production. No LLC in public UI. |
| Domain | kennysfriendlyauto.com | Repository name and former Kenny config. |
| Address | 191 Wellsville St, Bolivar, NY 14715 | Former Kenny config and public directory listings. |
| Phone | +1 (585) 928-2480 | Former Kenny config and public directory listings. |
| Customer email | sales@kennysfriendlyauto.com | Former Kenny `.env.example`; ownership and inbox operation still need confirmation. |
| Hours | Mon-Fri 9:00 AM-5:00 PM; Sat-Sun Closed | Former Kenny config only. Public listings disagree; confirm with dealer before production. |
| Logo / icon | `public/images/brand/kennys-friendly-auto-logo.svg` and matching light/mark variants | Adapted from the user-supplied prior logo, with blue/yellow colors. |
| Homepage editorial photo | `public/images/kennys/open-road-{800,1600}.webp` | Existing Kenny repository asset restored from HEAD. It is not presented as a vehicle for sale or a dealership photo. |
| Team | Eight temporary profiles on local development only | `TEAM_DEMO_ENABLED=true` shows eight named profiles with generated portraits on local `/our-team` and `/about`; production keeps the public team empty. The same profiles remain available through the access-controlled `/catalog-preview/our-team` route. Real Kenny staff names, photos, and bios have not been supplied. |
| Google Maps point | Kenny's Friendly Services at the Bolivar address | The user supplied `https://maps.app.goo.gl/YhhgUXfCWmFvCMpP7`. It opens the correct location, but Google's listing title differs from the website display name Kenny's Friendly Auto. The embedded map and directions now target this business listing; the page frame uses the website display name. The Google listing name requires a separate owner-side update if it should say Kenny's Friendly Auto. |

## Routes and data

- `/` uses `HomeController` with dynamic featured vehicles, categories, makes, models, years, and review summary.
- `/inventory` and `/inventory/{vehicle:slug}` retain database-backed filtering, availability, VDP and inquiry routes.
- `POST /contact` and `POST /inventory/{vehicle:slug}/inquiry` retain the existing lead pipeline. `/capi.php` remains the receipt endpoint.
- `/finance` and `/trade-in` return 410. `/service` and `/delivery` redirect to contact. `/warranty` and `/guarantee` remain routed to buyer information. Their business terms were in the former Kenny repository but still need dealer confirmation.
- The local SQLite file has no active, available public inventory. The original Kenny inventory feed or table and current vehicle media have not been supplied. Three inactive sample vehicles were added for the private `/catalog-preview` route; their photos are existing repository assets, and they are clearly identified as illustrative, not offered for sale. When there are no public vehicles, local loopback `/` also shows this marked preview so the homepage layout can be reviewed. Production `/` still queries only active, available listings. Other environments require the configured token for `/catalog-preview`.
- Google reviews are disabled locally until a verified Kenny place ID and API key are supplied.

## Integrations and runtime

- Local `.env` uses the existing `APP_KEY`, SQLite, file sessions/cache, sync queue, and log mailer. It contains no active Meta credentials or UseBasin endpoint.
- Meta Pixel and CAPI are disabled. No Kenny Pixel ID or access token is known. The English-only, consent-gated Lead contract is unchanged.
- The main form destination (`USEBASIN_FORM_ENDPOINT`) and production notification inbox need confirmation. `app:integrations:check` fails locally until the form destination is set.
- Production FPM user, queue worker, deployment target and live Meta delivery were not checked in this task.
