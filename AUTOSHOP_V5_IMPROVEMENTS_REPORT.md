# MS AUTO SALES — V5 DESIGN POLISH, CONTENT & PRODUCTION FIXES REPORT

**Проект:** M S Auto Sales (`https://msautosales-ne.com/`)  
**Дата выполнения V5:** 29 ноября 2026  
**Ветка Git:** `master` (базовый коммит `0e90cc8`, `restore_team`)  
**Ограничение среды:** все изменения выполнены и проверены локально. `git commit`, `git push`, деплой в production (`./deploy`), изменение production БД/сервера и отправка реальных тестовых лидов или рекламных событий **не выполнялись**.

---

## 1. Исправленные замечания V5 (сводка)
1. **Старый логотип на production** — установлена фактическая причина (30-дневный browser cache на неизменном URL) и внедрено версионирование статических брендовых файлов (`-v5.webp` + `?v=5`).
2. **Cookie Consent Banner** — полностью обновлён визуальный стиль под дизайн-систему V5 (тёплый charcoal/stone/terracotta, чёткие переключатели, равноправные `Accept All` и `Reject Optional`, мобильная адаптация над sticky action bar) при 100% сохранении существующей логики согласия, атрибуции и Meta Pixel.
3. **Демонстрационный автомобиль `2022 Toyota Camry SE` (`#MS-DEMO-001`)** — добавлен идемпотентный локальный/тестовый seeder и команда управления `app:demo-vehicle seed|clear`, заблокированная в `production`, с реальной WebP-фотографией Silver 2022 Camry SE (Wikimedia Commons, CC BY-SA 4.0) и защитой от коммерческой индексации `Offer/InStock`.
4. **Warranty (`Before You Complete Your Purchase`)** — устранена пустая правая половина 2-колоночной секции; добавлен структурированный блок **Document Checklist & Direct Contact** и визуальное различие между `/warranty` и `/guarantee`.
5. **Google Maps** — реализована автоматическая загрузка интерактивной карты без лишнего ручного клика при разрешённых настройках приватности (с уважением отказа/GPC, `loading="lazy"`, сетевым fallback и панелью `Open in Google Maps` / `Get Directions`).
6. **Home** — добавлены живые категории кузовов из БД, горизонтальная витрина для одиночной карточки, расширенный Hero-блок, `GoogleReviewsSection` и улучшенный `About`-блок.
7. **About Us** — полностью переработана в содержательную многосекционную страницу локального автодилера (редакционная шапка, 2 реальных фото WebP, `What We Offer`, 5-шаговый `How to Purchase`, `Warranty & Guarantee`, превью 4 сотрудников из восстановленной команды и `Visit Us`).
8. **Google Reviews** — проведено исследование Google Business Profile (`ChIJi58Zc8lRZYcRRYAt-SjbvPU`) и Places API (New), реализован `GoogleReviewsService` с краткосрочным кешированием и `GoogleReviewsSection.vue` с честным fallback без выдуманных отзывов.
9. **Сравнительный аудит референсов** — проведён анализ `billsusedcarsma.com` и `smithssales.net` (`dealoneautosales.com` недоступен по таймауту), оформлен [AUTOSHOP_REFERENCE_COMPARISON_V5.md](AUTOSHOP_REFERENCE_COMPARISON_V5.md) и внедрены практичные улучшения (включая 3 карточки тем обращения на `/contact`).

---

## 2. Фактическая причина старого логотипа на production

Проведена прямая проверка production (`https://msautosales-ne.com/`):
- Задеплоенный коммит совпадает с `0e90cc8`; **SHA-256** файлов на production и локально **уже идентичны**:
  - `ms-auto-logo.webp`: `12a8e6dee092ae6431be712498d3fc1a936d28cb6aa164152f002a1038027fbe` (совпадает 1:1)
  - `ms-auto-logo-light.webp`: `9bc209f77d28f881a82392a7fb6f1588e79c1ff8e2873d700791f0b6aa5fd9ed` (совпадает 1:1)
  - Старый `ms-auto-logo.svg` на production уже удалён (`HTTP/2 404`).
- **Установленная корневая причина:** Nginx отдаёт `/images/brand/*.webp` с 30-дневным кешированием в браузере:
  ```http
  expires: Tue, 29 Dec 2026 18:45:40 GMT
  cache-control: public, max-age=2592000, stale-while-revalidate=86400
  ```
  Поскольку URL изображения (`/images/brand/ms-auto-logo.webp`) не менялся при замене файла, любой браузер, открывавший сайт до V3, продолжает отдавать старый логотип из локального browser cache до истечения 30 дней.
- **Решение (без отключения глобального кеширования):** созданы версионированные статические файлы:
  - `public/images/brand/ms-auto-logo-v5.webp`
  - `public/images/brand/ms-auto-logo-light-v5.webp`
  - `public/images/brand/ms-auto-logo-dark-v5.webp`
  - `public/images/brand/ms-auto-mark-v5.webp`
  - `public/images/ms-auto/og-ms-auto-v5.webp`
  Обновлены `config/site.php`, `BrandLogo.vue` (включая автообновление legacy-значения `SITE_LOGO=/images/brand/ms-auto-logo.webp` из production `.env`), `SeoHead.vue`, `resources/views/app.blade.php` (`?v=5` на favicons и manifest) и `public/site.webmanifest`.
- **Побочное наблюдение на production:** в `Set-Cookie` live-сервера по-прежнему фигурирует `m-s-auto-sales-llc-session`, так как в production `.env` остаётся `APP_NAME="M S Auto Sales LLC"` (рекомендуется обновить `APP_NAME="M S Auto Sales"` при следующем деплое).

---

## 3. Изменения в Cookie Consent Banner
- Файлы: `resources/js/Components/CookieConsentBanner.vue`, `resources/css/app.css`.
- Изменена **исключительно визуальная часть** — `privacyConsent.js`, сохранение `ms_auto_privacy_preferences`, передача `attribution`, GPC, `fbq('consent', ...)`, очистка маркетинговых cookies и focus trap остались без изменений.
- Убраны остатки старой тёмно-синей палитры (`rgb(10 19 34 / 0.68)` → `rgb(39 39 36 / 0.58)`), скруглённые бейджи и V2-типографика.
- Добавлены: иконка щита, чёткая иерархия, равноправные кнопки `Accept All` и `Reject Optional` + `Customize`, кастомные toggle-переключатели в настройках, безопасный нижний отступ на мобильных (`padding-bottom: 76px`) без конфликта со sticky action bar и 0 overflow на `320px/390px`.

---

## 4. Демонстрационный автомобиль Toyota Camry SE (`#MS-DEMO-001`)
- Файлы: `database/seeders/DemoCamryVehicleSeeder.php`, `app/Console/Commands/DemoVehicleCommand.php`, `public/images/ms-auto/demo-2022-toyota-camry-se.webp` (и `-800.webp`).
- Характеристики строго по ТЗ: `2022 Toyota Camry SE`, `2.5L 4-Cylinder`, `8-Speed Automatic`, `FWD`, `Gasoline`, `Silver` / `Black`, demo price `$21,900`, demo mileage `38,500 miles`, stock number `MS-DEMO-001`, `vin = null`.
- Изображение: реальная фотография в естественном освещении `File:2022 Toyota Camry SE Standard Package in Celestial Silver Metallic, Front Left, 08-06-2022.jpg` автора `Elise240SX` (Wikimedia Commons, **CC BY-SA 4.0**), конвертирована в WebP (`1200×566` и `800×378`), без чужого брендинга дилеров, без читаемого VIN и без AI-артефактов; публичная атрибуция выведена в баннере на VDP и зафиксирована в `ASSET_MANIFEST.md`.
- Идемпотентность и безопасность:
  - Повторный запуск `php artisan app:demo-vehicle seed` не создаёт дубликатов (`updateOrCreate` по `MS-DEMO-001`).
  - Полностью заблокировано в `production` (`RuntimeException`); существующие ограничения `MsAutoLaunchInventorySeeder`, `VehicleSeeder` и `DatabaseSeeder` не ослаблены.
  - Однокомандное отключение после получения реальных машин: `php artisan app:demo-vehicle clear` (удаляет только `MS-DEMO-001`, не затрагивая реальные записи).
  - На карточке и VDP запись явно обозначена как `Demo Preview` / `Illustrative demonstration listing`, а в JSON-LD на VDP отключён коммерческий `schema.org/Offer` `InStock`.

---

## 5. Исправление Warranty (`Before You Complete Your Purchase`) и проверка policy-страниц
- Файлы: `resources/js/Pages/BuyerInformation.vue`, `resources/css/app.css`.
- Причина дефекта: `.buyer-process-layout` использовал 2-колоночный CSS Grid (`1.15fr 0.85fr`), но содержал только один дочерний элемент после удаления V2-иллюстрации.
- Исправление: в правую колонку добавлена содержательная панель **Document Checklist (`What to review before signing`)** со списком документов к проверке перед подписанием (адаптирована отдельно для Warranty и Guarantee), прямым телефоном, часами работы, кнопкой `Ask Our Team` и ссылкой на парную политику.
- Проверены `PrivacyPolicy.vue`, `CookiePolicy.vue`, `Terms.vue` и `LegalPageLayout.vue` — пустых колонок и незавершённых grid-ячеек не обнаружено. Утверждённые условия `90-day / 3,000-mile limited warranty` и `72-hour / 250-mile guarantee` сохранены без расширения обязательств.

---

## 6. Автоматическая загрузка Google Maps
- Файл: `resources/js/Components/MapEmbed.vue` (используется на Home, About через `LocationSection.vue` и на Contact).
- Поведение:
  - Как только настройки приватности разрешают внешний контент (после `Accept All` или при сохранённом согласии), интерактивная карта `https://www.google.com/maps?q=2423%20Ave%20I%2C%20Scottsbluff%2C%20NE%2069361&output=embed` загружается **автоматически** без ручного клика `Load Google Map` (`loading="lazy"`, `width="600" height="400"`, `CLS = 0`).
  - При явном отказе пользователя (`Reject Optional`) или активном `Sec-GPC` / `navigator.globalPrivacyControl` автозагрузка не обходит отказ — отображается компактная карточка приватности с возможностью загрузить карту вручную или открыть Google Maps / Directions.
  - Под активной картой выведена панель с адресом, ссылкой `Open in Google Maps` и `Get Directions`; при сетевой ошибке срабатывает безопасный fallback.

---

## 7. Что добавлено на Home (`resources/js/Pages/Home.vue`)
- Выразительная компактная дилерская шапка с ключевыми фактами (`Direct Purchase Only`, часы работы, `English & Español support`, кнопка `Ask a Question` и карточка `Visit M S Auto Sales`).
- Быстрые категорийные чипы (`All Vehicles`, `Sedans`, `SUVs`, `Trucks` и т.д.) с реальными счётчиками из БД, ведущие в отфильтрованный `/inventory`.
- Балансировка блока инвентаря при наличии 1 автомобиля (горизонтальная витринная карточка `.vehicle-card.is-featured-single` на desktop, компактный стек на mobile).
- Содержательный блок `About M S Auto Sales` с реальным фото `2021 Ford F-150` + полной публичной CC BY 3.0 атрибуцией и переходами на `/about` и `/our-team`.
- Компактная полоса условий покупки (Direct Purchase, Limited Warranty, 72-Hour Guarantee).
- Секция `Customer Reviews` (`GoogleReviewsSection.vue`) и `Visit Our Dealership` (`LocationSection.vue`) с автозагружаемой картой.

---

## 8. Что добавлено на About Us (`resources/js/Pages/About.vue`)
- Отдельная редакционная шапка с локальной карточкой фактов (адрес, часы, Direct Purchase Only, языки).
- Развёрнутый локальный блок `How shopping at our Ave I location works` + заметка для приезжих покупателей и 2 реальные дневные фотографии в WebP:
  - `real-jeep-grand-cherokee.webp` (CC0 1.0 Public Domain)
  - `real-subaru-outback.webp` (2022 Subaru Outback Wilderness, Gold Pony, CC BY 3.0 с публичной атрибуцией в `<figcaption>`).
- 4 карточки `What We Offer` (только подтверждённые направления: pre-owned vehicles, прямой локальный контакт, English/Español поддержка, письменная документация — без выдуманного сервиса/ремонта/доставки).
- 5-шаговый процесс `How to Purchase` (Browse → Review → Contact → Confirm → Complete).
- Контрастный блок `Warranty & Guarantee` со ссылками на `/warranty` и `/guarantee`.
- Превью 4 сотрудников восстановленной команды с кнопкой `Meet All 8 Team Members` → `/our-team`.
- Финальный локальный блок `Visit M S Auto Sales` с автозагружаемой Google Map.

---

## 9. Исследование и реализация Google Reviews
- **Проверенный Google Business Profile:** `M S Auto Sales`, `2423 Ave I, Scottsbluff, NE 69361, USA`, Place ID `ChIJi58Zc8lRZYcRRYAt-SjbvPU`, ссылка `https://www.google.com/maps/place/?q=place_id:ChIJi58Zc8lRZYcRRYAt-SjbvPU`.
- **Выбранная архитектура:** серверный `App\Services\Google\GoogleReviewsService` на базе **Google Places API (New)** (`GET https://places.googleapis.com/v1/places/{placeId}` с `X-Goog-FieldMask: id,displayName,rating,userRatingCount,googleMapsUri,reviews`):
  - Краткосрочное кеширование в `Cache` (`GOOGLE_REVIEWS_CACHE_TTL=1800`, 30 мин) без постоянного хранения чужих отзывов в БД (соответствие политикам Google Places).
  - API-ключ используется только на сервере и никогда не попадает в HTML/JS/Inertia или логи.
  - Настраивается через `.env`:
    ```env
    GOOGLE_REVIEWS_ENABLED=false
    GOOGLE_PLACES_API_KEY=
    GOOGLE_PLACES_PLACE_ID=ChIJi58Zc8lRZYcRRYAt-SjbvPU
    GOOGLE_REVIEWS_MIN_RATING=1
    ```
- **Fallback:** без API-ключа или при ошибке API отображается компактная честная карточка `Customer Reviews` со ссылкой `Read More Reviews on Google` на подтверждённый профиль Google Maps (без фальшивых звёзд и придуманных отзывов).
- **Доступы и расходы для активации:** потребуется проект Google Cloud с включённым billing и **Places API (New)** (`Place Details — Enterprise + Atmosphere` SKU для поля `reviews`, ~\$0.025/запрос после ежемесячного бесплатного лимита Google Maps Platform; при кешировании 30 мин это ~1 440 запросов/мес ≈ \$36/мес без учёта free tier, либо ~\$0–\$15/мес при увеличении TTL или бесплатном пороге). Рекомендуется ограничить ключ по IP production-сервера и по API (`Places API (New)`).

---

## 10–12. Решения из референсов, дополнительные находки и улучшения
- Подробное сравнение с `billsusedcarsma.com` и `smithssales.net` приведено в [AUTOSHOP_REFERENCE_COMPARISON_V5.md](AUTOSHOP_REFERENCE_COMPARISON_V5.md).
- **Дополнительные дефекты, найденные и исправленные в ходе V5:**
  1. Наследственный селектор `.buyer-process li > span` окрашивал пункты нового чеклиста документов в 28px display-шрифт — изолирован правилом `.buyer-checklist li > span`.
  2. На `320px` одиночная карточка и кнопка `Read More Reviews on Google` давали 3–13px горизонтального переполнения — устранено адаптивным переносом и отступами (`0px` overflow на `320px–1920px`).
  3. В `.env.example` оставался `MAIL_FROM_NAME="M S Auto Sales LLC"` — очищен до `"M S Auto Sales"`.
  4. В `InventoryController` фильтр `transmission=automatic` расширен так, чтобы корректно находить как `automatic`, так и `8-Speed Automatic`.

---

## 13. Результаты тестирования (V5)

| Команда | Результат | Детали |
|---|---|---|
| `./vendor/bin/pint --dirty --test` | **PASS** | 0 замечаний |
| `php artisan test` | **PASS** | **91 тест, 1 443 assertions** (включая 6 новых тестов `GoogleReviewsAndDemoVehicleTest`: идемпотентность и production-блок demo Camry, поиск `#MS-DEMO-001`, mock/error/fallback Google Reviews, проверка `-v5.webp`) |
| `npm test` | **PASS** | **11/11** (Meta Pixel, CAPI, deferred Advanced Matching, GPC, consent, US phone mask, `ContactLeadSource`, pending attribution) |
| `npm run build` | **PASS** | Vite 8.4.0 (0.88s), `Finance`/`TradeIn` исключены |
| `npm run test:e2e` | **PASS** | **17/17 Playwright-тестов** (новый Cookie Banner desktop/mobile/settings, Accept/Reject, автозагрузка Google Maps + fallback при отказе, 1–2px скролл Header, 8 профилей Our Team 4/2/1, 8 ширин `320–1920px`, Demo Camry Inventory/VDP/single-photo gallery/`More Info`/Inquiry modal, `-v5.webp` логотипы, исправленная Warranty, Reviews fallback, About, Contact, мобильное меню) |
| `bash -n deploy && bash -n deployment/remote.sh` | **PASS** | FastCGI buffers `16k / 8 16k / 32k` сохранены |

---

## 14. Lighthouse (V5, локальный `php artisan serve`)

| Страница и профиль | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---:|---:|---:|---:|---:|---:|---:|
| Home (`/`) — Mobile | **92** | **100** | **100** | **100** | 2.6 s | 0 | 70 ms |
| Home (`/`) — Desktop | **100** | **100** | **100** | **100** | 0.6 s | 0 | 0 ms |
| About (`/about`) — Mobile | **94** | **100** | **100** | **100** | 2.5 s | 0 | 60 ms |
| About (`/about`) — Desktop | **99** | **100** | **100** | **100** | 1.0 s | 0 | 0 ms |
| Our Team (`/our-team`) — Desktop | **98** | **100** | **100** | **100** | 1.1 s | 0 | 0 ms |
| Our Team (`/our-team`) — Mobile* | **77** | **100** | **100** | **100** | 5.3 s | 0 | 50 ms |

*\*На локальном `php artisan serve` статика отдаётся без gzip и HTTP/2; на production Nginx с gzip/HTTP/2 бандл уменьшается более чем в 3.5×. Сырые JSON-отчёты сохранены в `artifacts/v5/lighthouse/`.*

---

## 15. Повторный аудит AutoShop Checklist (все 30 пунктов)

*Примечание:* демонстрационная Toyota Camry SE (`#MS-DEMO-001`) **не засчитывается** как реальный подтверждённый Inventory дилера.

| ID | Требование | Статус V5 | Краткое подтверждение / блокер |
|---|---|---|---|
| **1.1** | Реквизиты, домен, телефон, адрес, Maps, без чужих брендов и `LLC` | **PARTIAL** | Локально чисто (`0 LLC`, `-v5.webp`, нет чужих файлов); внешние блокеры: закрытая Google Sheet, отсутствие реальных авто и Meta-ключей, V5 ещё не задеплоен. |
| **1.2** | Обновление статуса/примечаний в Google Sheet | **BLOCKED** | Основная Sheet DEVs требует Google Sign-In; телефон `+1 308-633-1271` подтверждён. |
| **1.3** | Исходники в Git, воспроизводимость и восстановление | **PARTIAL** | Git, миграции, тесты, `deploy`/`deployment/remote.sh` валидны; V5 ожидает разрешения на commit/push/deploy. |
| **2.1** | US dealership UX (information-first, conversion-focused, mobile-first) | **PASS** | Усилены Home, About, Contact, Inventory, Cookie Banner; Home Desktop 100 / Mobile 92, About Mobile 94; 0 overflow на 320–1920px. |
| **2.2** | Ориентир на `dealoneautosales.com` + оригинальный адаптивный дизайн | **PARTIAL** | Оригинальный адаптивный дизайн сверен с `billsusedcarsma.com` и `smithssales.net`; `dealoneautosales.com` недоступен по сети. |
| **2.3** | Обязательные разделы (вкл. Our Team ≥ 8 профилей), header/footer/навигация | **PARTIAL** | Все 11 разделов, 8 профилей Our Team, Header/Footer и мобильное меню работают; требуется финальное подтверждение владельца по составу команды и деплой V5. |
| **2.4** | Часы работы `Mon-Fri 9:00 AM-5:00 PM; Sat-Sun Closed` | **PASS** | Единообразно в Header, Footer, Home, About, Contact, VDP, Warranty/Guarantee и JSON-LD `AutoDealer`. |
| **2.5** | `90-day / 3,000-mile limited warranty` и `72 hours / 250 miles guarantee` | **PASS** | Точно соблюдены на `/warranty`, `/guarantee`, Home, About, VDP, Footer; исправлена пустая правая колонка `Before You Complete Your Purchase`. |
| **2.6** | Без Financing; `Direct Purchase Only - Full Payment Required at Time of Sale.` | **PASS** | `/finance` → HTTP 410; предупреждение в формах и на страницах; 0 совпадений по запрещённой терминологии. |
| **2.7** | Без отдельной страницы Trade-In | **PASS** | `/trade-in` → HTTP 410; 0 упоминаний в публичном UI. |
| **2.8** | Без шаблонных текстов, AI-меток, черновых юркомментариев | **PASS** | Естественные тексты, 8 уникальных биографий команды, 0 длинных тире `—`/`–`, 0 `LLC`. |
| **2.9** | Натуральные изображения WebP без AI-артефактов; лицензии | **PASS** | 8 WebP-портретов Our Team + 4 реальных фото Wikimedia Commons в WebP (F-150 CC BY 3.0, Grand Cherokee CC0, Outback CC BY 3.0, demo Camry SE CC BY-SA 4.0) с публичными атрибуциями. |
| **3.1** | Импорт реальных машин (`Our Price`, пробег из таблицы) | **BLOCKED** | Технически готов; демо Camry `#MS-DEMO-001` заблокирована в production и не является реальным каталогом. |
| **3.2** | Собственный stock number с `#` | **PARTIAL** | Проверено на `#MS-DEMO-001` / `MS-DEMO-001`; ожидается импорт реальных авто. |
| **3.3** | Без VIN, Carfax, аварий; пробег только из таблицы | **PARTIAL** | `vin` скрыт в коде/API/лидах/JSON-LD, чужие VIN удалены; реальные фото площадки ещё не проверены. |
| **3.4** | Длинное описание за `More Info / Extend Info`; чистые характеристики | **PARTIAL** | Проверено в Playwright на `2022 Toyota Camry SE`; ожидаются реальные описания дилера. |
| **3.5** | Галерея, карточка, pop-up форма, без тяжёлых видео | **PARTIAL** | Однофотографичная галерея, lightbox, Vehicle Inquiry pop-up и отсутствие `.mp4` проверены; ожидаются реальные многофотографичные авто. |
| **4.1** | Contact и Vehicle Inquiry в pop-up | **PASS** | Проверено в Playwright на desktop и mobile. |
| **4.2** | UseBasin через серверный proxy + проверка доставки | **PARTIAL** | Proxy, `ContactLeadSource` (0 HTTP 422), CSRF/honeypot/throttle проверены на mock; живая доставка требует production endpoint и разрешения. |
| **4.3** | Обязательный `Preferred contact language` (`English` / `Español`) | **PASS** | Проверено в UI, backend и PHPUnit. |
| **4.4** | Обязательный Email + US phone mask на всех сайтах | **PASS** | Проверено в Node unit-тестах, PHPUnit и Playwright. |
| **4.5** | Кликабельные Call buttons с учётом конверсии | **PARTIAL** | `tel:+13086331271` + `trackPhoneLead()` → Meta `Call` проверены в коде; живое срабатывание ждёт `META_PIXEL_ID`. |
| **5.1** | Meta Pixel + CAPI + `capi.php` | **BLOCKED** | Код и 30+ автотестов полностью готовы; внешние блокеры: нет `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN`. |
| **5.2** | События, `fbc`/`fbp`, Advanced Matching, дедупликация `event_id` | **PARTIAL** | Подтверждено в PHPUnit + Node тестах; живая проверка в Events Manager ждёт ключей. |
| **5.3** | Рекламный переход (desktop/mobile), отсутствие HTTP 502 и ошибок cookie | **PARTIAL** | `attribution`, `ms_auto_privacy_preferences` и FastCGI `16k / 8 16k / 32k` сохранены; живая проверка после деплоя и активации ключей. |
| **5.4** | Сверка с исправленной версией Selective Wheels после 15.11 | **PASS** | Все исправления Selective Wheels (attribution, deferred `fbq('init')`, FastCGI buffers, `capi.php`, `Mail::queue`, GPC) сохранены. |
| **6.1** | Проверка страниц, ссылок, Maps, меню, форм, галерей, цен на desktop/tablet/mobile | **PARTIAL** | Полная локальная проверка V5 и скриншоты в `artifacts/v5/screenshots/`; реальные цены и фото авто ожидают импорта. |
| **6.2** | Ключи, DNS, HTTPS, сервер, деплой, восстановление | **PARTIAL** | Локальный стек, build и скрипты деплоя PASS; требуется деплой V5, обновление production `APP_NAME` и реальные ключи. |
| **6.3** | Финальный аудит на запрещённые сведения, клише, чужой бренд и ошибки рекламы | **PASS** | Полный прогон `DealerRedesignTest` + 91 PHPUnit + 11 Node + 17 Playwright PASS, 0 нарушений. |
| **6.4** | Обновление Google Sheet и отчёт Лео | **BLOCKED** | Требуется доступ к Google Sheet DEVs и разрешение владельца на деплой. |

**Итог по 30 пунктам:** **12 PASS**, **14 PARTIAL**, **4 BLOCKED**, **0 FAIL**.

---

## 16. Оставшиеся согласованные внешние блокеры
1. Реальные автомобили дилера (`Our Price`, подтверждённый пробег, реальные фото площадки).
2. Рекламные credentials (`META_PIXEL_ID`, `META_CAPI_ACCESS_TOKEN`) и опциональный `GOOGLE_PLACES_API_KEY` для живого блока Google Reviews.
3. Финальное подтверждение владельца по 8 профилям Our Team и полным текстам Warranty/Guarantee.
4. Доступ к закрытой Google Sheet DEVs, разрешение на commit/push/deploy V5 и обновление `APP_NAME="M S Auto Sales"` в production `.env`.

---

## 17. Готовность к деплою
- **V5 Code & Visual Acceptance:** **GO** — все визуальные и функциональные замечания V5 устранены и подтверждены 91 PHPUnit + 11 Node + 17 Playwright тестами, Lighthouse (Home Desktop 100 / About Desktop 99 / About Mobile 94) и визуальным просмотром скриншотов `artifacts/v5/screenshots/`.
- **Full Commercial & Advertising Launch:** **CONDITIONAL / NO-GO** до снятия внешних блокеров (реальный каталог, Meta-ключи и отдельное разрешение на push/deploy).

---

## 18. Дополнения V5 Final Polish (по итогам просмотра скриншотов)

1. **Home Hero (`resources/js/Pages/Home.vue`, `resources/css/app.css`):**
   - Первый экран усилен реальной дневной WebP-фотографией `2021 Ford F-150` (`real-ford-f150.webp`, CC BY 3.0 с публичной атрибуцией) в компактной правой карточке вместе со строкой адреса, часов работы и `Get Directions` (без полноэкранного AI-баннера и без вымышленного здания дилера). В блоке `About` ниже на главной использовано отдельное реальное фото `2022 Jeep Grand Cherokee Summit` (CC0), чтобы фотографии не дублировались.
2. **Увеличенный Header Logo на desktop (`resources/css/app.css`):**
   - Высота логотипа `.header-logo .brand-logo img` на desktop увеличена с `48px` до `60px` при сохранении фиксированной высоты `.header-inner` (`70px`), стабильного CSS sticky Header (0px смещения на 1–2px скролле) и версионированных URL `-v5.webp`.
3. **Убраны публичные упоминания «демо» + исправлены кнопки фильтра в каталоге + проверка на 0/1/3/10/15 авто:**
   - С карточки, главной, VDP и текстов `DemoCamryVehicleSeeder` убраны публичные надписи `Demo Preview`, `Illustrative demonstration listing`, `Sample Demo Price` и `Catalog layout preview`; при этом `DemoCamryVehicleSeeder` по-прежнему жёстко заблокирован в `production` (`RuntimeException`), а для `MS-DEMO-001` в JSON-LD отключён коммерческий `schema.org/Offer` `InStock`. Под галереей сохранена ненавязчивая атрибуция фото **CC BY-SA 4.0**.
   - Исправлен конфликт со старыми V2-стилями кнопок фильтра в Inventory (`.active-filters` и `.category-chip`): убрано скругление `999px`, исправлен контраст тёмного текста на тёмном фоне (`#ffffff` на `#272724`), добавлены чёткие отступы между строкой активных фильтров и категориями и адаптивная вёрстка на `320–1440px`.
   - При 1 автомобиле на Home и в Inventory карточка не растягивается искусственно, а отображается в сбалансированной 2-колоночной композиции рядом с компактным блоком связи с дилером. На изолированной временной SQLite БД подтверждено корректное отображение и `0px` overflow для **0, 1, 3, 10 и 15 (с пагинацией)** автомобилей (`artifacts/v5/screenshots/inventory-count-{0,1,3,10,15}.png`).
4. **Компактный мобильный Cookie Banner (`320px / 360px / 390px / 430px`):**
   - Уменьшены внутренние отступы, иконка и типографика на мобильных; кнопки `Accept All` и `Reject Optional` размещены в 2 равные колонки на `360–767px` (в 1 колонку на `320px`), `Customize` — во всю ширину ниже; проверено на `320px`, `360px`, `390px` и `430px` с `0px` overflow (`cookie-banner-mobile-{320,360,390,430}.png`).
5. **Google Places API Policies (`app/Services/Google/GoogleReviewsService.php`, `config/services.php`):**
   - Удалено кеширование текста отзывов и рейтинга в `Cache` для строгого соответствия политике «No Caching» Google Maps Platform Terms / Places API Policies (хранится только `place_id` `ChIJi58Zc8lRZYcRRYAt-SjbvPU`, проверено в `GoogleReviewsAndDemoVehicleTest`).
6. **Финальная проверка:** Pint **PASS**, PHPUnit **91/91 (1 444 assertions)**, Node **11/11**, Vite build **PASS**, Playwright E2E **17/17 PASS**, `bash -n deploy && bash -n deployment/remote.sh` **PASS**.
