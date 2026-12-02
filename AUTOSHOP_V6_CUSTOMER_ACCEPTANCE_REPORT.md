# M S Auto Sales — V6 Customer Acceptance Report

**Проект:** M S Auto Sales (`https://msautosales-ne.com/`)  
**Дата:** 30 ноября 2026  
**Ветка:** `master`  
**Область работы:** локальная реализация, браузерная проверка и отчёт. Commit, push, deploy, production-БД, покупка подписок и отправка тестовых заявок в production не выполнялись.

## 1. Итог приёмки

V6 устранена именно как customer-facing доработка, без повторного глобального редизайна и без замены работающей архитектуры Laravel/Inertia/Vue.

- Публичные тексты больше не объясняют внутреннюю публикацию каталога, fixtures, лицензирование или состояние разработки.
- Подписи Wikimedia, demo/editorial captions и технические комментарии удалены из публичных композиций; происхождение сохранено в `ASSET_MANIFEST.md`.
- Home и About получили разные собственные WebP-сцены; фотография Camry заменена проектным preview-изображением.
- Camry реализована через стандартные `Vehicle`, `VehicleMake`, `VehicleModel` и `VehicleImage`, но остаётся неактивной и доступна только в закрытом preview.
- Home, About, Our Team, Inventory, Warranty, Guarantee и Contact имеют разные, законченные композиции без декоративных карточек с повтором названия/адреса.
- Google Reviews технически готовы к live-данным Places API, но фактическое отображение реальных отзывов **BLOCKED** отсутствующим API key/billing. При отсутствии данных большая пустая секция не выводится.
- Визуальная матрица 8 страниц на 6 ширинах проверена реальным Chromium: 320, 390, 768, 1024, 1440 и 1920 px, без горизонтального overflow.

## 2. Неполные обязательные исходники

| Источник из задания | Состояние | Последствие |
|---|---|---|
| `AUTOSHOP_CHECKLIST.md` | Прочитан и повторно проверен | Полная таблица 30 требований приведена ниже. |
| `AUTOSHOP_FINAL_CHECKLIST_V4.md` | Доступен | Использован для проверки сохранённых функций и прежних блокеров. |
| `AUTOSHOP_V5_IMPROVEMENTS_REPORT.md` | Доступен | Использован как baseline V5. |
| `AUTOSHOP_REFERENCE_COMPARISON_V5.md` | Доступен | Сравнение повторено живым браузером. |
| `audit.pdf` | **Отсутствует в репозитории и вложении** | Нельзя подтвердить замечания, которые существуют только в PDF. |
| Последние скриншоты владельца | **Не приложены** | Нельзя выполнить попиксельное сравнение с последним owner markup. |

Отсутствие двух последних источников не скрывалось и не заменялось предположениями.

## 3. Публичные фотографии и лицензии

### Выполнено

- Удалены публичные `figcaption` с формулировками `Illustrative`, `not a current listing`, Wikimedia, автором, лицензией и описанием обработки.
- Attribution-required Ford и Subaru сохранены в репозитории и манифесте, но V6 их публично не рендерит.
- CC0 Jeep используется только в секции `Shopping With Us` и не требует публичной подписи.
- Home Hero, Home About, About Hero и закрытая Camry не повторяют друг друга.
- Все новые растровые материалы сохранены в WebP с явными размерами.

### Новые V6 assets

| Файл | Использование | Статус |
|---|---|---|
| `public/images/ms-auto/v6-home-hero.webp` | Компактный Home Hero | Проектный AI-assisted asset, визуально проверен. |
| `public/images/ms-auto/v6-home-about.webp` | Home About preview | Отдельная сцена, не карточка продаваемого автомобиля. |
| `public/images/ms-auto/v6-about-shopping.webp` | About hero | Покупатели показаны со спины и не выдаются за сотрудников. |
| `public/images/ms-auto/demo-2022-toyota-camry-se.webp` | Только закрытый catalog preview | Серебристая Camry SE; публичный каталог её не показывает. |

### Режим генерации и prompt set

Использован встроенный OpenAI image generation mode. Финальные промпты задавали:

1. Home Hero: три чистых pre-owned автомобиля на открытой площадке Небраски утром, серебристый седан на переднем плане, тёмно-синий SUV и белый pickup, свободное место слева, без здания, вывесок, читаемых номеров и текста.
2. About Hero: двое покупателей со спины рассматривают тёмный SUV, натуральное освещение, без дилерской вывески и вымышленного здания.
3. Home About: белый SUV и синий седан рядом на естественной открытой площадке, без текста и брендинга дилера.
4. Catalog preview: factory-accurate silver 2022 Toyota Camry SE, front-left inventory view, корректная эмблема Toyota и пропорции кузова.

Перед конвертацией проверялись геометрия кузова, колёса, зеркала, свет, эмблемы, отражения, signage, номера, текст и явные AI-артефакты. Полное происхождение зафиксировано в `ASSET_MANIFEST.md`.

## 4. Закрытый Toyota Camry catalog preview

### Реализация

- `CatalogPreviewVehicleService` идемпотентно создаёт Make, Model, Vehicle и единственное `VehicleImage`.
- Stock: `MS-DEMO-001`; slug: `2022-toyota-camry-se-ms-demo-001`.
- Vehicle остаётся `is_active=false`, `published_at=null`; публичные Home, Inventory и VDP его не видят.
- Preview использует те же Home, Inventory, `VehicleCard`, filters, search, VDP, gallery и specification components, что и production-каталог.
- Preview имеет один общий page-level notice; декоративных demo-бейджей в каждой карточке нет.
- Preview выдаёт `noindex,nofollow` и не позволяет отправить вымышленную заявку.
- Доступ закрыт 32+ character token, throttle `30/min`, неверный/отсутствующий token возвращает 404. После успешной проверки token удаляется из URL и доступ сохраняется в серверной session.
- Production restriction у `DemoCamryVehicleSeeder` не ослаблена.

### Настройка владельцем сервера

В production `.env` задать собственный случайный token, не сохранять его в Git и не пересылать в публичных каналах:

```dotenv
CATALOG_PREVIEW_ENABLED=true
CATALOG_PREVIEW_TOKEN=<RANDOM_SECRET_AT_LEAST_32_CHARACTERS>
```

Затем:

```bash
php artisan config:clear
php artisan app:catalog-preview install
```

Открыть один раз:

```text
https://msautosales-ne.com/catalog-preview?preview_token=<TOKEN>
```

После проверки или получения реального автомобиля:

```bash
php artisan app:catalog-preview remove
```

Команда никогда не печатает реальный token. Подтверждены: Home preview, Inventory grid, поиск `#MS-DEMO-001`, Sedan filter, цена, пробег, stock, More Info, однофотографичная gallery, VDP и disabled preview inquiry modal.

## 5. Google Reviews

### Фактическое состояние

**Live status: BLOCKED.** Реального `GOOGLE_PLACES_API_KEY` в доступной конфигурации нет, billing не подтверждён. Mock-тест доказывает контракт приложения, но не считается подтверждением live-отзывов.

При отсутствии ключа или при API error сервис возвращает безопасное пустое состояние, а Vue-компонент вообще не выводит большую review-секцию. Ссылка на Google остаётся в завершённом location/contact block.

### Что реализовано

- Использован существующий `GoogleReviewsService`; параллельная интеграция не создавалась.
- Server-side Places API (New), endpoint `places.googleapis.com/v1/places/{placeId}`.
- Запрашиваются только `id,displayName,rating,userRatingCount,googleMapsUri,reviews`.
- До 5 реальных reviews, общий rating/count, автор, avatar при наличии, stars, текст, relative date, ссылка на конкретный review и Google Maps attribution.
- Добавлено пояснение: reviews показаны в Google relevance order, rating filter не применяется.
- API key не передаётся в JS и проверяется тестом на отсутствие утечки.
- Rating/review text не кешируются и не сохраняются в БД. Сохраняется только разрешённый Place ID.
- Legacy persistent sync отключён явным сообщением вместо сохранения Google review content в `google_reviews`.
- Тесты покрывают: no key, корректный API response и API error.

Официальная документация: [Place Details New](https://developers.google.com/maps/documentation/places/web-service/place-details), [Places policies and attributions](https://developers.google.com/maps/documentation/places/web-service/policies), [Places pricing](https://developers.google.com/maps/billing-and-pricing/pricing).

### Вариант A — Places API (реализован и рекомендован для текущего кода)

1. В [Google Cloud Console](https://console.cloud.google.com/) создать отдельный project для M S Auto Sales.
2. Подключить billing account.
3. В API Library включить **Places API (New)** (`places.googleapis.com`).
4. Создать отдельный server API key.
5. Application restriction: IP addresses, разрешить только публичный IPv4/IPv6 production VPS. Для server-side запроса не использовать HTTP referrer restriction.
6. API restriction: только Places API (New). Официальная инструкция: [API key restrictions](https://docs.cloud.google.com/api-keys/docs/add-restrictions-api-keys).
7. Настроить budget alerts и quota.
8. В production `.env`:

```dotenv
GOOGLE_REVIEWS_ENABLED=true
GOOGLE_PLACES_API_KEY=<SERVER_SIDE_RESTRICTED_KEY>
GOOGLE_PLACES_PLACE_ID=ChIJi58Zc8lRZYcRRYAt-SjbvPU
```

9. Выполнить `php artisan config:clear` (или штатную production config cache command) и проверить Home без вывода ключа в HTML/JS/log.

**Стоимость на 30.11.2026:** запрос поля `reviews` относится к `Place Details Enterprise + Atmosphere`: первые 1,000 successful requests/month free, затем `$25.00 / 1,000` до 100,000 monthly events; следующие tiers дешевле. Текущий server-side вызов выполняется при каждом server render Home и не кешируется из-за Google policy. Например, 5,000 Home renders/month означают ориентировочно 1,000 free + 4,000 paid = `$100/month`, до налогов и с учётом изменения тарифов. Поэтому quota/budget обязательны.

### Вариант B — Google Business Profile API

Возможен только при авторизованном owner/manager доступе к verified Google Business Profile. Требуются:

- профиль verified и active 60+ days;
- официальный сайт в профиле;
- Google Cloud project внутри Organization;
- заявка и approval на Business Profile APIs;
- OAuth 2.0 consent/client и scope `https://www.googleapis.com/auth/business.manage`;
- получение account/location IDs и `accounts.locations.reviews.list`.

Преимущество: API возвращает полный paginated list, average rating и count для управляемой verified location. Недостаток: approval/OAuth/refresh-token lifecycle значительно сложнее простого Place ID. Источники: [GBP prerequisites](https://developers.google.com/my-business/content/prereqs), [OAuth](https://developers.google.com/my-business/content/implement-oauth), [reviews.list](https://developers.google.com/my-business/reference/rest/v4/accounts.locations.reviews/list).

Этот вариант не реализован без подтверждённого owner access и не должен добавляться параллельно Places API без решения владельца.

### Вариант C — авторизованный widget

Подписки не приобретались.

| Решение | Текущие публичные условия | Ограничения |
|---|---|---|
| Elfsight Google Reviews | Free: 1 widget/200 views/month с branding. Basic: `$6/month` или `$60/year`, 5,000 views, 3 widgets. Pro: `$12/month` или `$120/year`, 50,000 views. | Внешний script, account, vendor privacy/terms; при превышении view limit widget временно отключается. [Pricing](https://elfsight.com/google-reviews-widget/pricing/) |
| Trustindex | Free package доступен; paid Single: `$65/year`, 1 company, unlimited widgets/views/reviews; Pro `$125/year`; Ultimate `$349/year`. | Нужен account и подключение public Google Business Profile; внешний async script и vendor terms. [Pricing](https://www.trustindex.io/prices/) |

Для текущего брендированного Vue layout Places API лучше контролируется кодом, но при ожидаемом трафике выше бесплатного лимита Trustindex Single может быть дешевле. Финальный выбор требует разрешения владельца и проверки privacy/cookie условий внешнего script.

## 6. Изменения customer-facing страниц

### Home

- Hero: `Find Your Next Car in Scottsbluff`, короткий buyer copy, Browse Inventory, Call и Ask a Question.
- Search расположен сразу после Hero; Featured Vehicles использует стандартный `VehicleCard`.
- About preview: `Your Local Used Car Dealer in Scottsbluff`, один самостоятельный визуал.
- Warranty/Guarantee и Direct Purchase показаны компактно.
- Пустой Google Reviews fallback полностью убран.
- Location/hours/address/phone/map/directions объединены в один завершённый блок.

### About Us

- Hero: одно изображение и короткое представление.
- `Shopping With Us`: image-left/content-right, практичные пункты и Browse Inventory.
- `What We Offer`: компактные подтверждённые возможности без invented services.
- `How to Purchase`: 4 customer steps, не инструкция по устройству сайта.
- Warranty/Guarantee: отдельная тёмная двухкарточная композиция.
- `Meet Our Team`: до 4 записей из конфигурации, CTA `View Our Team`, без фиксированного количества.
- Visit Us: единый contact/map block.

### Our Team

- Сохранены все 8 профилей и все 8 WebP portraits.
- Упрощены биографии; убраны внутренние stock/workflow формулировки там, где они не помогают покупателю.
- Banner больше не содержит повторную logo/address/hours карточку.
- Внешний блокер: имена, должности и portraits всё ещё требуют owner confirmation либо замены фактическими материалами.

### Inventory / VDP

- Inventory banner остаётся компактным; search, filters, categories и results доступны сразу.
- Для одного автомобиля композиция использует карточку + assistance panel, а не дублирование машины.
- VDP показывает фото, price, mileage, stock, specifications, More Info, features и CTA.
- Мобильные grid tracks и длинные CTA исправлены для 320 px.

### Warranty / Guarantee / Contact

- Warranty и Guarantee имеют разные banner variants и чёткие ключевые limits.
- `Before You Complete Your Purchase` заполнен полезным document checklist, а не пустой правой колонкой.
- Contact использует короткий заголовок, три темы обращения, одну dealership details card и карту; соседние блоки не повторяют адрес.

## 7. Сравнение с референсами

Живым Chromium изучены Bill's Used Cars и Smith's Sales: Home, Inventory, Vehicle Details, About, Team, Warranty, Contact и mobile. Скриншоты сохранены в `artifacts/v6/references/`. DealOne Auto Sales повторно возвращал timeout, поэтому его содержимое не выдумывалось.

### Ответы на обязательные вопросы

1. **Почему референсы выглядят коммерческими:** компактный header, ранний каталог/search, понятные vehicle cards, заметная цена/телефон, короткие buyer-oriented тексты, reviews и завершённый visit/contact flow.
2. **Что выглядело техническим в V5:** captions о demo/license, `published inventory`, `confirmed mileage`, объяснение database publication и большой fallback вместо отзывов.
3. **Где была чрезмерная минималистичность:** empty/one-car Inventory, короткий About рядом с двумя высокими фото, повторяемый generic PageBanner, пустая половина process-секции.
4. **Лишние пояснения:** происхождение картинок, internal publishing state, mechanics of listing fields, editorial disclaimers под маркетинговыми изображениями.
5. **Повторы:** logo/name/address/hours card в PageBanner и те же данные рядом; одинаковые внутренние banners; повтор контактов в соседних Contact blocks.
6. **Несбалансированные композиции:** About local section и BuyerInformation process layout. Оба переработаны содержательно.
7. **Отсутствовавшие полезные компоненты:** настоящий защищённый catalog QA path, живые review cards, practical About path, document checklist и page-specific banners. Catalog path и layouts реализованы; live reviews ожидают key.

Из референсов сознательно не переносились Financing, Trade-in, Delivery, чужие отзывы, автомобили, телефоны, история, awards и неподтверждённые promises.

## 8. Тесты и техническая сохранность

| Команда | Результат |
|---|---|
| `./vendor/bin/pint --dirty --test` | **PASS** |
| `php artisan test` | **PASS — 92 tests, 1,568 assertions** |
| `npm test` | **PASS — 11/11** |
| `npm run build` | **PASS — Vite 8.4.0, 610 modules** |
| `npm run test:e2e` | **PASS — 23/23, Chromium, 1.9 min** |
| `bash -n deploy` | **PASS** |
| `bash -n deployment/remote.sh` | **PASS** |

Сохранены FastCGI параметры `16k / 8 16k / 32k`, Meta Pixel/CAPI, shared `event_id`, fbc/fbp, attribution, consent/GPC, UseBasin server proxy, phone mask, required email/language, SEO, sitemap, robots, dynamic inventory, search, filters, gallery и header regression tests.

## 9. Визуальная проверка

Полные страницы Home, Inventory preview, Vehicle Details, About, Our Team, Warranty, Guarantee и Contact сохранены для 320/390/768/1024/1440/1920 px. Cookie Banner сохранён на тех же ширинах. Отдельно сохранены Header, Footer, logo variants, mobile menu, inquiry modal, About sections и все изменённые banners.

- Артефакты V6: `artifacts/v6/screenshots/`
- Референсы: `artifacts/v6/references/`
- Все 48 page/viewport комбинаций прошли `scrollWidth - clientWidth <= 1`.
- Полные длинные screenshots проверены до Footer.
- После принудительной загрузки lazy images screenshots подтверждают Home photography и все 8 Team portraits.
- Отдельный live Google Reviews screenshot **BLOCKED API key**. Вместо fake reviews сохранено доказательство отсутствия пустой секции и наличия компактной Google link в contact/location composition.
- Native Codex browser attachment был недоступен из-за desktop network-policy error; проверка выполнена локальным real Chromium через Playwright, а не DOM-only анализом.

## 10. Полный AutoShop Checklist — 30 требований

`PASS` означает локально полностью подтверждённое требование. `PARTIAL` означает рабочий код с production/owner/data зависимостью. `BLOCKED` означает отсутствие необходимого внешнего доступа или реальных данных. `FAIL` не выставлен ни одному пункту.

| ID | Требование | Статус | Доказательство / фактическое состояние | Оставшийся внешний блокер |
|---|---|---|---|---|
| 1.1 | Реквизиты, домен, телефон, адрес, Maps, feed, фото, цены, keys и Notes; без чужого бренда/LLC | **PARTIAL** | В конфигурации единообразно M S Auto Sales, домен, телефон, адрес, Place ID, hours; тесты запрещают чужие бренды/LLC. | Закрытая Google Sheet, реальный feed, реальные цены/фото и credentials не предоставлены. |
| 1.2 | Обновить status/notes в Google Sheet | **BLOCKED** | Телефон не выдуман и уже задан. | Нет авторизованного доступа к Sheet. |
| 1.3 | Исходники/восстановление и deploy разработчиком | **PARTIAL** | Git, migrations, build и deploy scripts воспроизводимы; bash syntax PASS. | Commit/push/deploy запрещены до owner visual acceptance; VPS recovery не тестировался. |
| 2.1 | US dealer UX: information-first, conversion/mobile-first | **PASS** | Плотный Hero→Search→Inventory→About→Protection→Location; прямые phone/modal CTA; 6-width matrix PASS. | Нет. |
| 2.2 | Оригинальная адаптация DealOne structure | **PARTIAL** | Оригинальная adaptive composition сопоставлена с Bill's/Smith's. | DealOne timeout исключил живое повторное сравнение. |
| 2.3 | Все обязательные страницы, 8 team profiles, header/footer | **PARTIAL** | Маршруты и навигация работают; 8 profiles/portraits, page-specific banners, 23 E2E PASS. | Owner confirmation фактических сотрудников. |
| 2.4 | Утверждённые часы во всех местах и schema | **PASS** | `Mon-Fri 9:00 AM-5:00 PM; Sat-Sun Closed` централизованы и тестируются. | Нет. |
| 2.5 | Warranty 90/3,000 и Guarantee 72/250 без расширения promises | **PASS** | Условия сохранены, тексты ссылаются на written terms/eligibility. | Финальная юридическая проверка владельцем рекомендована. |
| 2.6 | Нет Financing; Direct Purchase notice | **PASS** | Finance 410, терминология запрещена тестом, notice сохранён в UI/forms. | Нет. |
| 2.7 | Нет отдельной Trade-in page | **PASS** | `/trade-in` 410; навигация/бандл не содержат страницы. | Нет. |
| 2.8 | Нет AI/editorial/internal-status copy | **PASS** | Public copy test + ручной аудит; captions и technical fallback удалены. | Нет. |
| 2.9 | Натуральные изображения; реалистичный Team | **PARTIAL** | V6 WebP и 8 portraits визуально проверены, provenance документирован. | Owner confirmation people/materials; AI-assisted nature раскрыта только в manifest/report. |
| 3.1 | Реальный feed, Our Price, dealer mileage/photos | **BLOCKED** | Standard pipeline сохранён; fake Camry изолирована и inactive. | Реальный подтверждённый vehicle/feed не предоставлен. |
| 3.2 | Собственный stock # с `#` | **PASS** | Preview показывает `#MS-DEMO-001`; models/cards/VDP используют stock field. | Реальные stock numbers придут с feed. |
| 3.3 | Не показывать VIN/Carfax/accidents; mileage только dealer data | **PARTIAL** | VIN null в preview, public disclosure sanitizer и tests сохранены. | Нужен реальный feed для фактической сверки каждого авто. |
| 3.4 | Long description за More Info | **PASS** | VDP `details` свёрнут по умолчанию и проверен E2E. | Нет. |
| 3.5 | Gallery и vehicle inquiry popup | **PASS** | Одно изображение работает без пустых thumbnails; production popup сохранён; preview popup явно disabled. | Реальная заявка проверяется после появления реального public vehicle. |
| 4.1 | Contact и vehicle inquiry в popup | **PASS** | Оба modal flows тестируются; no forced scroll. | Нет. |
| 4.2 | UseBasin через server proxy и фактическая доставка | **PARTIAL** | Lead сохраняется до provider call; proxy, idempotency, queue и failure tests PASS. | Production endpoint/delivery нельзя проверять фиктивной заявкой без разрешения. |
| 4.3 | Required Preferred contact language | **PASS** | English/Español required server-side и сохраняется в Lead/provider payload. | Нет. |
| 4.4 | Required email и US phone mask | **PASS** | Backend validation + Node mask tests PASS. | Нет. |
| 4.5 | Click-to-call как conversion | **PARTIAL** | `tel:` links и browser event code сохранены. | Live Meta verification требует Pixel/CAPI credentials. |
| 5.1 | Meta Pixel + CAPI + capi.php | **BLOCKED** | Полная интеграция и tests сохранены. | Нет `META_PIXEL_ID` / `META_CAPI_ACCESS_TOKEN`; live Events Manager недоступен. |
| 5.2 | fbc/fbp, Advanced Matching, event_id dedupe | **PARTIAL** | PHPUnit/Node покрывают shared event ID, payload, consent и retries. | Live browser/server dedupe требует Meta credentials. |
| 5.3 | Ad landing, mobile, no 502/cookie errors | **PARTIAL** | Attribution tests и FastCGI buffers сохранены; header regression PASS. | Production ad URL/DNS/Nginx проверка только после deploy. |
| 5.4 | Selective Wheels corrected baseline | **PASS** | Deferred init, consent/GPC, attribution, CAPI receipt и FastCGI fixes сохранены тестами. | Нет. |
| 6.1 | Полная проверка страниц/ссылок/Maps/forms/gallery/prices/responsive | **PARTIAL** | 92 PHP + 11 Node + 23 E2E; 6-width visual matrix; Camry path PASS. | Live reviews, real inventory и production form delivery ещё внешне заблокированы. |
| 6.2 | Keys, DNS, HTTPS, VPS, deploy, restore | **BLOCKED** | Local build/config/scripts проверены без чтения secrets. | Нет разрешения deploy и доступа к production credentials/infrastructure. |
| 6.3 | Финальный аудит запрещённых данных/чужого бренда/ad errors | **PASS** | Automated public-copy/brand/disclosure tests + diff review; no secrets added. | `audit.pdf` и owner screenshots всё ещё отсутствуют. |
| 6.4 | Обновить Sheet и сообщить Лео | **BLOCKED** | Этот отчёт готов для handoff. | Нет Sheet access и deploy authorization. |

**Итог 30 пунктов:** 14 PASS, 11 PARTIAL, 5 BLOCKED, 0 FAIL.

## 11. Оставшиеся внешние блокеры

1. `audit.pdf` и последние owner screenshots.
2. Реальный подтверждённый vehicle/feed с Our Price, dealer mileage, stock number и собственными photos.
3. Google Cloud billing + restricted Places API key для фактических live reviews.
4. Owner/manager access, если будет выбран Business Profile API.
5. Разрешение на платный widget, если будет выбран Elfsight/Trustindex.
6. Owner confirmation или замена 8 Team profiles/portraits.
7. Production UseBasin delivery test, Meta Pixel/CAPI credentials и Events Manager verification.
8. Google Sheet access, production DNS/HTTPS/VPS checks и отдельное разрешение на commit/push/deploy.

## 12. Deploy status

**Не задеплоено. Не отправлено в Git remote.** Код и визуальные артефакты локально готовы к owner review. Full commercial launch остаётся `CONDITIONAL / NO-GO` до появления реального inventory, live review credentials, рекламных credentials и явного разрешения на production deployment.
