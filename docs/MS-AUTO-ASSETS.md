# M S Auto Sales — media manifest

All six photos were generated with the built-in `image_gen` tool and exported to WebP for this repository. They are illustrative lifestyle images, not photographs of actual stock, staff, or dealership premises. Inventory photographs were not used as references and were not edited.

## Delivered assets

| Base path under `public/images/ms-auto/` | Purpose | Large | Small |
| --- | --- | --- | --- |
| `prairie-drive` | Home hero and default social image | 1536×1024, 198166 bytes | 800×533, 63644 bytes |
| `driver-seat` | Home introduction | 1536×1024, 101512 bytes | 800×533, 35484 bytes |
| `open-road` | Trade-in and About selection | 1536×1024, 188028 bytes | 800×533, 59306 bytes |
| `keys-and-plans` | Contact | 1536×1024, 114704 bytes | 800×533, 41052 bytes |
| `mirror-and-horizon` | About introduction and social image | 1536×1024, 79326 bytes | 800×533, 35162 bytes |
| `road-ahead` | Finance | 1536×1024, 76580 bytes | 800×533, 30096 bytes |

Large files use `.webp`; small files use `-800.webp`. Original generated PNGs remain in the image tool's generated-images directory; the website uses only the project-local WebP files. Color and crop of inventory photographs were not changed.

## Brand assets

- `public/images/brand/ms-auto-logo.svg`: original MS monogram and horizontal wordmark for light surfaces, 268×56.
- `public/images/brand/ms-auto-logo-light.svg`: light wordmark for dark surfaces, 268×56.
- `public/images/brand/ms-auto-mark.svg`: compact monogram, 64×56.
- `public/favicon.svg`: square MS mark, with regenerated `favicon-16x16.png`, `favicon-32x32.png`, `favicon-192x192.png`, `favicon.ico`, and `apple-touch-icon.png`.
- `public/site.webmanifest`: current company and theme.

SVG marks were authored directly as vector paths and text. They are not generated raster logos.

## Fonts

`public/fonts/ms-auto/barlow-condensed-latin.woff2` and `dm-sans-latin.woff2` were downloaded from Google Fonts and are bundled/versioned by Vite. OFL licenses are stored alongside the files as `Barlow-OFL.txt` and `DM-Sans-OFL.txt`. No runtime Google Fonts requests are required.

## Final generation prompts

### prairie-drive

Use case: photorealistic-natural. Asset type: automotive website hero photo for M S Auto Sales, landscape 3:2. Create an original realistic editorial automotive photograph: a graphite blue everyday American midsize SUV parked on a wide weathered paved turnout in the western Nebraska prairie, low sandstone bluffs in the far distance, soft blue sky. Front three quarter view, entire vehicle in frame, car dominates foreground, generous clean sky in upper third. Natural late afternoon light, warm sun on cool blue metallic body, tactile asphalt and dry grass, understated automotive magazine photography, 50mm lens, realistic tires, windows and shadows. Calm confident mood, slate blue and sunbaked terracotta grading, no oversaturated orange. No people, no buildings, no dealership lot, no signage, no readable plates, no logos, no text or watermarks. This is illustrative lifestyle imagery, not a photo of inventory or actual dealership premises. Save the generated image file for use in the project and return its local file path.

### driver-seat

Use case: photorealistic-natural. Asset type: About page original automotive editorial photograph, 3:2 landscape. Close oblique view through the open driver's door of a clean ordinary American pre-owned vehicle: textured charcoal steering wheel and dashboard on left, saddle tan leather front seat on right, Nebraska prairie softly visible beyond windshield. Natural soft afternoon light, calm magazine photography, realistic materials and geometry, medium format detail, slate blue and warm sand grading to harmonize with a navy terracotta website. No people, no visible badges or text, no watermarks, no dealership premises. Illustrative lifestyle image, not a representation of an actual vehicle in inventory. Full bleed photograph only.

### open-road

Use case: photorealistic-natural. Asset type: automotive website trade-in page original photograph, 3:2 horizontal. A muted silver everyday American pickup seen from behind at three quarter angle, parked on a paved road beside golden prairie in western Nebraska, long flat horizon with small sandstone formations in distance. Wide environmental composition, vehicle small in right half, open sky and road, no buildings. Morning sunlight, cool slate shadows, warm sunbaked sand, documentary automotive magazine feel, honest everyday vehicle, natural imperfections. All four tires naturally placed, realistic reflections. No people, no dealership location, no visible car badges, no text, logos, watermark or readable license plates. Illustrative lifestyle photography not an actual inventory listing.

### keys-and-plans

Use case: photorealistic-natural. Asset type: original contact and financing website editorial photograph, landscape 3:2. Intimate still life, modern plain black car key fob with a small blank leather keyring resting on a closed blank cream notebook on natural walnut desk, partial vehicle window out of focus in the background with Nebraska prairie light. Oblique overhead camera, beautifully natural textures, asymmetrical composition, late afternoon sidelight, soft shadows, everyday American automotive atmosphere, restrained slate blue and warm copper sand grading. No people or hands, no office or dealership interior shown, no actual company premises, no pens spelling any lettering, no printed documents, no readable text, visible logos or watermarks. Clearly an illustrative conceptual photo about planning a next vehicle, not inventory photography.

### mirror-and-horizon

Use case: photorealistic-natural. Asset type: original About page automotive editorial photograph for a Nebraska used car dealership website, landscape 3:2. A close study of the side of a clean deep slate blue everyday American sedan, looking along the driver-side mirror, front window and shoulder line, with a quiet western Nebraska prairie road and low sandstone bluffs reflected naturally in the mirror and glass. The mirror is the focal point in the left-middle foreground, vehicle body fills the lower half, horizon and dry grass softly out of focus beyond. Realistic premium editorial photography without luxury styling, soft natural afternoon light, restrained warm sand and cool slate colors, believable reflections, 85mm lens detail. No people, no dealership buildings, no actual premises, no brand badges, logos, license plates, readable text or watermark. Illustrative lifestyle imagery, not an actual stock vehicle.

### road-ahead

Use case: photorealistic-natural. Asset type: original Finance page automotive lifestyle photograph, landscape 3:2. View from a parked everyday American vehicle's front passenger seat toward the windshield: partial textured charcoal dashboard and the edge of a tan seat in the lower foreground, steering wheel at far left, a quiet paved two lane road continuing across open Nebraska prairie beyond the windshield as the main focus. Soft late afternoon light, a realistic analog everyday driving environment, natural reflections, calm composition about planning the road ahead. Landscape is a plausible illustrative Great Plains scene, no exact landmark claim. Understated editorial magazine photography, muted slate blue, warm sand, gentle terracotta highlights, no oversaturation. No people or hands, no keys or notebooks, no buildings, no dealership premises, no branding, logos, text or watermark, no readable instrument or screen text. An illustrative lifestyle image, not inventory photography.
