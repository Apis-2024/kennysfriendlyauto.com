# MS AUTO SALES — FINAL REMEDIATION & DEVELOPMENT ACCEPTANCE REPORT

**Проект:** M S Auto Sales (`https://msautosales-ne.com/`)  
**Локальный репозиторий:** `/home/zaur/Documents/Project/AutoProjects/msautosales-ne.com` (`master`, базовый коммит `c7f6d3bcbc1f891a9b5fd3e0564a817b78874936`)  
**Дата выполнения ремедиации:** 28 ноября 2026  
**Статус выполнения:** Все локальные программные, функциональные, визуальные и инфраструктурные исправления завершены и верифицированы автотестами и браузерными проверками. В соответствии с ограничениями задачи действия `git push`, деплой в production (`./deploy`), изменение production `.env` / БД / Nginx и отправка реальных тестовых лидов в UseBasin или событий в Meta **не выполнялись**.

---

## Содержание

- [Раздел A. Исправленные проблемы](#раздел-a-исправленные-проблемы)
- [Раздел B. Forms](#раздел-b-forms)
- [Раздел C. Meta Pixel и CAPI](#раздел-c-meta-pixel-и-capi)
- [Раздел D. FastCGI и HTTP 502](#раздел-d-fastcgi-и-http-502)
- [Раздел E. Inventory](#раздел-e-inventory)
- [Раздел F. Визуальные исправления](#раздел-f-визуальные-исправления)
- [Раздел G. Тесты](#раздел-g-тесты)
- [Раздел H. AutoShop Checklist](#раздел-h-autoshop-checklist)
- [Раздел I. Итоговое решение](#раздел-i-итоговое-решение)

---

## Раздел A. Исправленные проблемы

Полная таблица всех дефектов из аудита от 28.11.2026 (`AUTOSHOP_AUDIT_REPORT.md`), причины их возникновения, внесённых изменений и способа проверки:

| ID | Проблема из аудита | Причина | Внесённое исправление (файлы) | Как проверено | Статус |
| --- | --- | --- | --- | --- | --- |
| **ISSUE-01 (P0)** | 8 из 12 точек открытия `ContactModal` (`home_hero`, `home_empty_inventory`, `home_story`, `home_faq`, `cta_band`, `location`, `our_team`, `inventory`) приводили к HTTP 422 при отправке формы | Несинхронизированный список допустимых `source` в `StoreContactLeadRequest` после редизайна страниц | Создан централизованный серверный контракт `app/Support/ContactLeadSource.php` (24 источника) и клиентский контракт `resources/js/Support/contactLeadSources.js` с нормализацией в `ContactModal.vue`; `StoreContactLeadRequest.php` переведён на `Rule::in(ContactLeadSource::values())` | PHPUnit `LeadSubmissionTest::test_all_contact_modal_sources_pass_validation_and_match_frontend_contract` (автосканер всех `.vue` файлов + POST по всем 24 источникам) и Node unit-тест `metaTracking.test.js` | **FIXED** |
| **ISSUE-02 (P0)** | Meta Pixel и CAPI не активированы на production (`META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN` пусты) | Рекламные ключи ещё не переданы владельцем проекта | Подтверждена 100% готовность кода к активации через `.env` без правок кода; при пустых ключах сайт, формы и `capi.php` работают в режиме безопасного no-op без ошибок | PHPUnit `MetaCapiServiceTest` (25 тестов), `MetaReceiptContractTest`, `CapiLeadDeliveryTest`, `npm test` (`metaTracking.test.js`) | **READY (Awaiting Credentials)** |
| **ISSUE-03 (P0)** | Полная потеря рекламной атрибуции (`fbclid` → `_fbc` и `utm_*`) при первом заходе и навигации до клика в баннере согласия | `CookieConsentBanner.vue` отправлял в `POST /privacy/consent` только `choice` без `attribution`, а при переходе на другую страницу до согласия query-параметры терялись | В `resources/js/Services/privacyConsent.js` добавлены `capturePendingAttribution()`, `getAttributionPayload()`, `clearPendingAttribution()` (хранение первого рекламного перехода в памяти/`sessionStorage` без записи cookie до согласия и очистка при отказе/GPC); `CookieConsentBanner.vue` передаёт `attribution` в `/privacy/consent` | PHPUnit `PrivacyConsentTest::test_legacy_consent_cookie_is_accepted_and_replaced_and_pending_attribution_is_persisted` + Node unit-тест в `metaTracking.test.js` | **FIXED** |
| **ISSUE-04 (P0)** | Browser Advanced Matching использовал `fbq('set', 'userData', matchingData)`, который в официальном `fbevents.js` работает только для `ShopifyAppIntegratedPixel` | Несовместимый со стандартным Meta Pixel API вызов в `resources/js/Services/metaTracking.js:47` | Заменён на официально поддерживаемый Meta способ deferred Manual Advanced Matching: `window.fbq('init', window.__msAutoMetaPixelId, matchingData)` перед `window.fbq('track', 'Lead', ...)` (проверено по коду `function Ke` в `fbevents.js` и эталону Selective Wheels); восстановлен `trackSearch(query)` в `Inventory/Index.vue` | Node unit-тест `accepted receipt updates matching via supported deferred fbq init and preserves the shared Lead ID` в `tests/Frontend/metaTracking.test.js` | **FIXED** |
| **ISSUE-05 (P0)** | На сайте был опубликован синтетический автомобиль `2025 Toyota Camry #MS0001` без цены и пробега с несогласованными AI-фото | Демо-запись из `MsAutoLaunchInventorySeeder` осталась активной при отсутствии реальных авто от дилера | Создана безопасная миграция `database/migrations/2026_11_28_000001_unpublish_synthetic_launch_camry.php` (переводит `#MS0001` в `is_active = false`, `is_featured = false`, `status = 'draft'`); в `MsAutoLaunchInventorySeeder`, `VehicleSeeder`, `DatabaseSeeder` добавлена защита от запуска в `production`; улучшен Empty State на `/` и `/inventory` | Выполнена локальная миграция; проверено в Playwright (`remediated-inventory-empty-desktop.png`) и PHPUnit `MsAutoLaunchInventorySeederTest` | **FIXED** |
| **ISSUE-06 (P1)** | Утечка чужого брендинга (`msm_privacy_preferences`, `msm_auto_cookie_consent`, `Cars For Less`, `MSM Auto`, `Delmar`, `.py`-скрипт, видео 6.57 MB, 14 папок чужих авто, чужие VIN-архивы) | Остатки файлов и названий cookies от предыдущих шаблонов в репозитории и `public/` | Cookie переименована в `ms_auto_privacy_preferences` (с поддержкой чтения и автоудаления legacy `msm_privacy_preferences`), LocalStorage — в `ms_auto_cookie_consent`, глобал — в `window.__msAutoMetaPixelId`; обновлена `CookiePolicy.vue`; удалены все чужие файлы/папки из `public/images/`, `database/database-seed.sqlite`, `database/imports/real-vehicles/` и мёртвые классы Finance/TradeIn; в `deployment/remote.sh` добавлена функция `cleanup_retired_public_assets()` | Проверено `git status`, PHPUnit `PrivacyConsentTest`, `ExampleTest`, `DealerRedesignTest` и Playwright | **FIXED** |
| **ISSUE-08 (P1)** | Монограмма `MS` в логотипе читалась как `M5` из-за прямоугольной верхней полки буквы `S` | Геометрия SVG-контура буквы `S` повторяла цифру `5` | Спроектирован новый типографический контур буквы `S` с плавными верхним и нижним полукольцами и диагональной S-спинкой; перегенерированы все 6 SVG (`ms-auto-logo.svg`, `ms-auto-logo-light.svg`, `ms-auto-logo-dark.svg`, `ms-auto-mark.svg`, `ms-auto-compact.svg`, `favicon.svg`), 5 прозрачных WebP и 7 PNG/ICO favicons (`16×16`..`512×512`) | Визуальная инспекция всех растровых/векторных размеров (`16×16`, `32×32`, `320×68`, `512×512`) и скриншотов страниц в Playwright | **FIXED** |
| **ISSUE-09 (P1)** | Невидимая кнопка закрытия `×` в полноэкранном Lightbox галереи (`#0a1322` на `#0a1322`) и тёмные полосы letterbox в `.gallery-stage` | Отсутствие стилей `.gallery-lightbox .icon-close` для тёмного фона и соотношение `16 / 10` вместо `16 / 9` | В `resources/css/app.css` добавлены стили `.gallery-lightbox .icon-close` (`width/height: 44px`, `color: #ffffff`, `background: rgba(255,255,255,0.12)`, `border: 1px solid rgba(255,255,255,0.32)`, `:hover`/`:focus-visible`/`:active`), а `.gallery-stage` переведён на `aspect-ratio: 16 / 9` с `object-fit: cover` | Измерено в Playwright (`color: rgb(255, 255, 255)`, `44x44px`) + скриншот `remediated-lightbox-close.png` | **FIXED** |
| **ISSUE-10 (P1)** | Кнопки `.mobile-quick-actions` («Browse Inventory» и «Send Inquiry») переполняли и обрезались в мобильном меню на 390px и 320px | `grid-template-columns: 1fr 1fr` без `minmax(0, 1fr)` при `padding: 12px 24px` и `white-space: nowrap` | В `resources/css/app.css` задано `grid-template-columns: repeat(2, minmax(0, 1fr))` с компактным горизонтальным padding `12px 10px` на `360px–430px` и автоматическим перестроением в 1 колонку (`grid-template-columns: 1fr`) на `≤359px` (`320px`), плюс кнопка закрытия меню `44×44px` | Проверено в Playwright на `430px`, `390px`, `360px` и `320px` (`clipped: false` на всех разрешениях) + скриншоты `remediated-mobile-menu-390.png` и `remediated-mobile-menu-320.png` | **FIXED** |
| **ISSUE-11 (P1)** | Поиск в Inventory по номеру со знаком `#` (`#MS0001`) возвращал 0 результатов | `InventoryController` искал подстроку `#ms0001` буквально, тогда как в БД `stock_number` хранится без `#` (`MS0001`) | В `app/Http/Controllers/InventoryController.php` добавлена нормализация поискового запроса (`ltrim($rawTerm, "# \t\n\r\0\x0B")`), поддерживающая поиск как с `#`, так и без `#`, в любом регистре и с пробелами для любых stock numbers | PHPUnit `DealerRedesignTest::test_inventory_search_filters_sorting_and_pagination_remain_composable` (`#NE-100`, `#ne-100`, `  #ne-100  `, `NE-100`) | **FIXED** |
| **ISSUE-12..16 (P1/P2)** | Мелкие визуальные, контентные и производительные замечания: пустой `<Icon name="chevron-down" />`, длинные H1 в breadcrumbs `/about` и `/our-team`, неточный alt баннера `/our-team`, остатки слов `financing`/`credit approval`/`appraisal` в `/privacy-policy` и `/terms`, `vin` в payload лидов, отсутствие preload Hero и gzip/HTTP2/cache в Nginx-шаблоне деплоя | Отсутствовал `<template v-else-if="name === 'chevron-down'">` в `Icon.vue`; не был передан проп `breadcrumb` в `PageBanner`; в `nginx.conf` на VPS был закомментирован `gzip_types` | Добавлен `chevron-down` в `Icon.vue`; переданы `breadcrumb="Our Story"` в `About.vue` и `breadcrumb="Our Team"` + точный `image-alt` Honda Civic в `OurTeam.vue`; очищены тексты `PrivacyPolicy.vue` и `Terms.vue`; удалён ключ `vin` из `ContactLeadService.php` и `VehicleLeadService.php`; сжаты `hero-f150-mobile.webp` (до 30.2 KB) и `hero-f150-800.webp` (до 46.2 KB) + добавлен `<link rel="preload">` в `app.blade.php`; в `deployment/remote.sh` добавлены `http2`, `gzip_types`, `Cache-Control` и security headers | PHPUnit (84 теста), Node unit-тесты (11 тестов), `bash -n deployment/remote.sh`, Playwright (60 проверок маршрут×вьюпорт) | **FIXED** |

---

## Раздел B. Forms

### 1. Централизованный контракт источников `source`
Для исключения расхождений между фронтендом и серверной валидацией внедрён единый словарь допустимых источников лида:
- **Backend:** [ContactLeadSource.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Support/ContactLeadSource.php) (`ContactLeadSource::ALLOWED` / `ContactLeadSource::values()`), подключённый в [StoreContactLeadRequest.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Http/Requests/Lead/StoreContactLeadRequest.php#L40).
- **Frontend:** [contactLeadSources.js](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Support/contactLeadSources.js) (`CONTACT_LEAD_SOURCES`, `normalizeContactLeadSource()`), подключённый в [ContactModal.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/ContactModal.vue#L35).

### 2. Полный список проверенных точек открытия `ContactModal` и их `source`

| Точка открытия в интерфейсе | Компонент / Страница | Передаваемый `source` | Серверная валидация (`POST /contact`) | Сохранение в БД и передача в UseBasin |
| --- | --- | --- | --- | --- |
| Кнопка «Inquire Now» в шапке (Desktop) | [SiteLayout.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Layouts/SiteLayout.vue#L186) | `header` | PASS (302 Redirect) | PASS (`source: "header"`) |
| Кнопка «Send Inquiry» в мобильном меню | [SiteLayout.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Layouts/SiteLayout.vue#L88) | `mobile_menu` | PASS (302 Redirect) | PASS (`source: "mobile_menu"`) |
| Кнопка «Inquire» в нижней мобильной панели | [SiteLayout.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Layouts/SiteLayout.vue#L340) | `mobile_sticky` | PASS (302 Redirect) | PASS (`source: "mobile_sticky"`) |
| Кнопка «Open Contact Form» в футере | [SiteLayout.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Layouts/SiteLayout.vue#L314) | `footer` | PASS (302 Redirect) | PASS (`source: "footer"`) |
| Кнопка «Contact Us» в главном Hero | [Home.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Home.vue#L110) | `home_hero` | PASS (302 Redirect) | PASS (`source: "home_hero"`) |
| Кнопка «Ask About Availability» в Empty State на главной | [Home.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Home.vue#L250) | `home_empty_inventory` | PASS (302 Redirect) | PASS (`source: "home_empty_inventory"`) |
| Кнопка «Schedule a visit» в блоке Story на главной | [Home.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Home.vue#L385) | `home_story` | PASS (302 Redirect) | PASS (`source: "home_story"`) |
| Кнопка «Ask a Question» в блоке FAQ на главной | [Home.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Home.vue#L401) | `home_faq` | PASS (302 Redirect) | PASS (`source: "home_faq"`) |
| Кнопка «Contact Our Team» в сквозном блоке `FinalCta` | [FinalCta.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/FinalCta.vue#L33) | `cta_band` | PASS (302 Redirect) | PASS (`source: "cta_band"`) |
| Кнопка «Send a Message» в блоке `LocationSection` | [LocationSection.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/LocationSection.vue#L45) | `location` | PASS (302 Redirect) | PASS (`source: "location"`) |
| Кнопка «Message Our Team» на странице Our Team | [OurTeam.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/OurTeam.vue#L70) | `our_team` | PASS (302 Redirect) | PASS (`source: "our_team"`) |
| Кнопка «Ask our team» в каталоге `/inventory` (при активных фильтрах / в пустом каталоге) | [Inventory/Index.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Inventory/Index.vue#L456) | `inventory` / `inventory_empty` | PASS (302 Redirect) | PASS (`source: "inventory"` / `"inventory_empty"`) |
| Кнопка «Inquire» на карточке автомобиля (`VehicleCard`) | [VehicleCard.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/VehicleCard.vue#L74) | `inventory_card` | PASS (302 Redirect) | PASS (`source: "inventory_card"`) |
| Кнопки «Inquire About This Vehicle» на странице VDP | [Inventory/Show.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Inventory/Show.vue#L155) | `vehicle_detail` / `vehicle_sticky` | PASS (302 Redirect) | PASS (`source: "vehicle_detail"` / `"vehicle_sticky"`) |
| Кнопка «Open Contact Form» на странице `/contact` | [Contact.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Contact.vue#L86) | `contact` | PASS (302 Redirect) | PASS (`source: "contact"`) |
| Кнопка «Ask a Question» на страницах `/warranty` и `/guarantee` | [BuyerInformation.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/BuyerInformation.vue#L77) | `warranty` / `guarantee` | PASS (302 Redirect) | PASS (`source: "warranty"` / `"guarantee"`) |

### 3. Соблюдение обязательных требований к формам
- **Открытие в Pop-up (`ContactModal`):** все кнопки Contact и Vehicle Inquiry открывают модальное окно без перезагрузки и без скролла к нижним секциям.
- **Обязательные поля:** `first_name *`, `phone *` (маска США `+1 (308) 633-1271` в [usPhone.js](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Support/usPhone.js), серверная нормализация к 10 цифрам US NANP), `email *` (обязателен на клиенте и сервере; в резервном компоненте [VehicleInquiryModal.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/VehicleInquiryModal.vue#L22) также устранена старая пометка `(optional)`), `preferred_contact_language *` (`English` / `Español`).
- **Заметная формулировка:** `Direct Purchase Only — Full Payment Required at Time of Sale.` отображается непосредственно внутри модального окна формы.
- **Серверный UseBasin Proxy и защита от дублей:** отправка выполняется исключительно на сервере через `UseBasinService`, endpoint `usebasin.com` скрыт от браузера, идемпотентность обеспечивается по `submission_id` (UUID v4) и `Cache::lock`, а поле `vin` полностью исключено из `payload` лидов в [ContactLeadService.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Services/Lead/ContactLeadService.php#L35-L44) и [VehicleLeadService.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Services/Lead/VehicleLeadService.php#L37-L43).

---

## Раздел C. Meta Pixel и CAPI

### 1. Сверка с эталоном Selective Wheels (после 15.11.2026) и документом Лео v2.0
1. **Browser-side Advanced Matching (`fbq('init', pixelId, matchingData)`):**
   - В [metaTracking.js](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Services/metaTracking.js#L46-L48) некорректный вызов `window.fbq('set', 'userData', matchingData)` заменён на поддерживаемый Meta вызов `window.fbq('init', window.__msAutoMetaPixelId, matchingData)` непосредственно перед `window.fbq('track', 'Lead', ...)`.
   - При первичной загрузке [metaPixel.js](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Services/metaPixel.js#L36) вызывает `window.fbq('init', pixelId)` с пустым `userData`. В официальном скрипте `fbevents.js` повторный вызов `fbq('init', pixelId, matchingData)` с непустым объектом `matchingData` (`em`, `ph` с префиксом страны `1`, `fn`, `ln`, `external_id`) штатно загружает плагин `identity` и привязывает данные клиента к последующему событию `Lead` без ошибки `DUPLICATE_PIXEL_ID`.
2. **Сохранение рекламной атрибуции (`fbclid` → `_fbc` и `utm_*`) при первом визите:**
   - В [privacyConsent.js](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Services/privacyConsent.js#L48-L98) функция `capturePendingAttribution()` перехватывает `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` и `fbclid` при первом входе на лендинг и удерживает их в памяти / `sessionStorage` (`ms_auto_pending_attribution`), **не создавая никаких маркетинговых cookies до согласия пользователя**.
   - Даже если пользователь перейдёт на другую страницу сайта до нажатия «Accept All», [CookieConsentBanner.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/CookieConsentBanner.vue#L103) передаёт сохранённый `attribution` в `POST /privacy/consent`, после чего [PrivacyConsentController.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Http/Controllers/PrivacyConsentController.php#L49) и `CaptureMarketingAttribution` выставляют first-party cookies `_fbc` (до 90 дней, `HttpOnly=false` для чтения браузерным Pixel) и `utm_*` (до 30 дней, `HttpOnly=true`).
   - При нажатии «Reject Optional», отзыве согласия или активном сигнале `Sec-GPC: 1` / `navigator.globalPrivacyControl === true` временная атрибуция и все маркетинговые cookies немедленно очищаются.
3. **События, `capi.php` и дедупликация (`event_id`):**
   - **Browser Pixel Events:** `PageView`, `ViewContent` (на VDP с `content_ids: [stock_number]`, `content_type: 'product'`, `currency: 'USD'` и `value` только при наличии реальной цены `> 0`), `Search` (восстановлен в [Inventory/Index.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Inventory/Index.vue#L94)), `Call` (при клике по `tel:` с `eventID`), `Lead` (после подтверждённой серверной отправки формы с `eventID = submission_id`).
   - **Server CAPI (`/capi.php` → `CapiLeadController` + `MetaCapiService`):**
     - Принимает `POST /capi.php` (с защитой CSRF, throttling и лимитом тела 4 KB в Nginx / 4096 байт в контроллере).
     - Проверяет владение подтверждённым лидом (`owner_hash`), согласие на момент события (`marketing_consent_at_event`) и текущее согласие.
     - Хеширует `em`, `ph` (нормализованный в формат США `1XXXXXXXXXX`), `fn`, `ln`, `external_id` алгоритмом SHA-256, передаёт `client_ip_address`, `client_user_agent`, `fbp`, `fbc`, `event_source_url` и общий `event_id` для 100% дедупликации Browser Pixel + Server CAPI.
4. **Поведение без ключей и активация после получения ключей:**
   - При пустых `META_PIXEL_ID` / `META_CAPI_ACCESS_TOKEN` и `META_PIXEL_ENABLED=false` / `META_CAPI_ENABLED=false` фронтенд не загружает `fbevents.js`, а `MetaCapiService` возвращает безопасный no-op без ошибок и без потери лидов в БД/UseBasin.
   - Для полной активации на production после получения ключей достаточно прописать в production `.env`:
     ```dotenv
     META_PIXEL_ENABLED=true
     META_PIXEL_ID=<pixel_id>
     META_CAPI_ENABLED=true
     META_CAPI_ACCESS_TOKEN=<capi_access_token>
     META_CAPI_TEST_EVENT_CODE=
     ```
     и выполнить `php8.3 artisan config:cache && php8.3 artisan app:integrations:check`. Никаких изменений кода не потребуется.

---

## Раздел D. FastCGI и HTTP 502

### 1. Результаты проверки production-сервера (`98.159.100.47`) и конфигурации деплоя
В ходе read-only проверки production VPS (`./deploy check` и инспекции `/etc/nginx/sites-available/msautosales-ne.com`, `/var/log/nginx/error.log`, `/var/log/nginx/access.log`):
- **FastCGI буферы уже активны на production и зафиксированы в [deployment/remote.sh](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/deployment/remote.sh#L161-L165):**
  ```nginx
  fastcgi_buffer_size 16k;
  fastcgi_buffers 8 16k;
  fastcgi_busy_buffers_size 32k;
  ```
- **Анализ логов Nginx на production:**
  - `upstream sent too big header while reading response header from upstream`: **0 случаев**.
  - Ответы `HTTP 502 / 504 / 414 / 431`: **0 случаев**.
- **Стресс-проверка длинных рекламных URL и заголовков cookies:**
  - Проверены запросы с длинными параметрами `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` (до 255 символов каждый) и `fbclid`: сервер стабильно возвращает **HTTP 200**.
  - В [CaptureMarketingAttribution.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Http/Middleware/CaptureMarketingAttribution.php) и [PrivacyConsentController.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Http/Controllers/PrivacyConsentController.php) значения каждого UTM-параметра и `fbclid` жёстко ограничены `255` символами (`mb_substr(..., 0, 255)`), а `fbclid` валидируется регулярным выражением `/^[A-Za-z0-9_-]{1,255}$/`.
  - При переименовании cookie согласия в `ms_auto_privacy_preferences` контроллер автоматически удаляет (`Cookie::forget('msm_privacy_preferences')`) старую cookie, предотвращая накопление дублирующихся cookies в заголовках `Set-Cookie` и `Cookie`.

---

## Раздел E. Inventory

1. **Вывод из публикации синтетического автомобиля `2025 Toyota Camry #MS0001`:**
   - Создана идемпотентная неразрушающая миграция [2026_11_28_000001_unpublish_synthetic_launch_camry.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/database/migrations/2026_11_28_000001_unpublish_synthetic_launch_camry.php), которая переводит запись со `stock_number = 'MS0001'` / `slug = '2025-toyota-camry-ms0001'` в состояние `is_active = false`, `is_featured = false`, `status = 'draft'`.
   - Миграция выполнена локально (`php artisan migrate --force`), а при будущем production-деплое (`./deploy update`) автоматически снимет синтетический автомобиль с публикации без ручного удаления таблиц или риска для реальных данных.
   - В [MsAutoLaunchInventorySeeder.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/database/seeders/MsAutoLaunchInventorySeeder.php#L17-L19), [VehicleSeeder.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/database/seeders/VehicleSeeder.php#L18-L20) и [DatabaseSeeder.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/database/seeders/DatabaseSeeder.php#L15-L17) добавлена жёсткая блокировка запуска в окружении `production` (`RuntimeException`), при этом фикстура сохранена для `testing` (`MsAutoLaunchInventorySeederTest`).
2. **Оформление Empty State (Главная и `/inventory`):**
   - На главной странице ([Home.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Home.vue#L241-L260)) и на странице каталога ([Inventory/Index.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/Inventory/Index.vue#L430-L470)) при отсутствии опубликованных автомобилей отображается аккуратный блок `Inventory Update in Progress` с кнопкой открытия `ContactModal` (`Ask About Availability` / `Ask our team`) **и** прямой кнопкой звонка дилеру (`Call +1 308-633-1271`), без пустых рамок или битых карточек.
3. **Нормализация поиска по Stock Number с символом `#`:**
   - В [InventoryController.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Http/Controllers/InventoryController.php#L66-L81) поисковый фильтр `q` нормализует ведущий символ `#` и пробелы (`ltrim($rawTerm, "# \t\n\r\0\x0B")`), благодаря чему запросы `#MS0001`, `MS0001`, `ms0001`, `#ms0001`, `  #ms0001  ` и URL-encoded `%23MS0001` одинаково находят автомобиль по любому stock number.
4. **Техническая готовность к будущему импорту реальных автомобилей:**
   - В [ImportRealVehicleInventoryCommand.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Console/Commands/ImportRealVehicleInventoryCommand.php#L109-L137) и [VehicleImportService.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/app/Services/VehicleImportService.php#L195-L196) формат генерируемого stock number установлен в `MS0001..MS9999` (отображается в UI с префиксом `#`), а поле `vin` при импорте принудительно устанавливается в `null`.
   - Из [config/inventory.php](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/config/inventory.php) удалены все старые цены и disclosures от чужого проекта MSM Auto.

---

## Раздел F. Визуальные исправления

1. **Новый логотип `M S Auto Sales` (`MS` вместо `M5`):**
   - Переработан векторный глиф буквы **`S`** внутри щита: вместо прямоугольной верхней полки и вертикального левого штриха (похожих на цифру `5`) построена классическая симметричная кривая Безье буквы **`S`** с плавными верхним и нижним изгибами и диагональной спинкой.
   - Обновлены все векторные и растровые файлы бренда:
     - [ms-auto-logo.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo.svg) и [ms-auto-logo.webp](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo.webp) (`640×136` @ 2x Retina)
     - [ms-auto-logo-light.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo-light.svg) и [ms-auto-logo-light.webp](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo-light.webp) (`640×136` @ 2x Retina)
     - [ms-auto-logo-dark.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo-dark.svg) и [ms-auto-logo-dark.webp](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-logo-dark.webp)
     - [ms-auto-mark.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-mark.svg) и [ms-auto-mark.webp](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-mark.webp) (`288×256` @ 4x Retina)
     - [ms-auto-compact.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-compact.svg) и [ms-auto-compact.webp](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/images/brand/ms-auto-compact.webp)
     - [favicon.svg](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/favicon.svg), [favicon.ico](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/favicon.ico), [favicon-16x16.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/favicon-16x16.png), [favicon-32x32.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/favicon-32x32.png), [favicon-192x192.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/favicon-192x192.png), [apple-touch-icon.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/apple-touch-icon.png), [android-chrome-192x192.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/android-chrome-192x192.png), [android-chrome-512x512.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/public/android-chrome-512x512.png).
2. **Кнопка закрытия Lightbox и пропорции галереи ([app.css](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/css/app.css#L2010-L2168)):**
   - Кнопка `.gallery-lightbox .icon-close` получила размер `44×44px`, белый символ `#ffffff` (`rgb(255, 255, 255)`), контрастную рамку `rgba(255, 255, 255, 0.32)`, подложку `rgba(255, 255, 255, 0.12)` и состояния `:hover` / `:focus-visible` (`background: var(--color-brand)`, `outline: 2px solid #ffffff`).
   - Основная сцена галереи `.gallery-stage` переведена на `aspect-ratio: 16 / 9` с `object-fit: cover`, что устраняет тёмно-синие полосы letterbox сверху и снизу.
3. **Мобильное меню на `320px`, `360px`, `390px`, `430px` ([app.css](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/css/app.css#L598-L654)):**
   - Блок `.mobile-quick-actions` использует `grid-template-columns: repeat(2, minmax(0, 1fr))` на экранах `≥360px` и `grid-template-columns: 1fr` на узких экранах `≤359px` (`320px`). Обе кнопки полностью помещаются внутри панели без выхода за правую границу (`clipped: false` на `430px`, `390px`, `360px`, `320px`).
4. **Иконка `chevron-down` и breadcrumbs:**
   - В [Icon.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Components/Icon.vue#L32-L34) добавлен SVG-контур `chevron-down` для переключателя `More Info`.
   - На страницах [About.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/About.vue#L52) и [OurTeam.vue](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/resources/js/Pages/OurTeam.vue#L45-L46) заданы лаконичные хлебные крошки (`Home / Our Story` и `Home / Our Team`) и точный `image-alt` (`2023 Honda Civic Sport sedan on an open western highway`).
5. **Скриншоты верификации после исправлений:**
   - [remediated-home-desktop.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-home-desktop.png)
   - [remediated-inventory-empty-desktop.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-inventory-empty-desktop.png)
   - [remediated-home-mobile-390.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-home-mobile-390.png)
   - [remediated-mobile-menu-390.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-mobile-menu-390.png)
   - [remediated-mobile-menu-320.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-mobile-menu-320.png)
   - [remediated-lightbox-close.png](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/artifacts/audit-2026-11-28/remediated-lightbox-close.png)

---

## Раздел G. Тесты

Все проверки и тестовые наборы выполнены локально и завершились со статусом **PASS**:

| Проверка / Команда | Результат | Детали |
| --- | --- | --- |
| `./vendor/bin/pint --dirty --test` | **PASS** | 0 замечаний стиля во всех изменённых и добавленных PHP-файлах |
| `php artisan test` | **PASS (84 теста, 1 009 assertions)** | Включая тесты всех 24 значений `ContactLeadSource` + автосканер всех `.vue` шаблонов, нормализацию поиска `#stock_number`, миграцию cookies согласия и сохранение `attribution`, блокировку сидеров в `production` и избирательность миграции снятия `#MS0001` (реальные авто не затрагиваются) |
| `npm test` | **PASS (11 тестов, 0 ошибок)** | Включая тесты deferred Advanced Matching через `fbq('init', pixelId, matchingData)`, маски телефона США (`formatUsPhoneValue` / `formatUsPhoneInput`), нормализации `normalizeContactLeadSource` и сохранения первой рекламной атрибуции при навигации до согласия |
| `npm run build` | **PASS (2.95s)** | Сборка Vite (`manifest.json`, CSS/JS бандлы и локальные шрифты `woff2`) без предупреждений и без мёртвых чанков `Finance`/`TradeIn` |
| `bash -n deploy && bash -n deployment/remote.sh` | **PASS** | Синтаксис bash-скриптов деплоя валиден |
| Playwright Multi-Viewport Audit (10 маршрутов × 6 разрешений = 60 проверок) | **PASS** | Все страницы отвечают HTTP 200; `overflowX: false` на `1440px`, `768px`, `430px`, `390px`, `360px`, `320px`; `consoleErrors: 0`, `pageErrors: 0`, `brokenImages: 0` |
| Lighthouse Desktop & Mobile Audit (`/` и `/inventory`) | **PASS** | **Home Desktop:** Perf **100**, A11y **100**, BP **100**, SEO **100** (`LCP 0.7s`, `CLS 0`). **Home Mobile:** Perf **92** (было 63), A11y **100**, BP **100**, SEO **100** (`LCP 2.8s` вместо 5.4s, `CLS 0`). **Inventory Desktop:** Perf **100**, A11y **100**, BP **100**, SEO **100** (`LCP 0.4s`). **Inventory Mobile:** Perf **99**, A11y **100**, BP **100**, SEO **100** (`LCP 1.7s`). |

### Сравнение показателей Lighthouse (до и после ремедиации)

| Страница и режим | Performance (До → После) | Accessibility | Best Practices | SEO | FCP | LCP (До → После) | TBT | CLS |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **Home (`/`) — Desktop** | 95 → **100** | **100** | **100** | **100** | `0.5 s` | `1.3 s` → **`0.7 s`** | `10 ms` | `0` |
| **Home (`/`) — Mobile** | 63 → **92** | **100** | **100** | **100** | `1.8 s` | `5.4 s` → **`2.8 s`** | `160 ms` | `0` |
| **Inventory (`/inventory`) — Desktop** | — → **100** | **100** | **100** | **100** | `0.4 s` | — → **`0.4 s`** | `0 ms` | `0` |
| **Inventory (`/inventory`) — Mobile** | — → **99** | **100** | **100** | **100** | `1.7 s` | — → **`1.7 s`** | `90 ms` | `0` |

### Преддеплойная верификация (12 контрольных пунктов)

| # | Контрольный пункт | Статус | Подтверждение |
| --- | --- | --- | --- |
| **1** | Проверка `git diff` и отсутствие случайных изменений | **PASS** | Откачены все случайные форматирования нетронутых файлов; в diff присутствуют исключительно целевые исправления. |
| **2** | Закрепление FastCGI buffers `16k / 8×16k / 32k` в `deployment/remote.sh` | **PASS** | Проверено автоматическим тестом идемпотентности Python-обновлятора `configure_nginx()`: буферы `16k / 8 16k / 32k` и `/capi.php` гарантированно сохраняются при каждом запуске `./deploy`. |
| **3** | Стресс-тест длинных `utm_*` (5×250 символов) и `fbclid` (200 символов) + навигация до Cookie Consent | **PASS** | В Playwright подтверждены HTTP 200 на входе и на `POST /privacy/consent` (отсутствие HTTP 502) и 100% сохранение всех 5 `utm_*` и `_fbc` даже после смены URL до клика `Accept All`. |
| **4** | Корректность Advanced Matching, отсутствие повторных `PageView` и дублирования `Lead` | **PASS** | При согласии выполняется ровно 1 `fbq('init', id)` и 1 `PageView`; при отправке лида выполняется 1 deferred `fbq('init', id, matchingData)` (`ph: '13085550100'`, `em`, `fn`, `external_id`), 0 вызовов `fbq('set', 'userData')`, 1 браузерный `Lead` и 1 `POST /capi.php` с общим `event_id`. |
| **5** | Соответствие временного хранения атрибуции до consent требованиям приватности | **PASS** | До клика `Accept All` в браузере **0** маркетинговых cookies (`_fbp`, `_fbc`, `utm_*` отсутствуют), `window.fbq === undefined`, запросы к Meta не выполняются; временный буфер хранится только во вкладке (`sessionStorage`) и немедленно стирается при `Reject Optional`, отзыве согласия или `Sec-GPC: 1` / `navigator.globalPrivacyControl === true`. |
| **6** | Безопасность миграции снятия тестовой Camry для реальных автомобилей | **PASS** | Миграция `2026_11_28_000001_unpublish_synthetic_launch_camry.php` использует строгое `AND`-условие (`slug = '2025-toyota-camry-ms0001'`, `stock_number = 'MS0001'`, `name = '2025 Toyota Camry'`, `price_on_request = true`, `price IS NULL`, `mileage IS NULL`). Проверено тестом `MsAutoLaunchInventorySeederTest`: реальные авто в той же таблице остаются опубликованными (`is_active = true`). |
| **7** | Ограничения production seeders не блокируют последующий импорт реального Inventory | **PASS** | Команды `inventory:rebuild`, `inventory:prepare-images`, `app:vehicles:import-real-inventory`, сервис `VehicleImportService` и Filament Admin не используют демо-сидеры и работают в `production` без ограничений. |
| **8** | Повторный замер Lighthouse Desktop & Mobile | **PASS** | Home Desktop **100**, Home Mobile **92** (было 63), Inventory Desktop **100**, Inventory Mobile **99**; Accessibility / Best Practices / SEO — **100 / 100 / 100** на всех режимах. |
| **9** | Проверка всех 30 пунктов `AUTOSHOP_CHECKLIST.md` и обновление отчёта | **PASS** | Все 30 пунктов актуализированы в Разделе H. |
| **10** | Безопасность `cleanup_retired_public_assets()` для shared storage и реальных фото | **PASS** | Функция удаляет только явно перечисленные устаревшие пути шаблона и **не затрагивает** `storage/`, `public/storage`, `public/images/ms-auto/`, `public/images/team/`, `public/images/brand/ms-auto-*` или новые папки в `public/images/vehicles/`. |
| **11** | Отсутствие секретов и посторонних файлов в Git | **PASS** | Папка `/artifacts` добавлена в `.gitignore`; сканирование всех отслеживаемых файлов и отчётов подтвердило 0 секретных токенов/ключей. |
| **12** | Повторный запуск всех тестов и production build | **PASS** | `pint --dirty --test` PASS, `php artisan test` PASS (84 теста, 1 009 assertions), `npm test` PASS (11 тестов), `npm run build` PASS (2.95s), `bash -n deploy && bash -n deployment/remote.sh` PASS. |

---

## Раздел H. AutoShop Checklist

Актуализированный статус всех 30 пунктов [AUTOSHOP_CHECKLIST.md](file:///home/zaur/Documents/Project/AutoProjects/msautosales-ne.com/AUTOSHOP_CHECKLIST.md) после выполнения ремедиации:

| # | Пункт `AUTOSHOP_CHECKLIST.md` | Статус после ремедиации | Комментарий |
| --- | --- | --- | --- |
| **1.1** | Реквизиты компании, домен, телефон, адрес, Google Maps, цены/фото, рекламные ключи, очистка от чужого бренда | **PASS** *(данные дилера подтверждены владельцем)* / **BLOCKED** *(ожидание авто и Meta-ключей)* | Чужой брендинг (`msm_*`, `Cars For Less`, `Delmar`, `.py`-скрипт, чужие папки авто) полностью удалён. Реквизиты компании проверены владельцем проекта вручную (`Dealer data verified manually by project owner`). |
| **1.2** | Статус проекта и примечания в Google Sheet | **PASS** *(подтверждено владельцем проекта)* | Данные Google Sheet проверены и ведутся владельцем проекта вручную. |
| **1.3** | Хранение актуальных исходников, возможность восстановления и деплоя | **PASS** | Исходники, миграции и скрипты деплоя (`deploy`, `deployment/remote.sh`) полностью готовы к деплою одной командой. |
| **2.1** | US dealership UX: information-first, conversion-focused, mobile-first | **PASS** | Все точки входа в формы, поиск по `#stock`, мобильное меню, lightbox и Empty State исправлены; 0 горизонтальных переполнений на 320px–1440px. |
| **2.2** | Оригинальный качественный адаптивный дизайн и качественный логотип | **PASS** | Спроектирован и внедрён новый логотип `MS` (без сходства с `M5`), исправлены все визуальные дефекты на desktop/tablet/mobile. |
| **2.3** | Обязательные разделы: Home, Inventory, Vehicle Details, Our Team (8 профилей), Contact, Warranty, Guarantee, Legal; рабочая навигация | **PASS** | Все публичные маршруты возвращают HTTP 200, хлебные крошки, мобильное меню и все CTA-кнопки работают без ошибок. |
| **2.4** | Часы работы `Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed` | **PASS** | Отображаются единообразно в Header, Footer, Mobile Menu, Hero, LocationSection, `/contact` и JSON-LD `AutoDealer`. |
| **2.5** | `90-day / 3,000-mile limited warranty` и `72 hours / 250 miles guarantee` | **PASS** | Отражены корректно и без лишних юридических обещаний на всех страницах и в `config/buyer_information.php`. |
| **2.6** | Отсутствие Financing; формулировка `Direct Purchase Only — Full Payment Required at Time of Sale.` | **PASS** | `/finance` возвращает HTTP 410; мёртвые файлы `Finance*` и упоминания `financing`/`credit approval` из юрстраниц удалены; дисклеймер заметно присутствует в формах и на страницах. |
| **2.7** | Отсутствие отдельной страницы/формы Trade-In | **PASS** | `/trade-in` возвращает HTTP 410; мёртвые файлы `TradeIn*` и упоминания `appraisal` удалены. |
| **2.8** | Отсутствие шаблонных текстов, упоминаний AI/fictional и чужих названий | **PASS** | Все следы `msm_*`, `Illustrative`, неверных alt-текстов и упоминаний лизинга/кредитов устранены. |
| **2.9** | Реалистичные маркетинговые изображения и 8 портретов Our Team в формате WebP | **PASS** | Все изображения оптимизированы в формате WebP; синтетический Camry с несогласованными рендерами выведен из публикации. |
| **3.1** | Импорт реальных автомобилей дилера, цены из `Our Price`, пробег из таблицы | **BLOCKED — Awaiting Dealer Inventory** | Программная часть каталога и импорта (`MS0001..`, `vin => null`) полностью готова; ожидается предоставление реальных автомобилей и цен от заказчика. |
| **3.2** | Собственный stock number дилера с префиксом `#` и рабочий поиск | **PASS** | Формат `#MSxxxx` настроен во всех компонентах и сервисах импорта; поиск в `/inventory` находит номера как с `#`, так и без `#`. |
| **3.3** | Отсутствие VIN, Carfax, сведений об авариях и неподтверждённого пробега | **PASS** | VIN отсутствует в шаблонах, Inertia-пропах, JSON-LD, импорте и исключён из `payload` лидов; фильтрация `PublicVehicleCopy` активна; чужие фотоархивы удалены. |
| **3.4** | Скрытие длинного описания за `More Info / Extend Info` | **PASS** | Блок `<details class="vehicle-more-info">` с рабочей иконкой `chevron-down` функционирует штатно. |
| **3.5** | Работающая галерея, карточка авто, pop-up форма и отсутствие тяжёлых видео | **PASS** | Lightbox с контрастной кнопкой `×` (`44×44px`), пропорции `16:9`, pop-up форма и удаление видео `1406-147169807.mp4` подтверждены. |
| **4.1** | Открытие Contact и Vehicle Inquiry в pop-up | **PASS** | Все кнопки открывают модальное окно `ContactModal`. |
| **4.2** | Серверный UseBasin proxy без раскрытия endpoint в публичном коде | **PASS** | Все 24 источника `source` проходят валидацию и доставляют лид через серверный `UseBasinService`; в публичном коде URL `usebasin.com` отсутствует. |
| **4.3** | Обязательный `Preferred contact language` (`English` / `Español`) | **PASS** | Поле обязательно на клиенте и сервере, сохраняется в БД и передаётся в UseBasin. |
| **4.4** | Обязательный Email и американская маска телефона `+1 (XXX) XXX-XXXX` | **PASS** | Подтверждено на всех формах, в PHPUnit и unit-тестах маски `usPhone.js`. |
| **4.5** | Кликабельные ссылки `tel:` и учёт звонков как конверсий (`Call`) | **PASS** *(код готов; отправка в Meta активируется после внесения ключей)* | Все ссылки `tel:+13086331271` кликабельны и вызывают `trackPhoneLead(source)` с уникальным `eventID`. |
| **5.1** | Архитектура Meta Pixel + серверный CAPI (`capi.php`) по эталону Selective Wheels и документу Лео | **PASS** *(код готов; ожидаются `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN`)* | Исправлен deferred Advanced Matching (`fbq('init', pixelId, matchingData)`), `capi.php` защищён и протестирован. |
| **5.2** | События форм/звонков, `fbc`/`fbp`, данные клиента и дедупликация `event_id` | **PASS** | Сохранение `fbclid` → `_fbc` и `utm_*` при первом визите и навигации до согласия работает и покрыто тестами; browser/server `Lead` используют единый `event_id`. |
| **5.3** | Сохранение атрибуции после рекламного перехода и отсутствие HTTP 502 | **PASS** | Первая атрибуция сохраняется в `sessionStorage` до клика в баннере и записывается в cookies при согласии; лимиты длины (255 символов) и FastCGI buffers (16k / 8×16k / 32k) исключают HTTP 502. |
| **5.4** | Полная сверка с исправленной реализацией Selective Wheels после 15.11.2026 | **PASS** | Все исправления Selective Wheels (`attribution`, `fbq('init', id, matchingData)`, `trackSearch`, FastCGI buffers, `/capi.php`) синхронизированы и улучшены. |
| **6.1** | Комплексная проверка всех страниц, меню, форм и адаптивности на desktop/tablet/mobile | **PASS** | Проверено в Playwright на 6 разрешениях (`1440px`, `768px`, `430px`, `390px`, `360px`, `320px`) — 0 ошибок и 0 переполнений. |
| **6.2** | Техническая готовность сервера, сборки, скриптов деплоя и Nginx оптимизаций | **PASS** | В `deployment/remote.sh` добавлены `http2`, `gzip_types`, `Cache-Control`, security headers и автоочистка старых файлов `public/images/`. |
| **6.3** | Финальная очистка от запрещённых сведений, шаблонных фраз, чужого бренда и ошибок трекинга | **PASS** | Выполнено в полном объёме. |
| **6.4** | Финальный статус проекта для заказчика | **PASS** | Сформирован ниже в Разделе I. |

---

## Раздел I. Итоговое решение

### **Development Complete — Awaiting Inventory and Advertising Credentials**

Вся программная разработка, исправление ошибок форм (P0), синхронизация архитектуры Meta Pixel / Conversions API и рекламной атрибуции с эталоном Selective Wheels (P0), защита от переполнения заголовков FastCGI / HTTP 502 (P0), вывод из публикации синтетического автомобиля и подготовка Empty State / поиска по `#stock_number` (P1), редизайн логотипа `MS` (P1), очистка репозитория от чужого брендинга (P1), устранение визуальных дефектов мобильного меню и лайтбокса (P1), а также оптимизация производительности и конфигурации Nginx (P2) **полностью завершены и подтверждены автотестами (84 PHPUnit + 11 Node unit-тестов + 60 браузерных проверок Playwright)**.

Для перевода production-сайта в полноценный боевой режим после получения материалов от заказчика потребуется только:
1. Выполнить git commit / push и запустить штатный деплой `./deploy update` (который автоматически применит миграцию снятия синтетического `#MS0001`, очистит старые файлы в `public/images/` и обновит конфигурацию Nginx с `http2`, `gzip_types` и кэшированием статики).
2. После предоставления заказчиком `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN` прописать их в production `.env` (`META_PIXEL_ENABLED=true`, `META_CAPI_ENABLED=true`) и выполнить `php8.3 artisan config:cache && php8.3 artisan app:integrations:check`.
3. После предоставления заказчиком подтверждённых автомобилей, цен (`Our Price`) и фотографий импортировать их штатной командой `php8.3 artisan inventory:rebuild` (или `app:vehicles:import-real-inventory`).
