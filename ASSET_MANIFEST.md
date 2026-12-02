# M S Auto Sales - Visual Asset Manifest

Updated: 2026-11-30 (V6)

## Versioned Brand Assets (`public/images/brand/` & `public/`)

Versioned `-v5.webp` filenames bust the 30-day Nginx static cache (`Cache-Control: public, max-age=2592000`) on returning browsers without disabling global caching.

| File | Usage | Format | Notes |
| --- | --- | --- | --- |
| `public/images/brand/ms-auto-logo-v5.webp` | Primary header logo (light background) | WebP (`960x320`) | Transparent graphic-designed MS road emblem + wordmark (`sha256=12a8e6dee092ae64...`) |
| `public/images/brand/ms-auto-logo-dark-v5.webp` | Dark text variant (light background) | WebP (`960x320`) | Matches primary header mark |
| `public/images/brand/ms-auto-logo-light-v5.webp` | Dark-background footer logo | WebP (`960x320`) | Transparent background, dark emblem with subtle stone rim + bright cream wordmark (`sha256=9bc209f77d28f881...`) |
| `public/images/brand/ms-auto-mark-v5.webp` | Compact square emblem (`<390px` header, dealer badge) | WebP (`512x512`) | Standalone MS road emblem |
| `public/images/ms-auto/og-ms-auto-v5.webp` | OpenGraph social preview | WebP (`1200x630`) | Clean brand card on warm stone background |
| `public/favicon.ico`, `favicon-16x16.png`, `favicon-32x32.png`, `favicon-192x192.png`, `apple-touch-icon.png`, `android-chrome-192x192.png`, `android-chrome-512x512.png` | Browser & PWA icons (`?v=5` cache-busted in `app.blade.php` & `site.webmanifest`) | ICO / PNG | Derived from `ms-auto-mark` |

## V6 Customer-Facing Automotive Photography (`public/images/ms-auto/`)

The following V6 images were generated specifically for this project with OpenAI's built-in image generation tool on 2026-11-30. They were visually inspected for vehicle geometry, lighting, reflections, wheels, signage, text, and obvious generation artifacts, converted to WebP locally, and do not require public source captions. They are marketing scenes, not representations of vehicles currently offered for sale.

| File | Usage | Subject | Provenance |
| --- | --- | --- | --- |
| `public/images/ms-auto/v6-home-hero.webp` | Home hero | Silver sedan, dark blue SUV, and white pickup on an open lot | Project-original AI-assisted marketing image; prompt required natural daylight, correct proportions, no readable plates, signage, building, text, or watermark. |
| `public/images/ms-auto/v6-home-about.webp` | Home About preview | White SUV and blue sedan in natural late-afternoon light | Project-original AI-assisted marketing image; inspected at `1448x1086`. |
| `public/images/ms-auto/v6-about-shopping.webp` | About hero | Two shoppers viewing a dark gray SUV | Project-original AI-assisted marketing image; inspected at `1536x1024`; not presented as dealership staff. |
| `public/images/ms-auto/demo-2022-toyota-camry-se.webp` & `demo-2022-toyota-camry-se-800.webp` | Private protected catalog preview only | Silver 2022 Toyota Camry SE, front-left inventory view | Project-original AI-assisted preview image; inspected for Toyota emblem, Camry SE body geometry, wheels, lights, mirrors, reflections, plates, text, and artifacts. It replaces the former CC BY-SA preview image. |

## Retained Licensed Editorial Sources (`public/images/ms-auto/`)

These files remain in the repository for documented provenance and possible licensed use. V6 does not render the attribution-required Ford or Subaru photographs on public pages.

| File | Usage | Subject | Source, License & Public Attribution |
| --- | --- | --- | --- |
| `public/images/ms-auto/real-ford-f150.webp` & `real-ford-f150-800.webp` | Retained, not rendered by V6 | 2021 Ford F-150 Lariat SuperCrew in Rapid Red Metallic, outdoor natural daylight | Wikimedia Commons: `File:2021 Ford F-150 (fourteenth generation) front view 01.png` by Gold Pony, licensed under **CC BY 3.0** (`https://creativecommons.org/licenses/by/3.0/`). Modifications: cropped, resized, converted to WebP. |
| `public/images/ms-auto/real-jeep-grand-cherokee.webp` & `real-jeep-grand-cherokee-800.webp` | About Us (`Local dealership` showcase, illustrative only) | 2022 Jeep Grand Cherokee Summit (WL) in Bright White, outdoor natural daylight | Wikimedia Commons: `File:22 Jeep Grand Cherokee Summit.jpg` by HJUdall, dedicated under **CC0 1.0 Public Domain**. Modifications: cropped, resized, converted to WebP. |
| `public/images/ms-auto/real-subaru-outback.webp` & `real-subaru-outback-800.webp` | Retained, not rendered by V6 | 2022 Subaru Outback Wilderness (United States), outdoor overcast daylight | Wikimedia Commons: `File:2022 Subaru Outback Wilderness (United States) front view 01.png` by Gold Pony, licensed under **CC BY 3.0** (`https://creativecommons.org/licenses/by/3.0/`). Modifications: resized, converted to WebP. |

## Our Team Portraits (`public/images/ms-auto/team/`)

Restored selectively from Git commit `98f5857` (originally created in `1ce7bc3` per the 2026-11-20 AutoShop Checklist directive; full prompts documented in `docs/MS-AUTO-TEAM-ASSETS.md`). All 8 portraits are `640x800` WebP, inspected individually for natural proportions, lighting, and absence of AI artifacts.

| File | Profile | Format & Size |
| --- | --- | --- |
| `public/images/ms-auto/team/daniel-hayes.webp` | Daniel Hayes - Owner & General Manager | WebP (`640x800`, 50.5 KB) |
| `public/images/ms-auto/team/rachel-morgan.webp` | Rachel Morgan - Sales Manager | WebP (`640x800`, 47.4 KB) |
| `public/images/ms-auto/team/marcus-reed.webp` | Marcus Reed - Vehicle Sales Specialist | WebP (`640x800`, 60.9 KB) |
| `public/images/ms-auto/team/elena-torres.webp` | Elena Torres - Bilingual Sales Specialist | WebP (`640x800`, 44.1 KB) |
| `public/images/ms-auto/team/brian-coleman.webp` | Brian Coleman - Inventory Coordinator | WebP (`640x800`, 49.9 KB) |
| `public/images/ms-auto/team/sarah-bennett.webp` | Sarah Bennett - Customer Care Coordinator | WebP (`640x800`, 50.3 KB) |
| `public/images/ms-auto/team/kevin-brooks.webp` | Kevin Brooks - Vehicle Preparation Specialist | WebP (`640x800`, 41.8 KB) |
| `public/images/ms-auto/team/amanda-collins.webp` | Amanda Collins - Office & Title Coordinator | WebP (`640x800`, 53.9 KB) |

## Pending External Content

- **Inventory vehicle photos:** Awaiting confirmed dealer inventory (`Our Price`, mileage, and real lot photographs). The isolated `MS-DEMO-001` vehicle can be installed on an authorized server with `php artisan app:catalog-preview install`; it remains inactive, is available only behind the token-protected `/catalog-preview` routes, and is removed with `php artisan app:catalog-preview remove`. The public production seeder restriction remains unchanged.
- **Our Team owner sign-off:** Eight dealership team profiles and WebP portraits remain active on `/our-team` (with 4-person preview on `/about`); owner confirmation or swap with actual staff names/photos can be updated directly in `config/site.php` and `public/images/ms-auto/team/`.
