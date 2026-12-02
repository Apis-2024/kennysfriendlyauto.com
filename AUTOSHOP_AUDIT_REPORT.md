# AUTOSHOP — FULL COMPLIANCE AUDIT REPORT

**Проект:** M S Auto Sales (`https://msautosales-ne.com/`)  
**Дата аудита:** 28 ноября 2026  
**Проверенный коммит (локально и production):** `c7f6d3bcbc1f891a9b5fd3e0564a817b78874936` (`master`, `2026-11-28 02:33:28 +0400`)  
**Характер задачи:** Исключительно аналитический аудит. Исходный код, база данных, конфигурация, Google Sheets и production-среда не изменялись; commit, push, deploy и отправка фиктивных заявок в production не выполнялись.

---

## Содержание

1. [Источники и ограничения проверки](#1-источники-и-ограничения-проверки)
2. [Матрица соответствия `AUTOSHOP_CHECKLIST.md` (все 30 пунктов)](#2-матрица-соответствия-autoshop_checklistmd)
3. [Детальный разбор всех `FAIL` и `PARTIAL`](#3-детальный-разбор-всех-fail-и-partial)
4. [Проверка сайта, дизайна, логотипа, маркетинговых изображений и WebP](#4-проверка-сайта-дизайна-логотипа-маркетинговых-изображений-и-webp)
5. [Аудит Inventory (production, Google Sheet feed, локальные архивы)](#5-аудит-inventory-production-google-sheet-feed-локальные-архивы)
6. [Аудит форм и конверсий](#6-аудит-форм-и-конверсий)
7. [Технический аудит Meta Pixel, CAPI и сверка с Selective Wheels (после 15.11.2026)](#7-технический-аудит-meta-pixel-capi-и-сверка-с-selective-wheels-после-15112026)
8. [Технический аудит (DNS, HTTPS, SEO, Lighthouse, Build, Тесты, Local vs Production)](#8-технический-аудит-dns-https-seo-lighthouse-build-тесты-local-vs-production)
9. [Скриншоты визуальных нарушений и доказательства проверок](#9-скриншоты-визуальных-нарушений-и-доказательства-проверок)
10. [Итоговая сводка и решение GO / NO-GO](#10-итоговая-сводка-и-решение-go--no-go)

---

## 1. Источники и ограничения проверки

| Источник | Статус доступа | Примечание |
| --- | --- | --- |
| `AUTOSHOP_CHECKLIST.md` | Прочитан полностью (30 пунктов в 6 разделах) | Локальный файл репозитория (`lines 1–50`). |
| Локальный репозиторий `/home/zaur/Documents/Project/AutoProjects/msautosales-ne.com` | Проверен полностью | Ветка `master` совпадает с `origin/master` @ `c7f6d3b`, рабочее дерево чистое. |
| Production-версия `https://msautosales-ne.com/` | Проверена полностью (HTTP/TLS/DNS/Playwright/Lighthouse) | Проверены все 11 публичных страниц на 1440px, 768px, 390px и 320px без отправки фиктивных лидов. |
| Google Sheet — **Feed M S Auto Sales** (`1TNSRiXmWqtOizffBjCm7fja-pocVRJcvg3C0HsmhSrY`) | Доступен публично (экспорт CSV/XLSX) | Содержит 18 автомобилей (`Sheet1`: 13 из Txt Charlie + 5 из All Tesla Diplomat). |
| Google Doc — **Документ Лео Meta Pixel / CAPI v2.0** (`1sWTvct6-DwGewp9Te25gz1JkHd8ICHXc`) | Доступен публично (экспорт TXT) | Сверена архитектура Pixel/CAPI/deduplication; секреты и чужие идентификаторы в отчёт не вынесены. |
| Эталонный репозиторий `../selectivewheelspa.com` (фиксы после 15.11.2026) | Проверен полностью | Коммиты `4ce76ed`, `9124b9b`, `2ea9d9b` и `docs/audits/selective-server-changes-2026-11-15.md`. |
| Google Sheet — **Таблица проектов DEVs** (`1TagP_nD2nfvbUCBmFq7y71u6NOFeHpTg0lIkTHozBu4`) | **НЕДОСТУПЕН (HTTP 302 → Google Sign-In)** | Требует авторизации Google; реквизиты/ключи/Notes и статус обновлений в основной таблице проверить напрямую невозможно. |
| Внешний эталон `dealoneautosales.com` | **НЕДОСТУПЕН** (таймаут соединения) | Точное визуальное сравнение с живым эталоном не заявляется. |
| Production `.env`, SSH/VPS и PostgreSQL БД | Нет прямого SSH-доступа (внешний аудит + локальный код) | Проверка production `.env`, фактической доставки UseBasin/email и резервного копирования БД на VPS не проводилась напрямую (выводы по production Meta сделаны по реальным публичным Inertia-пропам и сетевому поведению). |

---

## 2. Матрица соответствия `AUTOSHOP_CHECKLIST.md`

| # | Пункт чеклиста (строка в `AUTOSHOP_CHECKLIST.md`) | Статус | Краткий итог проверки |
| --- | --- | --- | --- |
| **1.1** | Проверить реквизиты, домен, телефон, адрес, Maps, feed, фото, цены, ключи, Notes; убрать чужой бренд и `LLC` (`L6`) | **FAIL** | Утечка чужого бренда `msm_*` на `/cookie-policy`, в webroot доступны HTTP 200 логотип `Cars For Less`, `msm-auto-logo.svg`, `health_diet_exercises_parser.py`, 13 чужих папок авто; `LLC` по всему сайту; Meta-ключи на prod не настроены; основная Sheet закрыта логином. |
| **1.2** | Обновлять статус/примечания в Google Sheet; при отсутствии телефона ставить `PHONE-NUMBER` (`L7`) | **BLOCKED** | Основная таблица проектов требует Google Sign-In (HTTP 302); аудит read-only. На сайте указан `+1 308-633-1271` (требует сверки со статусом в основной таблице). |
| **1.3** | Хранить актуальные исходники и возможность восстановления; развёртывание разработчиком (`L8`) | **PARTIAL** | Git-репозиторий синхронизирован с `origin/master` (`c7f6d3b`), скрипты `deploy`/`deployment/remote.sh` есть, фронт и статика задеплоены. Процедура резервного копирования и восстановления production БД/`.env` на VPS не подтверждена. |
| **2.1** | US dealership UX: information-first, conversion-focused, mobile-first (`L11`) | **PARTIAL** | Структура главной/каталога/VDP практичная, но: блокирующий `inert`-модал согласия закрывает весь первый экран; поиск `#MS0001` возвращает 0; обрезка мобильного меню на 390px; невидимая кнопка закрытия lightbox; Mobile Lighthouse Performance = 63 (LCP 5.4s); в каталоге 1 авто без цены/пробега. |
| **2.2** | Ориентироваться на структуру `dealoneautosales.com`; оригинальный, качественный адаптивный дизайн (`L12`) | **PARTIAL** | 0 horizontal overflow на самих страницах (1440/768/390/320px), но: логотип в щите читается как **`M5`** вместо **`MS`**; обрезана кнопка в мобильном меню 390px; невидима `×` в lightbox; пустая иконка у `More Info`; длинные H1 в breadcrumbs `/about` и `/our-team`. `dealoneautosales.com` недоступен. |
| **2.3** | Обязательные разделы: Home, Inventory, Vehicle Details, Our Team (≥8 профилей), Contact, Warranty, Guarantee, policy; рабочие header/footer/навигация (`L13`) | **PARTIAL** | Все 11 публичных страниц отвечают HTTP 200, в Our Team 8 уникальных профилей, все 14 проверенных ссылок отвечают 200. Но в мобильном меню на 390px кнопка `Send Inquiry` выходит за правый край экрана (`right: 399.3px`), в `/about` и `/our-team` сломаны breadcrumbs, а 8 CTA-кнопок на страницах ломают отправку формы (422). |
| **2.4** | Часы работы `Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed` в хедере, футере, Contact и structured data (`L14`) | **PASS** | Подтверждено на production: header topbar, mobile menu, hero card, footer, `LocationSection`, `/contact`, VDP и JSON-LD `AutoDealer` (`Monday–Friday`, `09:00–17:00`). |
| **2.5** | Условия `90-day / 3,000-mile limited warranty` и `72 hours / 250 miles guarantee` без лишних обещаний (`L15`) | **PASS** | Подтверждено на `/warranty`, `/guarantee`, Home, About, Our Team, VDP, Footer и в `config/buyer_information.php`. Формулировки строго привязаны к квалифицирующимся авто и письменным условиям. |
| **2.6** | Не делать Financing; формулировка `Direct Purchase Only — Full Payment Required at Time of Sale.` заметно в формах (`L16`) | **PARTIAL** | `/finance` отдаёт HTTP 410 и исключён из Vite build; формулировка заметно показана в topbar, формах и на страницах. Но на `/privacy-policy` и `/terms` остались упоминания `consumer financing or leasing`, `financing commitment`, `credit approval`, а в `public/images/sections/` доступны HTTP 200 `financing*.webp`. |
| **2.7** | Trade-in не выделять и не делать отдельную страницу (`L17`) | **PASS** | `/trade-in` отдаёт HTTP 410 и исключён из Vite build; ни одной ссылки, секции или формы Trade-In на публичных страницах нет (неиспользуемые исходники/картинки отмечены в замечаниях по очистке). |
| **2.8** | Удалить шаблонные тексты, упоминания AI/fictional/статусы/черновые юркомментарии; адаптация к дилеру (`L18`) | **FAIL** | В `alt` фото Camry на production оставлено слово `Illustrative`; карточка `#MS0001` — заглушка, противоречащая тексту `"real listing photos"` / `"Verified Vehicle Data"`; на `/cookie-policy` чужие `msm_privacy_preferences` и `msm_auto_cookie_consent`; на `/our-team` alt баннера называет Honda Civic автомобилем `2023 BMW 330i`; в юрстраницах следы financing/appraisal. |
| **2.9** | Натуральные изображения без очевидных AI-артефактов; Our Team генерировать максимально реалистично (`L19`) | **PARTIAL** | Все 8 портретов Our Team (WebP 640×800) реалистичны. Новые изображения действительно в формате WebP. Маркетинговые авто выглядят убедительно, но есть мелкие AI-огрехи (`GT` вместо `5.0` на крыле Mustang, `GRRND CHEROKEE` на Jeep, смазанная надпись Silverado). **Критично:** 3 фото Camry в каталоге — несогласованные AI-рендеры разных поколений (2025 vs 2018–2024) и разных цветов (синий снаружи, серебристый проём двери внутри). |
| **3.1** | Импортировать машины из актуального feed; цены из `Our Price`, mileage из таблицы дилера (`L22`) | **FAIL** | Ни одна из 18 машин из Google Sheet feed не импортирована. В самой таблице обе колонки `Our Price` пусты. На production опубликован 1 синтетический placeholder `2025 Toyota Camry #MS0001` (`Price on request`, пробег `-`), отсутствующий в таблице. В самой таблице также есть противоречия (Model X ведёт на Model 3, разные ORIG/Our VIN и др.). |
| **3.2** | Собственный stock number дилера в формате с `#` (`L23`) | **PARTIAL** | На `#MS0001` формат с `#` отображается корректно (Home, Inventory, VDP). Но: (1) реальный каталог не загружен; (2) поиск по `#MS0001` с символом `#` возвращает 0 результатов; (3) в локальном `database/database-seed.sqlite` остаются чужие `SRC-001..SRC-016`. |
| **3.3** | Не показывать VIN, Carfax, аварии; пробег только из таблицы дилера; нет фото с читаемым VIN/неподтверждённым пробегом (`L24`) | **PARTIAL** | На опубликованных страницах, в Inertia JSON, JSON-LD и 3 фото Camry нет VIN, Carfax, аварий и выдуманного пробега. Но: (1) слишком широкий regex в `PublicVehicleCopy.php:11` вырезает абзацы со словом `mileage`, из-за чего скрылся дисклеймер `"Images are illustrative."`; (2) `VehicleLeadService.php:42` всё ещё кладёт `vin` в payload лида; (3) на prod в `/images/vehicles/` открыты 13 папок фото чужих авто; (4) реальные фото дилера ещё не загружены и не проверены. |
| **3.4** | Длинное описание скрывать за `More Info / Extend Info`; корректные характеристики без слипшихся полей (`L25`) | **PARTIAL** | `<details class="vehicle-more-info">` с кнопкой `More Info` присутствует, изначально свёрнуто и раскрывается по клику; поля не слипшиеся. Но `<Icon name="chevron-down" />` рендерится пустым `<svg>`, а из-за `PublicVehicleCopy` внутри осталась одна короткая строка; на реальных длинных описаниях дилера проверка невозможна. |
| **3.5** | Проверить галерею, карточку авто, работающую pop-up форму; не загружать тяжёлые видео (`L26`) | **PARTIAL** | Миниатюры, стрелки, lightbox и pop-up inquiry открываются. Но кнопка закрытия `×` в lightbox невидима (`#0a1322` на `#0a1322`), фото Camry не соответствуют друг другу и модели 2025 года, на основном фото галереи тёмные полосы letterbox, а в `public/images/banner/1406-147169807.mp4` на prod лежит видео 6.57 MB (HTTP 200). |
| **4.1** | Contact и Vehicle Inquiry открываются в pop-up, а не скроллят страницу (`L29`) | **PASS** | Подтверждено в Playwright на production: все кнопки Contact и Vehicle Inquiry открывают `ContactModal` (`[role="dialog"]`), inline-формы на `/contact` нет. |
| **4.2** | Отправка через назначенный UseBasin endpoint через серверный proxy (без раскрытия URL); проверить фактическую доставку (`L30`) | **FAIL** | Серверный proxy (`UseBasinService`) реализован, URL `usebasin.com` в публичном HTML/JS/Inertia отсутствует. **Но (P0):** 8 из 12 кнопок открытия `ContactModal` передают невалидный `source` и падают на серверной валидации с **HTTP 422**. Локально `USEBASIN_FORM_ENDPOINT` отсутствует; фактическая доставка в production UseBasin не подтверждена. |
| **4.3** | Обязательный `Preferred contact language` (`English` / `Español`), сохранять и передавать в UseBasin (`L31`) | **PASS** | Подтверждено в UI (`ContactModal.vue:109–117`), серверной валидации (`LeadRequest.php:31`), сохранении (`ContactLeadService.php:36`, `VehicleLeadService.php:38`), передаче в UseBasin (`LeadSubmissionService.php:66`) и PHPUnit-тестах. Оба языка работают равноправно. |
| **4.4** | Email обязателен; US формат и маска телефона; проверить валидацию и отправку на мобильном (`L32`) | **PARTIAL** | В `ContactModal.vue` и `LeadRequest.php` Email обязателен, маска `+1 (555) 123-4567` ограничивает ввод 10 цифрами (`30863312719999` → `+1 (308) 633-1271`), сервер нормализует к 10 цифрам. Но: (1) 8 кнопок (включая главный Hero на mobile) падают с HTTP 422 из-за `source`; (2) в неиспользуемом `VehicleInquiryModal.vue:22` осталась подпись `Email (optional)` при `required`; (3) живая отправка в production не выполнялась. |
| **4.5** | Кнопки Call кликабельны и учитываются как lead/conversion action (`L33`) | **FAIL** | Ссылки `tel:+13086331271` кликабельны, но на production **Meta Pixel отключён** (`meta_pixel_enabled: false`, `meta_pixel_id: ""`), поэтому при клике на Call **никакое событие конверсии/трекинга не отправляется**. |
| **5.1** | Подключить Meta Pixel + серверный CAPI, включая рабочий `capi.php`, по эталону и документу Лео (`L36`) | **FAIL** | На production Meta Pixel и CAPI **выключены / не настроены** (`meta_pixel_id: ""`, `meta_pixel_enabled: false`, `fbevents.js` не грузится). Кроме того, в коде `metaTracking.js:47` вызов `fbq('set', 'userData', ...)` **не работает вне Shopify** (проверено по официальному `fbevents.js`). |
| **5.2** | События форм/звонков, `fbc`/`fbp`, данные клиента, согласованность browser/server и дедупликация (`event_id`) (`L37`) | **FAIL** | На production Pixel выключен; `CookieConsentBanner.vue:99` **не передаёт `attribution` (`fbclid`, `utm_*`)** в `/privacy/consent`, из-за чего `_fbc` и UTM теряются у всех новых рекламных визитов; browser Advanced Matching не работает из-за `fbq('set', 'userData', ...)`; `trackSearch` удалён из `Inventory/Index.vue`. (Серверная дедупликация `event_id` и SHA-256 хеширование в коде реализованы.) |
| **5.3** | Проверить события и атрибуцию после рекламного перехода (в т.ч. mobile); отсутствие 502/ошибок заголовков и cookie (`L38`) | **FAIL** | Отсутствие **502** при длинных 255-символьных UTM + `fbclid` подтверждено на production (HTTP 200). Но при первом рекламном переходе (desktop и mobile) `_fbc` и `utm_*` **теряются** после клика `Accept All`, Meta Pixel не инициализируется (`hasFbqAfterAccept: false`), а cookie/localStorage носят чужое имя `msm_*`. |
| **5.4** | Сверить рекламную конфигурацию с исправленной версией Selective Wheels после 15.11 (`L39`) | **FAIL** | По сравнению с `../selectivewheelspa.com` (`4ce76ed`/`9124b9b`) выявлены 3 критические регрессии: потеря `attribution` в `CookieConsentBanner.vue:99` (есть на строке 100 в Selective), нерабочий `fbq('set', 'userData', ...)` вместо `fbq('init', id, matchingData)` в `metaTracking.js:47`, и выключенный Meta на production. (FastCGI buffers 16k/8×16k/32k перенесены корректно.) |
| **6.1** | Проверить все страницы, ссылки, Google Maps, меню, формы, галереи, цены, stock numbers, тексты на desktop/tablet/mobile (`L42`) | **FAIL** | Проверка выполнена в полном объёме; выявлены P0/P1 нарушения: 8 сломанных кнопок форм (422), отсутствие реального каталога/цен/пробега, несогласованные AI-фото Camry, обрезка мобильного меню 390px, невидимый `×` lightbox, сломанный поиск `#MS0001`, логотип `M5`, отсутствие embedded Google Map, утечка `msm_*` на `/cookie-policy`. |
| **6.2** | Проверить ключи, DNS, HTTPS, сервер, деплой, работу приложения и восстановление из исходников (`L43`) | **FAIL** | DNS (`98.159.100.47`), HTTPS/TLS 1.3, 301-редиректы, `c7f6d3b` на prod, тесты (81/81 + 8/8) и build работают. Но Meta-ключи на prod не настроены, локально нет UseBasin endpoint, Nginx отдаёт HTTP/1.1 без gzip/кэша/security headers, в `public/` задеплоены чужие файлы и `.py`-скрипт, восстановление prod БД не проверено. |
| **6.3** | Финальный аудит на запрещённые сведения, шаблонные фразы, чужой бренд и ошибки рекламы (`L44`) | **FAIL** | Обнаружены чужой бренд (`msm_*`, `Cars For Less`, `Delmar`, 13 папок чужих авто, `LLC`), шаблонные/несоответствующие фразы (`Illustrative`, `financing/leasing`, BMW alt на Civic), и критические ошибки рекламы (выключенный Pixel, потеря `fbclid`/UTM, нерабочий `fbq('set', 'userData')`). |
| **6.4** | Обновить Google Sheet (статус/блокеры/деплой) и сообщить Лео о результате (`L45`) | **BLOCKED** | Основная Google Sheet закрыта авторизацией Google; задача исключительно аналитическая без внесения изменений и коммуникации с заказчиком. |

---

## 3. Детальный разбор всех `FAIL` и `PARTIAL`

Ниже перечислены все выявленные проблемы по всем пунктам `FAIL` и `PARTIAL` с указанием всех 7 обязательных атрибутов.

### [ISSUE-01] 8 из 12 кнопок контактной формы ломают отправку на сервере (HTTP 422 по полю `source`) — **P0**
*(Затрагивает чеклист: 4.2, 4.4, 2.3, 6.1)*

1. **Описание проблемы:** После редизайна в коммите `c7f6d3b` восемь кнопок открытия `ContactModal` на ключевых страницах передают значения `source`, отсутствующие в белом списке серверной валидации `StoreContactLeadRequest`. Любая попытка пользователя отправить заявку из этих точек гарантированно отклоняется сервером с HTTP 422 (`The selected source is invalid.`).
2. **URL страницы:** `https://msautosales-ne.com/` (Hero «Contact Us», Story «Schedule a visit», FAQ «Ask a Question», `LocationSection`, `FinalCta`), `https://msautosales-ne.com/inventory` (Empty state, `FinalCta`), `https://msautosales-ne.com/our-team` («Message Our Team», `FinalCta`), `https://msautosales-ne.com/about` (`LocationSection`, `FinalCta`), `https://msautosales-ne.com/warranty` (`FinalCta`), `https://msautosales-ne.com/guarantee` (`FinalCta`).
3. **Путь к файлу и номер строки:**
   - `app/Http/Requests/Lead/StoreContactLeadRequest.php:38` (белый список `in:hero,header,inventory_card,vehicle_detail,vehicle_sticky,mobile_sticky,footer,contact,home_final,mobile_menu,home_vehicle,inventory_empty`)
   - `resources/js/Pages/Home.vue:110` (`source: 'home_hero'`)
   - `resources/js/Pages/Home.vue:246` (`source: 'home_empty_inventory'`)
   - `resources/js/Pages/Home.vue:373` (`source: 'home_story'`)
   - `resources/js/Pages/Home.vue:389` (`source: 'home_faq'`)
   - `resources/js/Pages/Inventory/Index.vue:450` (`source: 'inventory'`)
   - `resources/js/Pages/OurTeam.vue:68` (`source: 'our_team'`)
   - `resources/js/Components/FinalCta.vue:33` (`source: 'cta_band'`)
   - `resources/js/Components/LocationSection.vue:45` (`source: 'location'`)
4. **Фактическое поведение:** При клике, например, на кнопку «Contact Us» в главном Hero на `/` браузер отправляет `POST /contact` с `"source":"home_hero"` (подтверждено перехватом Playwright). Валидатор `StoreContactLeadRequest::rules()` отклоняет все 8 указанных значений с ошибкой `The selected source is invalid.` (подтверждено изолированным тестом PHP-валидатора); лид не сохраняется в БД и не уходит в UseBasin.
5. **Ожидаемое поведение:** Каждая кнопка вызова контактной формы на сайте должна передавать допустимый `source`, успешно проходить серверную валидацию и доставлять лид в БД, UseBasin, email-уведомление и Meta CAPI.
6. **Рекомендуемое исправление:** Синхронизировать список разрешённых значений `source` в `StoreContactLeadRequest.php:38` со всеми источниками во фронтенде (или нормализовать вызовы `openContactModal` к единому словарю) и добавить Feature-тест, автоматически проверяющий все значения `source`, встречающиеся в `resources/js/`.
7. **Приоритет:** **P0**

---

### [ISSUE-02] Meta Pixel и CAPI отключены / не настроены на production — **P0**
*(Затрагивает чеклист: 1.1, 4.5, 5.1, 5.2, 5.3, 5.4, 6.2, 6.3)*

1. **Описание проблемы:** На действующем production-сайте `META_PIXEL_ID` пуст и `META_PIXEL_ENABLED` равен `false`. Скрипт `fbevents.js` не загружается даже после нажатия `Accept All`, ни одно событие (`PageView`, `ViewContent`, `Call`, `Lead`) не отправляется.
2. **URL страницы:** Все публичные страницы `https://msautosales-ne.com/*`.
3. **Путь к файлу и номер строки:**
   - `config/services.php:48-59`
   - `app/Http/Middleware/HandleInertiaRequests.php:78-81`
   - `resources/js/Services/metaPixel.js:5-8`
   - Production `.env` (на VPS)
4. **Фактическое поведение:** В живом Inertia-пакете на `https://msautosales-ne.com/` возвращается `"tracking": { "meta_pixel_id": "", "meta_pixel_enabled": false }`. В Playwright после `Accept All`: `hasFbqAfterAccept: false`, сетевые запросы на `connect.facebook.net` отсутствуют. Клики по `tel:+13086331271` не создают события `Call`.
5. **Ожидаемое поведение:** На production настроены валидный `META_PIXEL_ID`, `META_PIXEL_ENABLED=true`, `META_CAPI_ENABLED=true`, серверный `META_CAPI_ACCESS_TOKEN`, пустой `META_CAPI_TEST_EVENT_CODE`; после маркетингового согласия загружается `fbevents.js` и работают события `PageView`, `ViewContent`, `Call`, `Lead` (browser + CAPI с общим `event_id`).
6. **Рекомендуемое исправление:** Получить у заказчика актуальные `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN` для M S Auto Sales, внести их в production `.env`, включить флаги `META_PIXEL_ENABLED=true` и `META_CAPI_ENABLED=true`, прогнать `php artisan config:cache` и `php artisan app:integrations:check`, затем проверить события в Meta Events Manager (Test Events на staging/временно, после чего очистить `META_CAPI_TEST_EVENT_CODE`).
7. **Приоритет:** **P0**

---

### [ISSUE-03] Полная потеря рекламной атрибуции (`fbclid` → `_fbc` и `utm_*`) при первом заходе — **P0**
*(Затрагивает чеклист: 5.2, 5.3, 5.4, 6.3)*

1. **Описание проблемы:** В отличие от исправленного эталона `selectivewheelspa.com`, компонент `CookieConsentBanner.vue` не передаёт объект `attribution` (`fbclid`, `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`) в `POST /privacy/consent`. Поскольку при первом заходе с рекламы cookies ещё не могут быть выставлены сервером до согласия, после клика «Accept All» все параметры рекламного перехода безвозвратно теряются.
2. **URL страницы:** Любая посадочная страница при первом рекламном переходе, например `https://msautosales-ne.com/?fbclid=...&utm_source=facebook&utm_medium=paid_social&utm_campaign=...` (desktop и mobile).
3. **Путь к файлу и номер строки:**
   - `resources/js/Components/CookieConsentBanner.vue:88-100` (отправляется только `JSON.stringify(choice)`)
   - Для сравнения — эталон `../selectivewheelspa.com/resources/js/Components/CookieConsentBanner.vue:90,100` (передаёт `{ ...choice, attribution: ... }` и учитывает клиентский GPC; также `L38` имеет `watch(tracking, ...)`).
   - Серверная часть `app/Http/Controllers/PrivacyConsentController.php:20-21,47-49` уже ожидает `attribution` и готова его сохранить!
4. **Фактическое поведение:** Подтверждено live в Playwright (desktop и mobile): при переходе по URL с `fbclid` и всеми 5 `utm_*` и нажатии «Accept All» отправляется тело `{"analytics":true,"marketing":true}`. В cookies после согласия появляются только `XSRF-TOKEN`, `m-s-auto-sales-llc-session` и `msm_privacy_preferences` — **`_fbc` и все 5 `utm_*` отсутствуют**.
5. **Ожидаемое поведение:** При нажатии «Accept All» (или сохранении marketing=true) фронтенд должен извлекать `fbclid` и `utm_*` из URL (а в идеале также сохранять в `sessionStorage` на случай SPA-навигации до клика) и отправлять их в `attribution` на `/privacy/consent`, чтобы сервер сразу выставил `_fbc` и `utm_*` cookies.
6. **Рекомендуемое исправление:** Перенести логику формирования `attribution`, клиентскую проверку `navigator.globalPrivacyControl` и `watch(tracking, ...)` из `selectivewheelspa.com/resources/js/Components/CookieConsentBanner.vue:38,90,100,107-110` в `msautosales-ne.com/resources/js/Components/CookieConsentBanner.vue`, плюс добавить браузерный/Feature тест на сохранение `_fbc` и `utm_*` после первого рекламного перехода и согласия.
7. **Приоритет:** **P0**

---

### [ISSUE-04] Browser Advanced Matching сломан: `fbq('set', 'userData', ...)` игнорируется `fbevents.js` вне Shopify — **P0**
*(Затрагивает чеклист: 5.1, 5.2, 5.4, 6.3)*

1. **Описание проблемы:** В `metaTracking.js` для передачи данных клиента (`em`, `ph`, `fn`, `ln`, `external_id`) в браузерный Pixel перед событием `Lead` используется `window.fbq('set', 'userData', matchingData)` вместо `fbq('init', pixelId, matchingData)` (как в Selective Wheels и документе Лео v2.0). Прямая проверка официального скрипта `https://connect.facebook.net/en_US/fbevents.js` показала, что ветка `case "userData":` выполняет привязку **только если пиксель зарегистрирован в `ShopifyAppIntegratedPixel`** (`ce && de ? $(...) : Ue("pixel_id", ie.id, "set", l)`). На обычном Laravel-сайте этот вызов не применяет Advanced Matching и лишь порождает предупреждение.
2. **URL страницы:** Все страницы с отправкой `ContactModal` (`/` , `/contact`, `/inventory/{slug}` и др.).
3. **Путь к файлу и номер строки:**
   - `resources/js/Services/metaTracking.js:46-48`
   - `tests/Frontend/metaTracking.test.js:197-199` (мокает `window.fbq`, поэтому не ловит поведение реального `fbevents.js`)
4. **Фактическое поведение:** При реальном `fbevents.js` вызов `fbq('set', 'userData', matchingData)` попадает в ветку `else` (`Ue("pixel_id", ie.id, "set", l)`) из-за `ShopifyAppIntegratedPixel === false`, и данные `em`/`ph`/`fn`/`ln`/`external_id` не прикрепляются к браузерному событию `Lead`.
5. **Ожидаемое поведение:** Browser-side Advanced Matching должен реально передавать нормализованные `em`, `ph`, `fn`, `ln`, `external_id` в Meta Pixel перед `Lead`, повышая Event Match Quality (EMQ) в Events Manager, как указано в документе Лео (раздел 5.2) и эталоне Selective Wheels.
6. **Рекомендуемое исправление:** Использовать подтверждённый Meta способ передачи Manual Advanced Matching (как в Selective Wheels: `fbq('init', pixelId, matchingData)` перед `Lead`, либо протестировать в реальном Meta Pixel Helper + Events Manager отсутствие дублирования событий при обновлении matching data), обновить `metaTracking.test.js`.
7. **Приоритет:** **P0**

---

### [ISSUE-05] В production отсутствует реальный инвентарь дилера; опубликован 1 синтетический placeholder с несогласованными AI-фото и скрытым дисклеймером — **P0**
*(Затрагивает чеклист: 2.8, 2.9, 3.1, 3.2, 3.3, 3.4, 3.5, 6.1)*

1. **Описание проблемы:** На production вместо реальных автомобилей из Google Sheet feed (`1TNSRiXmWqtOizffBjCm7fja-pocVRJcvg3C0HsmhSrY`, 18 авто) опубликован единственный синтетический автомобиль `2025 Toyota Camry (#MS0001)` из `MsAutoLaunchInventorySeeder.php` без цены (`Price on request`) и без пробега (`-`). При этом:
   - Все 3 фотографии (`01.webp`, `02.webp`, `03.webp`) — AI-рендеры, **противоречащие друг другу и модельному году**:
     - `01.webp` (перед): синяя 2025 Camry (XV80) с многоспицевыми дисками;
     - `02.webp` (зад): синяя **2018–2024 Camry (XV70, предыдущее поколение)** с другими 5-лучевыми дисками;
     - `03.webp` (салон): интерьер **2018–2024 Camry (XV70)** от автомобиля **серебристого/серого цвета** (чётко виден серый проём двери справа) на другой парковке!
   - Второй абзац из сидера (`"...confirm availability, mileage, equipment, condition, price... Images are illustrative."`) **полностью вырезан** на production фильтром `PublicVehicleCopy::clean()` из-за слова `mileage` в regex! В итоге посетитель видит обещания `"Compare real listing photos"` (Home) и `"Verified Vehicle Data"` (VDP), но не видит дисклеймера `"Images are illustrative."` (слово `Illustrative` осталось лишь в `alt` фото 2 и 3).
   - В самом Google Sheet feed у всех 18 авто пуста колонка **`Our Price`**, а также обнаружены существенные противоречия в данных машин (см. [Раздел 5](#5-аудит-inventory-production-google-sheet-feed-локальные-архивы)).
2. **URL страницы:** `https://msautosales-ne.com/`, `https://msautosales-ne.com/inventory`, `https://msautosales-ne.com/inventory/2025-toyota-camry-ms0001`.
3. **Путь к файлу и номер строки:**
   - `database/seeders/MsAutoLaunchInventorySeeder.php:27-72`
   - `app/Support/PublicVehicleCopy.php:9-24` (строка 11: regex блокирует само слово `mileage`)
   - `public/images/vehicles/2025-toyota-camry-ms0001/large/01.webp`, `02.webp`, `03.webp`
   - `resources/js/Pages/Home.vue:102` (`"Compare real listing photos"`)
   - `resources/js/Pages/Inventory/Show.vue:212` (`"Verified Vehicle Data"`)
4. **Фактическое поведение:** В каталоге 1 искусственная карточка без цены/пробега с AI-фото разных поколений и цветов, без видимого предупреждения об иллюстративности. Ни один из 18 автомобилей таблицы дилера не опубликован.
5. **Ожидаемое поведение:** В каталоге опубликованы реальные подтверждённые автомобили дилера с ценами из `Our Price`, пробегом из таблицы дилера, собственными `#`-stock numbers и проверенными реальными фотографиями (без читаемого VIN/неподтверждённого пробега и с честным отражением состояния).
6. **Рекомендуемое исправление:** Получить от Лео/дилера заполненные `Our Price`, подтверждённый список авто (разрешив противоречия по Model X/Model 3 и VIN/цветам в таблице) и реальные фото; удалить синтетическую заглушку `#MS0001`; скорректировать regex в `PublicVehicleCopy.php:11`, чтобы он вырезал фактические значения пробега/VIN/Carfax/аварий, а не безобидные служебные фразы со словом `mileage`.
7. **Приоритет:** **P0**

---

### [ISSUE-06] Утечка чужого брендинга и посторонних файлов на production (в т.ч. `msm_*`, `Cars For Less`, `.py`-скрипт, 13 папок чужих машин) — **P1**
*(Затрагивает чеклист: 1.1, 2.8, 3.3, 3.5, 6.2, 6.3)*

1. **Описание проблемы:** На публичных страницах и в публичном webroot production-сайта сохранились названия, логотипы, фото и файлы других дилеров, а также неотносящийся к сайту Python-скрипт.
2. **URL страницы:**
   - `https://msautosales-ne.com/cookie-policy` (видимый текст)
   - `https://msautosales-ne.com/images/logo.png` (HTTP 200, 354 KB — логотип **«CARS FOR LESS — SALES & SERVICE»**)
   - `https://msautosales-ne.com/images/brand/msm-auto-logo.svg` (HTTP 200 — логотип MSM Auto)
   - `https://msautosales-ne.com/images/sections/health_diet_exercises_parser.py` (HTTP 200, 44.9 KB — посторонний Python-скрипт!)
   - `https://msautosales-ne.com/images/sections/about-delmar-hero.webp`, `financing-options-hero.webp`, `value-your-trade-hero.webp` (HTTP 200)
   - `https://msautosales-ne.com/images/owners/bruce-detroy.webp` (HTTP 200)
   - `https://msautosales-ne.com/images/banner/1406-147169807.mp4` (HTTP 200, 6.57 MB)
   - `https://msautosales-ne.com/images/vehicles/2025-porsche-panamera-turbo-e-hybrid/large/001.webp` и ещё 12 папок чужих авто (HTTP 200)
3. **Путь к файлу и номер строки:**
   - `resources/js/Pages/CookiePolicy.vue:23` (`msm_privacy_preferences`, `msm_auto_cookie_consent`)
   - `app/Support/PrivacyConsent.php:12` (`COOKIE = 'msm_privacy_preferences'`)
   - `resources/js/Services/privacyConsent.js:1` (`CONSENT_KEY = 'msm_auto_cookie_consent'`)
   - `resources/js/Services/metaPixel.js:12,18,39` и `resources/js/Services/metaTracking.js:46` (`window.__msmMetaPixelId`)
   - `resources/js/Layouts/SiteLayout.vue:15` и `resources/js/Components/CookieConsentBanner.vue:61` (`msm-consent-legal-close`)
   - `public/images/logo.png`, `public/images/brand/msm-auto-*.svg`, `public/images/sections/health_diet_exercises_parser.py`, `public/images/sections/*delmar*`, `public/images/sections/*msm*`, `public/images/sections/*financing*`, `public/images/owners/*`, `public/images/banner/*`, `public/images/vehicles/*` (13 папок кроме Camry)
4. **Фактическое поведение:** На странице `/cookie-policy` пользователь прямо читает про cookie `msm_privacy_preferences` и LocalStorage `msm_auto_cookie_consent`. В `public/` по прямым URL отдаются логотипы `Cars For Less` и `MSM Auto`, скрипт `health_diet_exercises_parser.py`, видео 6.57 MB и тысячи фото чужих люксовых машин.
5. **Ожидаемое поведение:** Ни одного следа чужих дилеров, посторонних скриптов, тяжёлых видео и старых фотоархивов в публичном интерфейсе и webroot.
6. **Рекомендуемое исправление:** Переименовать cookie/localStorage/JS-ключи с `msm_*` на `ms_auto_*` (с обновлением `CookiePolicy.vue` и обратной миграцией забывания старых ключей), полностью удалить неиспользуемые файлы и папки чужих дилеров из `public/images/` и `database/database-seed.sqlite`.
7. **Приоритет:** **P1**

---

### [ISSUE-07] Суффикс `LLC` сохранён во всех публичных заголовках, модале, футере, юрстраницах и JSON-LD — **P1**
*(Затрагивает чеклист: 1.1, 6.3)*

1. **Описание проблемы:** Чеклист (п. 1.1) требует: *«убрать `LLC`, если Лео требует публичное короткое имя»*. В `config/site.php` определены `name = 'M S Auto Sales LLC'` и `short_name = 'M S Auto Sales'`, причём `site.name` с `LLC` используется почти во всех публичных заголовках и текстах.
2. **URL страницы:** Все 11 публичных страниц `https://msautosales-ne.com/*`.
3. **Путь к файлу и номер строки:**
   - `config/site.php:6` (`'name' => env('SITE_NAME', 'M S Auto Sales LLC')`)
   - `resources/views/app.blade.php:13,17,21,24`
   - `resources/js/Components/SeoHead.vue:40`
   - `resources/js/Components/CookieConsentBanner.vue:158,162` (`M S AUTO SALES LLC · PRIVACY CHOICES`)
   - `resources/js/Layouts/SiteLayout.vue:159,277,278,319`
   - `resources/js/Pages/Home.vue:64` и `resources/js/Pages/Inventory/Show.vue:114` (JSON-LD)
   - `resources/js/Pages/About.vue:65`, `PrivacyPolicy.vue:24-34`, `CookiePolicy.vue:21-27`, `Terms.vue:25-36`
   - `public/site.webmanifest:1` и session cookie `m-s-auto-sales-llc-session`
4. **Фактическое поведение:** `M S Auto Sales LLC` выводится в `<title>` каждой страницы, первом модальном окне `Your Privacy Matters`, описании и копирайте футера, на странице About, в JSON-LD и `site.webmanifest`.
5. **Ожидаемое поведение:** Если для публичного бренда утверждено короткое имя `M S Auto Sales` (как уже сделано на логотипе, в хедере и части копирайта), `LLC` должно быть убрано из публичных UI/SEO-поверхностей (или оставлено строго в юридических реквизитах, если это отдельно согласовано с Лео).
6. **Рекомендуемое исправление:** Уточнить требование в основной Google Sheet / у Лео и, при подтверждении короткого имени, перевести `SeoHead`, `app.blade.php`, `CookieConsentBanner`, `SiteLayout`, `About`, `site.webmanifest` и `SITE_NAME`/`APP_NAME` на `M S Auto Sales`.
7. **Приоритет:** **P1**

---

### [ISSUE-08] Качество нового логотипа: монограмма внутри щита читается как `M5` вместо `MS` — **P1**
*(Затрагивает чеклист: 2.2, спецтребование аудита «Качество нового логотипа»)*

1. **Описание проблемы:** В новом логотипе красная литера `S` внутри тёмно-синего щита отрисована с плоской горизонтальной верхней перекладиной, прямым вертикальным левым штрихом и скруглённым только нижним правым сегментом — визуально это точная геометрия цифры **`5`**, из-за чего марка читается как **`M5`** (ассоциация с BMW M5), а не **`MS`**. Дополнительно подпись `SCOTTSBLUFF · NEBRASKA` в хедере (при высоте логотипа 44px) рендерится высотой ~6px и теряет чёткость.
2. **URL страницы:** Все публичные страницы `https://msautosales-ne.com/*` (header, footer, `PageBanner`, мобильное меню, favicon).
3. **Путь к файлу и номер строки:**
   - `public/images/brand/ms-auto-logo.svg:25` (SVG-path буквы `S` с прямой верхней полкой и левой вертикалью)
   - `public/images/brand/ms-auto-logo.webp`, `ms-auto-logo-light.webp`, `ms-auto-mark.webp`, `ms-auto-compact.webp`, `public/favicon.svg`
   - `resources/js/Components/BrandLogo.vue:19-32`
4. **Фактическое поведение:** На desktop, tablet, mobile и в бейдже `PageBanner` монограмма воспринимается как `M5`. При просмотре `ms-auto-mark.webp` (144×128) заметно лёгкое сглаживание/размытие диагональных граней щита по сравнению с SVG.
5. **Ожидаемое поведение:** Чётко читаемая монограмма **`MS`** с узнаваемыми верхним и нижним изгибами буквы `S`, разборчивая подпись города на стандартной высоте хедера, чёткий рендеринг на Retina-экранах.
6. **Рекомендуемое исправление:** Перерисовать глиф `S` (округлённые верхний и нижний изгибы либо чёткая типографическая `S` из шрифта `Barlow Condensed`), увеличить кегль/вес подзаголовка `SCOTTSBLUFF · NEBRASKA` (или скрывать подзаголовок в компактном варианте) и перегенерировать `.svg` / `.webp` (в 3x разрешении) и favicons.
7. **Приоритет:** **P1**

---

### [ISSUE-09] Невидимая кнопка закрытия `×` в полноэкранном Lightbox галереи — **P1**
*(Затрагивает чеклист: 2.1, 2.2, 3.5, 6.1)*

1. **Описание проблемы:** В полноэкранной галерее (`<dialog class="gallery-lightbox">`) кнопка закрытия `.icon-close` наследует цвет текста `#0a1322` (`--color-ink-deep`), который полностью совпадает с фоном самого lightbox `#0a1322`. Символ `×` абсолютно не виден (контраст 1:1), видна лишь пустая рамка квадрата.
2. **URL страницы:** `https://msautosales-ne.com/inventory/2025-toyota-camry-ms0001` (любая VDP при открытии полноэкранного фото).
3. **Путь к файлу и номер строки:**
   - `resources/css/app.css:2069-2081` (`.gallery-lightbox { background: var(--color-ink-deep); }`)
   - `resources/css/app.css:3688-3698` (`.icon-close { color: var(--color-ink-deep); }`)
   - `resources/js/Components/VehicleGallery.vue:107`
4. **Фактическое поведение:** Измерено через `getComputedStyle` в Playwright: `dlgBg: "rgb(10, 19, 34)"`, `btnColor: "rgb(10, 19, 34)"`, `btnBg: "rgba(0, 0, 0, 0)"`. Визуально в правом верхнем углу lightbox пустой тёмный квадрат (см. скриншот `vehicle-lightbox-invisible-close.png`).
5. **Ожидаемое поведение:** Белый высококонтрастный символ `×` (`#ffffff`) на тёмном фоне lightbox с чёткой границей и hover-эффектом.
6. **Рекомендуемое исправление:** Добавить в `resources/css/app.css` правило `.gallery-lightbox .icon-close { color: #ffffff; border-color: rgb(255 255 255 / 0.35); background: rgb(255 255 255 / 0.08); }`.
7. **Приоритет:** **P1**

---

### [ISSUE-10] Переполнение и обрезка кнопки `Send Inquiry` в мобильном меню (390px и 320px) — **P1**
*(Затрагивает чеклист: 2.1, 2.2, 2.3, 6.1)*

1. **Описание проблемы:** Внутри открытого мобильного меню (`#mobile-navigation`) блок `.mobile-quick-actions` раскладывает две кнопки с `white-space: nowrap` в две колонки (`1fr 1fr`), из-за чего их суммарная минимальная ширина превышает ширину экрана 390px и правая кнопка «Send Inquiry» обрезается правым краем экрана.
2. **URL страницы:** Все публичные страницы `https://msautosales-ne.com/*` при открытии меню на mobile (390px, 320px).
3. **Путь к файлу и номер строки:**
   - `resources/css/app.css:607-611` (`.mobile-quick-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }`)
   - `resources/js/Layouts/SiteLayout.vue:216-219`
4. **Фактическое поведение:** Подтверждено замерами Playwright на 390×844: `panelOverflowX: true`, кнопка `Browse Inventory` (`width: 199.66px`), кнопка `Send Inquiry` (`left: 233.66px`, `right: 399.30px > 390px` — вылезает на 9.3px за пределы экрана; см. скриншот `mobile-menu-overflow-390px.png`). На 320px обрезка ещё сильнее.
5. **Ожидаемое поведение:** Обе кнопки полностью помещаются внутри мобильной панели без горизонтального переполнения на 320px и 390px.
6. **Рекомендуемое исправление:** Задать `grid-template-columns: repeat(2, minmax(0, 1fr))` с уменьшенным горизонтальным padding (или `grid-template-columns: 1fr` на экранах `< 420px`) и `white-space: normal` / компактным текстом.
7. **Приоритет:** **P1**

---

### [ISSUE-11] Поиск по Stock Number с префиксом `#` (`#MS0001`) возвращает 0 результатов — **P1**
*(Затрагивает чеклист: 2.1, 3.2, 6.1)*

1. **Описание проблемы:** Поля поиска на Главной (`e.g. Camry or #MS0001`) и в Inventory (`Make, model, or #MS...`) прямо предлагают вводить stock number с префиксом `#`. Однако в БД `stock_number` хранится без `#` (`MS0001`), а `InventoryController` ищет точное вхождение подстроки без удаления ведущего `#`.
2. **URL страницы:** `https://msautosales-ne.com/inventory?q=%23MS0001`, а также Quick Search на `https://msautosales-ne.com/`.
3. **Путь к файлу и номер строки:**
   - `app/Http/Controllers/InventoryController.php:66-72`
   - `resources/js/Pages/Home.vue:187`
   - `resources/js/Pages/Inventory/Index.vue:216`
4. **Фактическое поведение:** Запрос `/inventory?q=MS0001` возвращает 1 авто, а запрос `/inventory?q=%23MS0001` (как показано в placeholder) возвращает **0 автомобилей** («No exact match found»; см. скриншот `inventory-hash-stock-search-0-results.png`).
5. **Ожидаемое поведение:** Поиск как по `MS0001`, так и по `#MS0001` должен находить соответствующий автомобиль.
6. **Рекомендуемое исправление:** В `InventoryController.php:68-70` дополнительно сопоставлять `stock_number` с нормализованным значением `ltrim($filters['q'], '#')`.
7. **Приоритет:** **P1**

---

### [ISSUE-12] Низкая мобильная производительность Lighthouse (63/100) и отсутствие HTTP/2, gzip/brotli, кэширования статики и security headers в Nginx — **P1**
*(Затрагивает чеклист: 2.1, 6.2)*

1. **Описание проблемы:** На production Nginx обслуживает сайт по `HTTP/1.1` (без `http2`), отдаёт CSS (89 KB) и JS (186 KB) **без сжатия** (`Content-Encoding` отсутствует), не выставляет `Cache-Control` / `Expires` на хэшированные `/build/assets/*` и `/images/*`, и не добавляет базовые security headers (`Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`). В совокупности с клиентским рендерингом Inertia это просаживает Mobile Performance до **63/100** (LCP 5.4s, Speed Index 9.4s).
2. **URL страницы:** `https://msautosales-ne.com/` и все статические ресурсы `/build/assets/*`, `/images/*`.
3. **Путь к файлу и номер строки:**
   - `deployment/remote.sh:178-210` (Nginx vhost template — нет `http2`, `gzip`, `location /build/assets`, `Cache-Control`, security headers)
   - Серверный конфиг `/etc/nginx/sites-available/msautosales-ne.com`
4. **Фактическое поведение:** `curl -I --http2 -H "Accept-Encoding: gzip, br" https://msautosales-ne.com/build/assets/app-CwonKQqn.css` возвращает `HTTP/1.1 200 OK`, `Content-Length: 88941`, без `Content-Encoding` и без `Cache-Control`. Lighthouse Mobile: Performance **63**, FCP 3.2s, LCP **5.4s**, Speed Index **9.4s**.
5. **Ожидаемое поведение:** HTTP/2 (TLS), включённый `gzip` (экономия >70% на CSS/JS: 90.5 KB → 16.3 KB, 186.6 KB → 64.4 KB), `Cache-Control: public, max-age=31536000, immutable` для `/build/assets/`, кэширование для `/images/`, security headers (`HSTS`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`), Mobile Performance ≥ 85.
6. **Рекомендуемое исправление:** Включить `http2 on;` (или `listen 443 ssl http2;`), настроить `gzip on;` с `gzip_types text/css application/javascript application/json image/svg+xml application/xml;`, добавить `expires 1y; add_header Cache-Control "public, immutable";` для `/build/assets/` и базовые security headers в `deployment/remote.sh` и на сервере.
7. **Приоритет:** **P1**

---

### [ISSUE-13] Устаревшие упоминания Financing / Leasing / Credit approval в юридических страницах — **P2**
*(Затрагивает чеклист: 2.6, 2.8, 6.3)*

1. **Описание проблемы:** На публичных `/privacy-policy` и `/terms` сохранились формулировки о финансировании, лизинге, одобрении кредита и оценке trade-in, противоречащие политике «Direct Purchase Only — Full Payment Required at Time of Sale».
2. **URL страницы:** `https://msautosales-ne.com/privacy-policy`, `https://msautosales-ne.com/terms`.
3. **Путь к файлу и номер строки:**
   - `resources/js/Pages/PrivacyPolicy.vue:28` (`"financing commitment, appraisal"`)
   - `resources/js/Pages/PrivacyPolicy.vue:33` (`"if the dealership later arranges consumer financing or leasing"`)
   - `resources/js/Pages/Terms.vue:31` (`"credit approval, or appraisal"`)
4. **Фактическое поведение:** Текст прямо упоминает возможность «later arranges consumer financing or leasing» и «credit approval».
5. **Ожидаемое поведение:** Юридические тексты полностью согласованы с моделью прямой покупки без упоминания финансирования/лизинга.
6. **Рекомендуемое исправление:** Удалить упоминания `financing`, `leasing`, `credit approval`, `appraisal` из `PrivacyPolicy.vue` и `Terms.vue`; также удалить неиспользуемые `Finance.vue`, `TradeIn.vue`, `FinanceForm.vue`, `TradeInForm.vue`, `FinanceController.php`, `TradeInController.php`.
7. **Приоритет:** **P2**

---

### [ISSUE-14] Мелкие дефекты UI и контента: пустая иконка `More Info`, некорректный `alt` на Our Team, длинные breadcrumbs, letterbox галереи, отсутствие embedded Google Map, неточность в Cookie Policy — **P2**
*(Затрагивает чеклист: 2.1, 2.2, 2.3, 2.8, 3.4, 3.5, 6.1)*

1. **Описание проблемы:** Серия локальных дефектов UX/контента:
   - **Пустая иконка у `More Info`:** `Inventory/Show.vue:238` вызывает `<Icon name="chevron-down" />`, но в `Icon.vue` такого имени нет — рендерится пустой 16×16 `<svg></svg>`.
   - **Неверный `alt` на `/our-team`:** `OurTeam.vue:44` использует `image="banner-honda-civic"` без `image-alt`, наследуя дефолт `PageBanner.vue:14`: `"2023 BMW 330i xDrive sedan on an open western highway"` для фотографии **Honda Civic**.
   - **Сломанные breadcrumbs на `/about` и `/our-team`:** не передаётся проп `breadcrumb`, поэтому в хлебных крошках выводится весь длинный заголовок баннера (`Home / A Dedicated Local Team for Your Next Vehicle.` и `Home / Practical Pre-Owned Vehicles. Straightforward Local Service.`).
   - **Отсутствие интерактивной карты Google Maps:** `config/site.php:19` задаёт `maps_embed_url => null`, поэтому в `LocationSection` и на `/contact` вместо карты показывается декоративный тёмный прямоугольник с красной точкой (только внешняя ссылка `Open in Google Maps`).
   - **Dark letterbox в VDP-галерее:** на основном фото в `VehicleGallery` видны верхняя и нижняя тёмные полосы фона `.gallery-stage`.
   - **Неточность сроков в `CookiePolicy.vue:25`:** указано хранение UTM-cookies «up to 90 days», тогда как `CaptureMetaAttribution.php:41` ставит их на `43200` мин (**30 дней**; 90 дней только для `_fbc`).
   - **Ошибочная подпись в неиспользуемом `VehicleInquiryModal.vue:22`:** написано `Email (optional)` на поле `<input required type="email">`.
   - **Удалён `trackSearch`:** в коммите `c7f6d3b` вызов `trackSearch(filters)` исчез из `Inventory/Index.vue`.
   - **Неиспользуемое поле `vin` в payload лида:** `VehicleLeadService.php:42` и `ContactLeadService.php:43` включают ключ `'vin'` в `lead.payload`, который затем пересылается в UseBasin (`LeadSubmissionService.php:66`).
2. **URL страницы:** `https://msautosales-ne.com/inventory/2025-toyota-camry-ms0001`, `/our-team`, `/about`, `/contact`, `/`, `/cookie-policy`, `/inventory`.
3. **Путь к файлу и номер строки:**
   - `resources/js/Components/Icon.vue:29-31` и `resources/js/Pages/Inventory/Show.vue:238`
   - `resources/js/Pages/OurTeam.vue:38-45`, `resources/js/Pages/About.vue:45-52`, `resources/js/Components/PageBanner.vue:14,27`
   - `config/site.php:19` и `resources/js/Components/MapEmbed.vue:9-24`
   - `resources/js/Pages/CookiePolicy.vue:25` vs `app/Http/Middleware/CaptureMetaAttribution.php:41`
   - `resources/js/Components/VehicleInquiryModal.vue:22`
   - `resources/js/Pages/Inventory/Index.vue:83-97`
   - `app/Services/Lead/VehicleLeadService.php:42`, `app/Services/Lead/ContactLeadService.php:43`
4. **Фактическое поведение:** Описано выше по каждому пункту; подтверждено в Playwright и коде.
5. **Ожидаемое поведение:** Корректная иконка chevron-down у `More Info`, точный `alt` для Honda Civic, краткие breadcrumbs (`Our Story` / `Our Team`), настроенный `SITE_MAPS_EMBED_URL` для click-to-load Google Maps, чистая подгонка фото в галерее без полос, точные сроки cookies (30 дней UTM / 90 дней `_fbc`), удаление мёртвого кода `VehicleInquiryModal.vue` и ключа `vin` из payload лида.
6. **Рекомендуемое исправление:** Добавить `chevron-down` в `Icon.vue`, передать `breadcrumb` и `image-alt` в `OurTeam.vue`/`About.vue`, добавить `SITE_MAPS_EMBED_URL` в production `.env`, синхронизировать `aspect-ratio` галереи, поправить текст `CookiePolicy.vue:25`, убрать `'vin'` из `VehicleLeadService.php:42` и `ContactLeadService.php:43`, восстановить `trackSearch` в `Inventory/Index.vue` (если нужен), удалить мёртвый `VehicleInquiryModal.vue`.
7. **Приоритет:** **P2**

---

### [ISSUE-15] Мелкие AI-артефакты шильдиков на маркетинговых изображениях — **P3**
*(Затрагивает чеклист: 2.9, спецтребование аудита «Реалистичность автомобилей и заводских эмблем»)*

1. **Описание проблемы:** При детальном визуальном осмотре всех новых маркетинговых WebP-изображений обнаружены мелкие неточности заводских шильдиков и типографики.
2. **URL страницы:** `https://msautosales-ne.com/`, `/warranty`, `/guarantee`, `/about`, `/contact`.
3. **Путь к файлу и номер строки:**
   - `public/images/ms-auto/detail-mustang-gt.webp` (на переднем крыле стоит `GT` вместо заводского `5.0`)
   - `public/images/ms-auto/story-grand-cherokee.webp` (надпись на передней двери искажена как `GRRND CHEROKEE`)
   - `public/images/ms-auto/contact-silverado.webp` (надпись `SILVERADO` на крыле слегка смазана в конце)
   - `public/images/ms-auto/about-rav4.webp` (мелкий шильдик внизу задней двери и надпись на шине слегка искажены)
   - `public/images/ms-auto/story-accord-interior.webp` (сочетание торпедо 11-го поколения с кнопочным селектором от 10-го поколения)
4. **Фактическое поведение:** Главные заводские эмблемы (Ford, Toyota, BMW, Honda, Chevrolet bowtie, Mustang pony, Jeep) узнаваемы и аккуратны, но при приближении видны перечисленные мелкие AI-артефакты второстепенных шильдиков.
5. **Ожидаемое поведение:** Безупречная точность заводских шильдиков и отсутствие искажённого текста на кузове.
6. **Рекомендуемое исправление:** По возможности ретушировать `GRRND CHEROKEE` и `GT`→`5.0` (или заменить проблемные кадры) при следующем обновлении графики.
7. **Приоритет:** **P3**

---

### [ISSUE-16] Блокирующий полноэкранный Cookie Consent modal на первом экране (`inert` на `#app`) — **P2**
*(Затрагивает чеклист: 2.1, 6.1)*

1. **Описание проблемы:** При первом заходе на любую страницу (включая переход с рекламы) появляется полноэкранный модальный диалог `Your Privacy Matters`, блокирующий прокрутку и ставящий атрибут `inert` на `#app`. Это повторяет паттерн Selective Wheels, но ухудшает first-impression UX и conversion flow для американских покупателей на mobile (до клика невозможно увидеть цену, фото и кнопку Call).
2. **URL страницы:** Все публичные страницы `https://msautosales-ne.com/*` при первом визите.
3. **Путь к файлу и номер строки:** `resources/js/Components/CookieConsentBanner.vue:11-12,40-48,155-175`.
4. **Фактическое поведение:** Весь сайт затемнён, размыт и неинтерактивен до выбора `Accept All` / `Reject Optional` / `Customize`.
5. **Ожидаемое поведение:** Согласовать с заказчиком: если строгий блокирующий consent wall не обязателен для US-трафика (Небраска), предпочтительнее неблокирующий нижний баннер, не закрывающий фото авто, цену и CTA «Call» на первом экране (сохраняя opt-in/GPC логику).
6. **Рекомендуемое исправление:** Обсудить с Лео перевод модального окна в компактный неблокирующий баннер (как минимум без `inert` на `#app`) с сохранением передачи `attribution` и соблюдения GPC.
7. **Приоритет:** **P2**

---

## 4. Проверка сайта, дизайна, логотипа, маркетинговых изображений и WebP

### 4.1 Матрица проверки всех публичных страниц (Playwright, Production)

Проверены все 11 публичных страниц на 4 ширинах экрана: **Desktop (`1440×900`)**, **Tablet (`768×1024`)**, **Mobile (`390×844`)**, **Small Mobile (`320×568`)** после принятия cookies (и отдельно первый визит с consent modal).

| Страница | HTTP | Overflow-X (1440/768/390/320) | Console / Page Errors | Failed Net Req | Broken Imgs (после скролла) | JSON-LD | Замечания |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `/` (Home) | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 1 (`AutoDealer`) | `LLC` в футере/title/JSON-LD; 4 кнопки ContactModal с невалидным `source`; `maps_embed_url: null`. |
| `/inventory` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Только 1 placeholder-авто; поиск `#MS0001` → 0 результатов; `trackSearch` удалён; 2 кнопки с невалидным `source`. |
| `/inventory/2025-toyota-camry-ms0001` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 1 (`Vehicle` + `BreadcrumbList`) | AI-фото разных поколений и цветов; вырезан дисклеймер `"Images are illustrative."`; пустая иконка `More Info`; невидимый `×` в lightbox; dark letterbox. |
| `/our-team` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 (8/8 портретов OK) | 0 | 8 реалистичных профилей; неверный `alt` (BMW вместо Civic); длинный breadcrumb; 2 кнопки с невалидным `source`. |
| `/about` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Длинный breadcrumb; `LLC` в тексте; 2 кнопки с невалидным `source`; `maps_embed_url: null`. |
| `/contact` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Pop-up форма открывается (`source: 'contact'` валиден); нет embedded map; `email: null`. |
| `/warranty` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Условия 90 дней / 3,000 миль точны; `FinalCta` (`source: 'cta_band'`) невалиден. |
| `/guarantee` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Условия 72 часа / 250 миль точны; `FinalCta` (`source: 'cta_band'`) невалиден. |
| `/privacy-policy` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Упоминания `financing or leasing`, `financing commitment`, `appraisal`; `LLC` (8×). |
| `/cookie-policy` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Чужие `msm_privacy_preferences` и `msm_auto_cookie_consent`; неточный срок UTM (90d вместо 30d); `LLC` (6×). |
| `/terms` | 200 | Нет / Нет / Нет / Нет | 0 / 0 | 0 | 0 | 0 | Упоминание `credit approval, or appraisal`; `LLC` (9×). |

*Примечание по мобильному меню:* хотя сами страницы имеют `overflowX: false`, внутри открытой панели `#mobile-navigation` на `390px` зафиксировано внутреннее переполнение (`panelOverflowX: true`, правая кнопка `Send Inquiry` выходит на `399.3px > 390px`).

### 4.2 Оценка нового логотипа, маркетинговых изображений, команды и формата WebP

- **Формат WebP новых изображений (`file` проверка бинарных заголовков):** **PASS.** Все новые бренд-файлы (`ms-auto-logo*.webp`, `ms-auto-mark.webp`, `ms-auto-compact.webp`), все маркетинговые файлы в `public/images/ms-auto/*.webp` (включая `-800` и `-mobile` варианты), все 8 портретов команды в `public/images/ms-auto/team/*.webp` (640×800) и все 3 фото `2025-toyota-camry-ms0001/{large,medium,thumb}/01..03.webp` являются подлинными файлами **RIFF Web/P** (`VP8` / `Web/P with alpha`). В активных шаблонах не-WebP используются только для стандартных favicons (`favicon.svg`, `favicon-32x32.png`, `apple-touch-icon.png`, `favicon-192x192.png`).
- **Качество нового логотипа:** **FAIL (P1).** Геометрия красной буквы `S` в `ms-auto-logo.svg:25` визуально читается как цифра **`5`** (`M5` вместо `MS`). Подпись `SCOTTSBLUFF · NEBRASKA` в хедере слишком мелкая (~6px). Светлая версия (`ms-auto-logo-light.webp`) в футере контрастна, но повторяет тот же дефект `M5`.
- **Реалистичность маркетинговых автомобилей и заводских эмблем:** **PARTIAL (P3).**
  - `hero-f150.webp` / `hero-f150-mobile.webp` / `og-ms-auto.webp`: реалистичный Ford F-150 на фоне прерий Небраски, овал Ford узнаваем (мелкая детализация скрипта слегка мягкая; у desktop/mobile версий разные диски и зеркала).
  - `banner-bmw-330i.webp`: реалистичный синий BMW 3 Series (G20), эмблема BMW точная.
  - `banner-honda-civic.webp`: реалистичная Honda Civic 11-го поколения, эмблема «H» точная (но на `/our-team` ей ошибочно присвоен `alt` про BMW 330i!).
  - `about-rav4.webp`: реалистичная Toyota RAV4, эмблема Toyota точная (мелкий шильдик внизу двери слегка смазан).
  - `contact-silverado.webp`: реалистичный Chevrolet Silverado 1500, золотая бабочка Chevrolet точная (буквы в конце `SILVERADO` на крыле слегка размыты).
  - `detail-mustang-gt.webp`: реалистичный белый Ford Mustang S550, конь Mustang и суппорт Brembo аккуратны, **но на переднем крыле стоит `GT` вместо заводского `5.0`**.
  - `story-grand-cherokee.webp`: реалистичный Jeep Grand Cherokee WL, шильдик `Jeep` на капоте точен, **но надпись на двери искажена (`GRRND CHEROKEE`)**.
  - `story-accord-interior.webp`: реалистичный салон Honda Accord с чистой эмблемой «H» и ковриком `Accord` (смешение торпедо 11-го и кнопочного селектора 10-го поколения).
- **Our Team (8 профилей):** **PASS.** Daniel Hayes, Rachel Morgan, Marcus Reed, Elena Torres, Brian Coleman, Sarah Bennett, Kevin Brooks, Amanda Collins — 8 уникальных реалистичных портретов 640×800 WebP в едином стиле у офиса и площадки автосалона, без очевидных AI-артефактов и без подписей о генерации.

---

## 5. Аудит Inventory (production, Google Sheet feed, локальные архивы)

### 5.1 Опубликованные автомобили на production (и в локальной `database/database.sqlite`)

На production и в локальной `database/database.sqlite` опубликован **всего 1 автомобиль**:

| Поле | Фактическое значение на production | Проверка по чеклисту |
| --- | --- | --- |
| Автомобиль | `2025 Toyota Camry` (`/inventory/2025-toyota-camry-ms0001`) | **FAIL** — отсутствует в Google Sheet дилера; синтетическая заглушка из `MsAutoLaunchInventorySeeder.php`. |
| Stock Number | `MS0001` (отображается `#MS0001`) | **PARTIAL** — формат с `#` верный, но поиск `#MS0001` возвращает 0 результатов. |
| Цена (`Our Price`) | `Price on request` (`raw_price: null`) | **FAIL** — не соответствует `Our Price` из таблицы (цена отсутствует). |
| Пробег (`Mileage`) | `-` (`null`, скрыт на карточке/VDP) | **PARTIAL** — выдуманный пробег не подставлен, но реальный пробег из таблицы дилера отсутствует. |
| VIN / Carfax / Аварии | Отсутствуют в HTML, Inertia JSON, JSON-LD, meta, alt, фото | **PASS** на текущей карточке. |
| Длинное описание / More Info | Свёрнуто за `<details>` «More Info» | **PARTIAL** — иконка `chevron-down` пустая; **второй абзац с дисклеймером `"Images are illustrative."` вырезан фильтром `PublicVehicleCopy::clean()` из-за слова `mileage`!** |
| Галерея и Inquiry pop-up | 3 фото, миниатюры, lightbox, pop-up `ContactModal` | **PARTIAL** — невидимая кнопка `×` в lightbox; Inquiry `source: 'vehicle_detail'` валиден. |
| **Существенные сведения о фото/состоянии** | **Несогласованные AI-рендеры, выдаваемые за реальное авто** | **FAIL (P0):** 01.webp — синяя 2025 XV80 морда + многоспицевые диски; 02.webp — синяя **2018–2024 XV70** корма + 5-лучевые диски; 03.webp — салон **XV70** с **серебристым/серым проёмом двери** на другой парковке! При этом на сайте скрыта пометка об иллюстративности, а в `alt` 02/03 остаётся `Illustrative`. |

### 5.2 Сверка всех 18 автомобилей из Google Sheet Feed (`1TNSRiXmWqtOizffBjCm7fja-pocVRJcvg3C0HsmhSrY`)

**Ни один из 18 автомобилей ниже не импортирован на сайт.** При анализе таблицы выявлены **существенные расхождения и риски достоверности данных**, которые важно не скрывать перед импортом:

| Строка | Раздел | Название в таблице | Orig Price | Our Price | Пробег (`Website Changes`) | Зафиксированные существенные сведения / расхождения в таблице |
| --- | --- | --- | --- | --- | --- | --- |
| 3 | Txt Charlie | 2021 LEXUS GX 460 | $41,398 | **ПУСТО** | 60,733 mi | `ORIG VIN` ≠ `Our VIN`; два разных Carfax-отчёта; заметка `no video`. |
| 4 | Txt Charlie | 2026 BMW X5 XDRIVE40I | $50,287 | **ПУСТО** | 9,209 mi | `ORIG VIN` ≠ `Our VIN`; заметка `Car Fax Changes`: `color is black`. |
| 5 | Txt Charlie | 2023 BMW X6 XDRIVE40I | $50,699 | **ПУСТО** | 53,087 mi | `ORIG VIN` ≠ `Our VIN`; заметка `Car Fax Changes`: `color is black`. |
| 6 | Txt Charlie | 2024 MERCEDES-BENZ GLS 450 | $61,398 | **ПУСТО** | 49,277 mi | `ORIG VIN` ≠ `Our VIN`; заметка `Car Fax Changes`: `color is white`. |
| 7 | Txt Charlie | 2023 CADILLAC ESCALADE SPORT | $71,398 | **ПУСТО** | 56,712 mi | `ORIG VIN` = `Our VIN`, но два разных Carfax URL. |
| 8 | Txt Charlie | 2023 RAM 1500 TRX | $89,199 | **ПУСТО** | 12,430 mi | `ORIG VIN` ≠ `Our VIN`; заметка **`color is yellow not black`** (несовпадение цвета с источником!). |
| 9 | Txt Charlie | 2024 Volkswagen Atlas 2.0T SE w/Tech | $26,398 | **ПУСТО** | 24,363 mi | `ORIG VIN` ≠ `Our VIN`. |
| 10 | Txt Charlie | 2024 Volkswagen Jetta GLI 2.0T Autobahn | $26,899 | **ПУСТО** | 32,371 mi | `ORIG VIN` ≠ `Our VIN`; заметка `color is red`. |
| 11 | Txt Charlie | 2024 Mercedes-Benz C-Class C 300 | $36,699 | **ПУСТО** | 36,057 mi | `ORIG VIN` ≠ `Our VIN`. |
| 12 | Txt Charlie | 2023 Mercedes-Benz E-Class E 350 | $42,399 | **ПУСТО** | 23,186 mi | `ORIG VIN` ≠ `Our VIN`; заметка `color is grey`. |
| 13 | Txt Charlie | 2026 Rivian R1S Tri Motor Max Pack | $96,099 | **ПУСТО** | **ПУСТО** | `ORIG VIN` ≠ `Our VIN`; **пробег отсутствует**. |
| 14 | Txt Charlie | 2023 Mercedes-Benz EQS 580 | $45,398 | **ПУСТО** | 23,579 mi | `ORIG VIN` ≠ `Our VIN`; заметка `color grey`. |
| 15 | Txt Charlie | 2022 Chevrolet Corvette Stingray | $66,399 | **ПУСТО** | 7,731 mi | Третий отличающийся VIN в колонке `Verification Notes` (`gmbuildcounts.com`); **под строкой (Row 17) предупреждение: `be careful here,in the video the mileage is shown`** (риск расхождения пробега на видео/фото с таблицей!). |
| 20 | All Tesla Diplomat | 2022 Tesla Model Y | $26,240 | **ПУСТО** | 75,262 mi | `ORIG VIN` ≠ `Our VIN`. |
| 21 | All Tesla Diplomat | 2023 Tesla Model 3 | $27,740 | **ПУСТО** | 44,068 mi | `ORIG VIN` ≠ `Our VIN`; заметка **`color is white not beige`**; дополнительный 3-й Carfax URL. |
| 22 | All Tesla Diplomat | 2021 Tesla Model S | $43,240 | **ПУСТО** | 78,021 mi | `ORIG VIN` ≠ `Our VIN`; заметка `color is black`. |
| 23 | All Tesla Diplomat | 2022 Tesla Model X | **ПУСТО** | **ПУСТО** | **ПУСТО** | Нет `Orig Price`, нет `Our Price`, нет `Our VIN`, нет пробега. |
| 24 | All Tesla Diplomat | **2022 Tesla Model X** *(ошибка модели!)* | $40,240 | **ПУСТО** | 19,252 mi | **Критическое несоответствие модели и года:** назван `2022 Tesla Model X`, но ссылка ведёт на **`/tesla/model-3/t619801/`**, а VIN (`5YJ3E1EC0PF...`) соответствует **2023 Tesla Model 3**! Заметка: `color is gray not white`. |

### 5.3 Неудалённые архивы чужих автомобилей в репозитории и на production

- В `database/database-seed.sqlite` остаются 13 старых люксовых машин (`SRC-001..SRC-016` — Porsche Panamera, Aston Martin DB9, Rolls-Royce Wraith, Ford F-250, Mustang Shelby GT500 и др.) с полными VIN-номерами (в production БД они не импортированы).
- В `public/images/vehicles/` на production **открыто по HTTP 200** лежат все 13 директорий с фотографиями этих чужих автомобилей (например `/images/vehicles/2025-porsche-panamera-turbo-e-hybrid/large/001.webp` → HTTP 200).
- В `database/imports/real-vehicles/` в git-репозитории присутствуют папки с VIN в имени (`1_2018-mercedes-amg-g63-vin-...`, вне `public/`).

---

## 6. Аудит форм и конверсий

| Экземпляр формы / элемент | Расположение | Pop-up | Email обязателен | US маска телефона | Preferred Language (`English`/`Español`) | Direct Purchase Only | Серверная валидация | UseBasin proxy / скрыт URL | Статус |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `ContactModal` (Header, Footer, Mobile Menu, Mobile Sticky, `/contact`, `/warranty`, `/guarantee` «Ask Our Team») | `ContactModal.vue` → `POST /contact` | Да | Да (`required` + server) | Да (`+1 (555) 123-4567`, 10 цифр) | Да (`required`, `English`/`Español`) | Да | Проходит (`header`, `footer`, `mobile_menu`, `mobile_sticky`, `contact`) | Да (URL не раскрыт; локально пуст; на prod не подтверждён) | **PARTIAL** |
| `ContactModal` (Home Hero, Home Story, Home FAQ, Home Empty, Inventory Empty, Our Team, `FinalCta`, `LocationSection`) | `ContactModal.vue` → `POST /contact` | Да | Да | Да | Да | Да | **ПАДАЕТ HTTP 422 (`source` не в белом списке!)** | Блокируется до UseBasin! | **FAIL (P0)** |
| `ContactModal` (Vehicle Inquiry на VDP) | `Inventory/Show.vue:23` → `ContactModal.vue` → `POST /contact` (`vehicle_id`, `source: 'vehicle_detail'`) | Да | Да | Да | Да | Да | Проходит (`vehicle_detail` в списке) | Да (URL не раскрыт; на prod не подтверждён) | **PARTIAL** |
| `POST /inventory/{slug}/inquiry` + неиспользуемый `VehicleInquiryModal.vue` | `routes/web.php:27`, `VehicleInquiryModal.vue:22` | Не подключён | В UI подпись **`Email (optional)`** при `required`! | Да | Да | Да | `StoreVehicleInquiryRequest` OK | Да | **PARTIAL** (мёртвый код с багом подписи) |
| `ContactForm.vue` (неиспользуемый) | `resources/js/Components/ContactForm.vue` | Inline (не подключён) | Да | Да | Да | Да | `StoreContactLeadRequest` OK | Да | Не используется на страницах |

**Дополнительные проверки форм:**
- **Honeypot, защита от дублей и ошибок (`LeadSubmissionService.php`):** реализованы `submission_id` (UUID), honeypot `website` (`max:0`), `throttle:10,1`, CSRF, `Cache::lock`, локальное сохранение до сетевого вызова в UseBasin, идемпотентность повторной отправки при статусе `accepted`, запрет авто-повтора при `unknown` (timeout), повтор при `rejected`. Подтверждено PHPUnit (`LeadSubmissionTest`, `ContactLeadTrackingTest`).
- **Маска телефона проверена в Playwright:** ввод 14 цифр `30863312719999` корректно обрезается и форматируется до `+1 (308) 633-1271`; на сервере `LeadRequest::prepareForValidation()` удаляет ведущую `1` из 11-значного номера и валидирует строго 10 цифр.
- **Проверка отсутствия открытого UseBasin endpoint:** глобальный grep по `resources/`, `public/build/` и живым страницам production подтвердил **0 вхождений** `usebasin.com` в HTML, JS-бандлах и Inertia props.

---

## 7. Технический аудит Meta Pixel, CAPI и сверка с Selective Wheels (после 15.11.2026)

### 7.1 Состояние отдельных компонентов

| Параметр | Локальный код | Production `https://msautosales-ne.com/` | Статус |
| --- | --- | --- | --- |
| **Pixel ID & Enabled** | Читается из `META_PIXEL_ID` / `META_PIXEL_ENABLED` (`config/services.php:48-51`) | `meta_pixel_id: ""`, `meta_pixel_enabled: false`; `fbevents.js` не грузится | **FAIL (P0)** |
| **`/capi.php` endpoint** | Laravel-роут `POST /capi.php` → `MetaEventController::receipt` + Nginx `location = /capi.php` | GET → `405`; POST invalid UUID → `422`; POST unknown UUID → `404`; **0 ошибок 502** | **PASS** (маршрут/защита) / **FAIL** (выключен CAPI на prod) |
| **Event names** | `PageView`, `ViewContent`, `Lead`, custom `Call` (`Search` отвязан от `Inventory/Index.vue`) | Не стреляют (Pixel выключен) | **FAIL** |
| **Event ID & Deduplication** | Общий UUID `submission_id` для Pixel `Lead` и CAPI `Lead`; `Cache::lock` + `capi_sent_at` + `sessionStorage` | Проверено в PHPUnit + `npm test` (моки); на prod неактивно | **PARTIAL** |
| **Advanced Matching (Browser)** | `fbq('set', 'userData', matchingData)` (`metaTracking.js:47`) — **не работает вне Shopify в `fbevents.js`!** | Неактивно (и сломано в коде) | **FAIL (P0)** |
| **Advanced Matching (Server CAPI)** | SHA-256 `em`, `ph`, `fn`, `ln`, `external_id`, плюс `client_ip_address`, `client_user_agent`, `fbp`, `fbc`, `Authorization: Bearer` | Неактивно на prod (нет ключей/флага) | **PARTIAL** |
| **`fbp` / `fbc` и Ad Attribution** | `CookieConsentBanner.vue:99` **НЕ отправляет `attribution`** в `/privacy/consent`! | **Подтверждено live (desktop + mobile):** при первом заходе с `?fbclid=...&utm_*` после `Accept All` `_fbc` и `utm_*` **НЕ ставятся**! На 2-м заходе (уже с consent) `_fbc` и `utm_*` ставятся. | **FAIL (P0)** |
| **Consent & GPC** | Серверный `PrivacyConsent::fromRequest` + `Sec-GPC: 1` + браузерный `navigator.globalPrivacyControl`; в `CookieConsentBanner.vue:save()` нет клиентского GPC-guard (в отличие от Selective) | Cookie `msm_privacy_preferences` (`HttpOnly; Secure; SameSite=Lax`) и LocalStorage `msm_auto_cookie_consent` (чужое имя `msm_*`!) | **PARTIAL** |
| **Call events** | `SiteLayout.vue:101-105` → `trackPhoneLead` → custom `Call` с `call_source` | Не стреляют на prod (Pixel выключен) | **FAIL (P0)** |
| **Form submission events** | Синхронная отправка CAPI при `POST /contact` + браузерный подтверждающий `POST /capi.php` + Pixel `Lead` | 8 из 12 кнопок форм падают с 422 до лида; Meta выключен на prod | **FAIL (P0)** |
| **Обработка ошибок CAPI** | Retry до 3 попыток на `ConnectionException` / `429` / `5xx`, без retry на 4xx, только `events_received === 1`, таймаут 1s/2s, запрет событий >7 дней, запрет `test_event_code` в production, секреты не логируются | Проверено кодом и PHPUnit (`MetaCapiServiceTest`, `CapiLeadDeliveryTest`) | **PASS** (код) |
| **Cookies, HTTP headers, отсутствие 502** | `deployment/remote.sh:161-165,202-204`: `fastcgi_buffer_size 16k`, `fastcgi_buffers 8 16k`, `fastcgi_busy_buffers_size 32k` | **Подтверждено live на prod:** GET с 5×250-символьными UTM + длинным `fbclid` → **HTTP 200**; POST `/privacy/consent` с 6×255-символьными attribution → **HTTP 200 (без 502)**! | **PASS** |

### 7.2 Построчная сверка с исправленной версией Selective Wheels (после 15.11.2026)

Сверка выполнена с `../selectivewheelspa.com` (коммиты `4ce76ed`, `9124b9b`, `2ea9d9b` и отчёт `docs/audits/selective-server-changes-2026-11-15.md`):

- **Совпадает / улучшено относительно Selective Wheels:**
  - `fastcgi_buffer_size 16k` / `fastcgi_buffers 8 16k` / `fastcgi_busy_buffers_size 32k` включены прямо в шаблон `deployment/remote.sh` (в Selective они были только на сервере, не в шаблоне) и подтверждены live-тестом без 502.
  - 10-значная US-нормализация телефона, обязательный email, custom `Call` event, `lead_type=quote`, `external_id=lead:<id>`, возврат `capi_response` из `MetaEventController`, `Mail::queue`.
  - Исправлена SEO-регрессия из Selective (`app.blade.php` читает уже очищенные props контроллера `$page['props']['vehicle']`).
- **Регрессии и расхождения (FAIL):**
  1. **`CookieConsentBanner.vue` (`L99` vs Selective `L100`):** потеряна передача `attribution` (`utm_*`, `fbclid`) в `POST /privacy/consent`, потерян `watch(tracking, ...)` (`Selective L38`) и клиентский GPC-guard в `save()` (`Selective L90`).
  2. **`metaTracking.js` (`L47` vs Selective `L47`):** замена `fbq('init', pixelId, matchingData)` на `fbq('set', 'userData', matchingData)` сломала Browser Advanced Matching для non-Shopify пикселей.
  3. **Production-конфигурация:** в отличие от Selective, на production M S Auto Sales Meta Pixel и CAPI полностью выключены.
  4. **`Inventory/Index.vue`:** утрачен вызов `trackSearch`.

---

## 8. Технический аудит (DNS, HTTPS, SEO, Lighthouse, Build, Тесты, Local vs Production)

### 8.1 Инфраструктура, DNS, HTTPS, HTTP-статусы, SEO

| Проверка | Результат | Фактические данные |
| --- | --- | --- |
| **DNS** | **PASS** | `A msautosales-ne.com` → `98.159.100.47`; `A www.msautosales-ne.com` → `98.159.100.47` (AAAA нет). |
| **HTTPS / TLS** | **PASS** | TLSv1.3, Let's Encrypt (`YE2`), действителен `Nov 27 2026 – Feb 25 2027`, SAN: `msautosales-ne.com`, `www.msautosales-ne.com`. |
| **Редиректы и коды ответа** | **PASS** | `http://msautosales-ne.com/` → `301 https://msautosales-ne.com/`; `https://www.msautosales-ne.com/` → `301 https://msautosales-ne.com/`; `/delivery` → `301 /contact`; `/warranty-return` → `301 /warranty`; `/service` → `301 /contact`; `/finance` → `410`; `/trade-in` → `410`; `/up` → `200`; `/admin` → `200`; 404-страница → `404`; `/.env` → `403`; `/.git/HEAD` → `403`. |
| **HTTP/2, сжатие, кэш, security headers** | **FAIL (P1)** | `HTTP/1.1` (нет HTTP/2); нет `gzip`/`br` на CSS/JS; нет `Cache-Control` на `/build/assets/*` и `/images/*`; нет `HSTS`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`. |
| **`robots.txt`** | **PASS** | HTTP 200 (`text/plain`), `Allow: /`, `Disallow: /admin`, `Disallow: /login`, `Sitemap: https://msautosales-ne.com/sitemap.xml`. |
| **`sitemap.xml`** | **PASS** (структура) | HTTP 200 (`application/xml`), 10 статических URL + 1 URL авто (`2025-toyota-camry-ms0001`). Финансирования/Trade-In нет. |
| **Canonical & Indexability** | **PASS** | Все 11 страниц имеют корректный `https://msautosales-ne.com/...` canonical и `robots="index,follow"`; отфильтрованный `/inventory?...` корректно ставит `noindex,follow`. |
| **Structured Data (JSON-LD)** | **PARTIAL** | На `/` есть валидный `AutoDealer` (с часами Пн–Пт 09:00–17:00), на VDP — `Vehicle` + `BreadcrumbList` без VIN и без `Offer` для `Price on request`. Замечание: в `AutoDealer.name` указано `M S Auto Sales LLC`. |
| **Broken links** | **PASS** | Проверены все 14 уникальных внутренних и внешних URL (включая Google Maps `place_id:ChIJi58Zc8lRZYcRRYAt-SjbvPU`) — **0 битых ссылок**, все HTTP 200. |
| **Missing images / Console & Server errors** | **PASS** | 0 console errors, 0 uncaught page errors, 0 failed network requests, 0 битых изображений после корректного скролла lazy-элементов. |

### 8.2 Lighthouse (Production `https://msautosales-ne.com/`)

| Категория / Метрика | Mobile | Desktop |
| --- | --- | --- |
| **Performance** | **63** | **91** |
| **Accessibility** | **100** | **100** |
| **Best Practices** | **100** | **100** |
| **SEO** | **100** | **100** |
| First Contentful Paint (FCP) | 3.2 s | 0.7 s |
| Largest Contentful Paint (LCP) | **5.4 s** | 1.0 s |
| Total Blocking Time (TBT) | 180 ms | 0 ms |
| Cumulative Layout Shift (CLS) | 0 | 0 |
| Speed Index | **9.4 s** | 2.9 s |
| Server Response Time (TTFB) | 300 ms | 300 ms |

Основные драйверы просадки Mobile Performance по данным Lighthouse: `modern-http-insight` (HTTP/1.1 вместо HTTP/2, оценка экономии **1,560 ms**), `render-blocking-insight` (680 ms), `cache-insight` (571 KiB без кэширования), `unused-javascript` (94 KiB), `image-delivery-insight` (52 KiB) и отсутствие gzip-сжатия.

### 8.3 Production Build и существующие автотесты

- **PHPUnit (`./vendor/bin/phpunit --do-not-cache-result`):** **PASS — 81 tests, 737 assertions, 0 failures/errors (7.78s).**
- **Frontend tests (`npm test`):** **PASS — 8/8 passed (47.5ms).** *(Важно: тесты мокают `window.fbq` и не покрывают реальное поведение `fbevents.js`, не проверяют передачу `attribution` из `CookieConsentBanner.vue` и не проверяют все значения `source` из Vue-компонентов!)*
- **Production Vite build (`npx vite build --outDir /tmp/ms-auto-audit-build`):** **PASS — собрано за 2.79s (101 модуль)**; `Finance.vue` и `TradeIn.vue` чанки отсутствуют в сборке.
- **Integrations preflight (`php artisan app:integrations:check` локально):** **FAIL** — `USEBASIN_FORM_ENDPOINT is missing or invalid.` (Meta-флаги локально выключены, поэтому Meta-ошибок команда не выводит).

### 8.4 Сравнение локальной и production-версии (все ли изменения задеплоены?)

- **Код и редизайн из `HEAD` (`c7f6d3b`, `2026-11-28 02:33:28 +0400`) ЗАДЕПЛОЕНЫ на production:**
  - Все 13 проверенных новых бренд-, маркетинговых и Camry-изображений из коммита `c7f6d3b` побайтово (`SHA-256`) совпадают с локальным репозиторием (`exact_match=True`).
  - В Inertia-пропах Главной на production присутствуют добавленные в `c7f6d3b` `makes`, `models`, `site.logo = /images/brand/ms-auto-logo.webp`, `legal_updated = November 28, 2026`.
  - Размер `app.js` (186,562 B) и `Home.js` (15,463 B) на production идентичен локальной сборке.
  - Хэши чанков (`app-CwonKQqn.css` / `app-DujJ5UCx.js` на prod vs `app-to2QQjEG.css` / `app-DI5JkOF-.js` локально) отличаются на 1.6 KB в CSS исключительно из-за сканирования Tailwind v4 локальных dev/vendor шаблонов (`composer install --no-dev` на сервере не включает dev-пакеты). Время сборки на сервере (`Last-Modified: Fri, 27 Nov 2026 22:37:48 GMT` = `28 Nov 02:37:48 +04:00`) соответствует деплою сразу после коммита `c7f6d3b`.
- **Отличия среды (runtime `.env`):** на production остаются ненастроенными Meta Pixel/CAPI (`meta_pixel_id: ""`, `meta_pixel_enabled: false`), `SITE_MAPS_EMBED_URL=null`, `SITE_EMAIL=null`, а в БД присутствует только placeholder `2025 Toyota Camry #MS0001`.

---

## 9. Скриншоты визуальных нарушений и доказательства проверок

Все скриншоты сняты с живого production `https://msautosales-ne.com/` в Playwright (Chrome 156) 28.11.2026 и сохранены в `artifacts/audit-2026-11-28/`:

1. **Блокирующий Cookie Consent modal с `M S AUTO SALES LLC` на первом экране (Desktop 1440px):**  
   ![Cookie Consent Modal LLC](artifacts/audit-2026-11-28/consent-modal-desktop-llc.png)
2. **Главная страница (Desktop 1440px) — виден логотип, читаемый как `M5`, и верхняя полоса:**  
   ![Home Desktop Fold](artifacts/audit-2026-11-28/home-desktop-fold.png)
3. **Главная страница (Tablet 768px и Mobile 390px):**  
   ![Home Tablet Fold](artifacts/audit-2026-11-28/home-tablet-fold.png)  
   ![Home Mobile Fold](artifacts/audit-2026-11-28/home-mobile-fold.png)
4. **Невидимая кнопка закрытия `×` в Lightbox галереи VDP (`#0a1322` на `#0a1322`) + несогласованное фото 2 (корма XV70 2018–2024 на заявленной 2025 Camry):**  
   ![Vehicle Lightbox Invisible Close](artifacts/audit-2026-11-28/vehicle-lightbox-invisible-close.png)
5. **Обрезка кнопки `Send Inquiry` в мобильном меню (Mobile 390px, `right: 399.3px > 390px`):**  
   ![Mobile Menu Overflow 390px](artifacts/audit-2026-11-28/mobile-menu-overflow-390px.png)
6. **Сломанный поиск по `#MS0001` (возвращает 0 результатов несмотря на placeholder `#MS...`):**  
   ![Inventory Hash Stock Search 0 Results](artifacts/audit-2026-11-28/inventory-hash-stock-search-0-results.png)
7. **Утечка чужого бренда `msm_privacy_preferences` и `msm_auto_cookie_consent` на публичной странице `/cookie-policy`:**  
   ![Cookie Policy MSM Leak](artifacts/audit-2026-11-28/cookie-policy-msm-leak.png)
8. **Карточка автомобиля `#MS0001` целиком (пустая иконка `More Info`, `Price on request`, отсутствие пробега, `LLC` в футере, тёмные полосы letterbox в галерее):**  
   ![Vehicle Camry Desktop Full](artifacts/audit-2026-11-28/vehicle-camry-desktop-full.png)
9. **Некорректный breadcrumb на `/about` (выводится весь H1 вместо «Our Story»):**  
   ![About Desktop Breadcrumb](artifacts/audit-2026-11-28/about-desktop-breadcrumb.png)
10. **Страница `/our-team` (подтверждены все 8 реалистичных профилей, а также длинный breadcrumb):**  
    ![Our Team Desktop Full](artifacts/audit-2026-11-28/our-team-desktop-full.png)
11. **Страница `/contact` (отсутствие embedded Google Map — заглушка с красной точкой):**  
    ![Contact Desktop Full](artifacts/audit-2026-11-28/contact-desktop-full.png)
12. **Pop-up формы Contact (Desktop/Mobile) и Vehicle Inquiry:**  
    ![Contact Modal Desktop](artifacts/audit-2026-11-28/contact-modal-desktop.png)  
    ![Contact Modal Mobile](artifacts/audit-2026-11-28/contact-modal-mobile.png)  
    ![Vehicle Inquiry Modal](artifacts/audit-2026-11-28/vehicle-inquiry-modal.png)

---

## 10. Итоговая сводка и решение GO / NO-GO

### Сводка по 30 пунктам `AUTOSHOP_CHECKLIST.md`

| Метрика | Значение |
| --- | --- |
| **Всего пунктов в `AUTOSHOP_CHECKLIST.md`** | **30** |
| **PASS (подтверждено полностью)** | **5** (`2.4`, `2.5`, `2.7`, `4.1`, `4.3`) |
| **PARTIAL (реализовано частично)** | **11** (`1.3`, `2.1`, `2.2`, `2.3`, `2.6`, `2.9`, `3.2`, `3.3`, `3.4`, `3.5`, `4.4`) |
| **FAIL (нарушение)** | **12** (`1.1`, `2.8`, `3.1`, `4.2`, `4.5`, `5.1`, `5.2`, `5.3`, `5.4`, `6.1`, `6.2`, `6.3`) |
| **BLOCKED (невозможно проверить)** | **2** (`1.2`, `6.4` — закрыта Google Login основная таблица проектов) |
| **N/A** | **0** |
| **Проверенных требований (без BLOCKED)** | **28** |
| **Процент полного соответствия (`PASS / проверенные`)** | **17.9% (5 / 28)** *(ещё 39.3% — PARTIAL, 42.9% — FAIL)* |

### Критические проблемы (блокеры сдачи)

1. **[P0] 8 из 12 кнопок Contact Modal не работают (HTTP 422):** главный Hero на `/`, все блоки `FinalCta` на 6 страницах, `LocationSection`, `OurTeam`, `Home` Story/FAQ и Empty-state отправляют `source`, запрещённый в `StoreContactLeadRequest.php:38`.
2. **[P0] Meta Pixel и CAPI полностью отключены на production:** `meta_pixel_id: ""`, `meta_pixel_enabled: false` — не работают `PageView`, `ViewContent`, `Call` и `Lead`.
3. **[P0] Потеря рекламной атрибуции (`fbclid` → `_fbc` и `utm_*`) при первом заходе:** `CookieConsentBanner.vue:99` не передаёт `attribution` в `/privacy/consent` (регрессия относительно Selective Wheels).
4. **[P0] Нерабочий Browser Advanced Matching:** `metaTracking.js:47` вызывает `fbq('set', 'userData', ...)`, который в официальном `fbevents.js` работает только для `ShopifyAppIntegratedPixel`.
5. **[P0] Нет реального инвентаря дилера:** в production 1 синтетический placeholder `2025 Toyota Camry #MS0001` без цены и пробега с несогласованными AI-фото разных поколений и цветов и скрытым (вырезанным) дисклеймером `"Images are illustrative."`; в Google Sheet feed пуста колонка `Our Price` у всех 18 авто и есть ошибки в данных (Row 24 Model X vs Model 3 и др.).
6. **[P1] Утечка чужого брендинга и мусора на production:** `msm_privacy_preferences` / `msm_auto_cookie_consent` на `/cookie-policy`, доступные по HTTP 200 логотип `Cars For Less` (`/images/logo.png`), `msm-auto-logo.svg`, скрипт `health_diet_exercises_parser.py`, видео 6.57 MB, 13 папок чужих машин; `LLC` по всему сайту.
7. **[P1] UX/UI и производительность:** логотип читается как `M5`; невидимый `×` в lightbox; обрезка мобильного меню на 390px; поиск `#MS0001` → 0 результатов; Mobile Lighthouse Performance = **63** (HTTP/1.1 без gzip, кэширования и security headers).
8. **[Блокер данных/подтверждения]** Основная Google Sheet закрыта Google Sign-In; реальная доставка UseBasin, ключи Meta и `Our Price` требуют подтверждения у Лео.

### Готовность сайта к сдаче заказчику

## **NO-GO**

Сайт **не готов к сдаче заказчику** до устранения всех 5 критических P0-проблем, очистки публичного webroot и интерфейса от чужого брендинга, исправления P1 UI/Nginx-дефектов, получения и импорта реального инвентаря (`Our Price`, пробег, проверенные фото) и сквозной проверки настроенных UseBasin и Meta Pixel / CAPI в production.
