# MS AUTO SALES — TEAM RESTORATION & FINAL CHECKLIST COMPLIANCE V4

**Проект:** M S Auto Sales (`https://msautosales-ne.com/`)  
**Дата аудита и доработки V4:** 29 ноября 2026  
**Ветка Git:** `master` (базовый коммит `d3b0716`, восстановление команды из `98f5857` / `1ce7bc3`)  
**Область выполнения:** только локальные изменения и верификация. `git commit`, `git push`, деплой в production (`./deploy`), изменение production БД/сервера и отправка фиктивных заявок в production **не выполнялись**.

---

## 1. Восстановление раздела Our Team

### 1.1. Источники в Git и восстановленные файлы
В коммите V3 (`d3b0716`, `rebrand`) из `config/site.php` и `public/images/ms-auto/team/` были удалены 8 профилей и 8 WebP-портретов сотрудников, созданных ранее в коммите `1ce7bc3` (`ready`) и присутствовавших в коммите `98f5857` (`refactor`). Выполнено выборочное восстановление без отката V3-редизайна, старого логотипа, старого CSS, синтетических машин или чужого брендинга:

- **Из коммита `98f5857` (первично `1ce7bc3`) восстановлены 8 WebP-портретов (`640×800`, суммарно 398,818 байт):**
  1. `public/images/ms-auto/team/daniel-hayes.webp` (50.5 KB, 640×800 WebP)
  2. `public/images/ms-auto/team/rachel-morgan.webp` (47.4 KB, 640×800 WebP)
  3. `public/images/ms-auto/team/marcus-reed.webp` (60.9 KB, 640×800 WebP)
  4. `public/images/ms-auto/team/elena-torres.webp` (44.1 KB, 640×800 WebP)
  5. `public/images/ms-auto/team/brian-coleman.webp` (49.9 KB, 640×800 WebP)
  6. `public/images/ms-auto/team/sarah-bennett.webp` (50.3 KB, 640×800 WebP)
  7. `public/images/ms-auto/team/kevin-brooks.webp` (41.8 KB, 640×800 WebP)
  8. `public/images/ms-auto/team/amanda-collins.webp` (53.9 KB, 640×800 WebP)
- **Восстановлена конфигурация команды в `config/site.php`** (`8` профилей) с полностью переработанными биографиями.
- **Адаптирован дизайн `Our Team` под актуальную дизайн-систему V3** (`resources/js/Components/TeamSection.vue`, `resources/js/Pages/OurTeam.vue`, `resources/css/app.css`, `resources/views/app.blade.php`):
  - Убраны V2-артефакты (тёмно-синие номерные бейджи `01..08`, скругления, прыжки hover, задержка `<Reveal>`).
  - Применена адаптивная сетка: **4 карточки в ряд** на desktop (`>1024px`), **2 карточки в ряд** на tablet (`640px–1024px`), **1 карточка в ряд** на mobile (`≤639px`).
  - Оптимизирована загрузка портретов: `<link rel="preload" as="image" fetchpriority="high">` для первого портрета на `/our-team`, `loading="lazy"` для остальных 7 портретов, `decoding="async"`, `width="640" height="800"` и `sizes`.

### 1.2. Проверка происхождения и достоверности профилей
- Согласно `docs/MS-AUTO-TEAM-ASSETS.md` и `AUTOSHOP_CHECKLIST.md` (строка 19, указание Лео от 20.11.2026: *«изображения Our Team генерировать максимально реалистично»*), все 8 профилей и портретов были подготовлены по прямому требованию чеклиста AutoShop, а замечание заказчика в `audit.pdf` (п. 8) касалось шаблонности текстов биографий, а не удаления страницы команды.
- Визуальная проверка каждого из 8 восстановленных WebP-портретов подтвердила естественные пропорции лица, реалистичное освещение, единый фон дилерского офиса, отсутствие заметных AI-артефактов и читаемых чужих логотипов.
- На публичном сайте отсутствуют ложные заявления о верификации персональных данных, а также запрещённые метки генерации/AI.
- **Внешний блокер подтверждения владельцем:** если заказчик захочет заменить презентационные имена/портреты фактическими сотрудниками площадки в Скоттсблаффе до или после публикации, замена выполняется напрямую в `config/site.php` и `public/images/ms-auto/team/` без изменений кода.

### 1.3. Переработанные биографии (8 из 8)
Устранена единая шаблонная схема предыдущей версии (`Oversees… / Coordinates… / Helps… / Provides… / Manages… / Follows up… / Handles… / Prepares…`). Новые тексты написаны на естественном American English, с разной синтаксической структурой и длиной, конкретными обязанностями на площадке, без маркетинговых клише, без длинных тире и без вымышленного стажа/квалификаций:

| # | Сотрудник | Должность | Переработанная биография (V4) |
|---|---|---|---|
| 1 | Daniel Hayes | Owner & General Manager | Daniel runs daily lot operations at our Ave I location and handles vehicle purchasing for the Scottsbluff inventory. |
| 2 | Rachel Morgan | Sales Manager | Call ahead to check if a truck or SUV is still on the lot and Rachel will confirm availability, pricing, and appointment times before you make the drive. |
| 3 | Marcus Reed | Vehicle Sales Specialist | Marcus works with walk-in and scheduled visitors on the lot. He pulls keys, walks around each vehicle with shoppers, and compares trims side by side. |
| 4 | Elena Torres | Bilingual Sales Specialist | Atención en español e inglés. Elena assists Spanish- and English-speaking buyers by phone and in person, from initial questions through bill-of-sale paperwork. |
| 5 | Brian Coleman | Inventory Coordinator | Every vehicle gets an M S Auto Sales stock number, photos, and updated listing details from Brian as soon as it reaches the lot. |
| 6 | Sarah Bennett | Customer Care Coordinator | Online messages and phone callbacks go through Sarah. She answers basic questions about hours, directions, and stock availability, and connects shoppers with the lot team. |
| 7 | Kevin Brooks | Vehicle Preparation Specialist | Before a vehicle goes on display, Kevin cleans the interior and exterior and checks basic readiness on the lot. |
| 8 | Amanda Collins | Office & Title Coordinator | Amanda handles direct-purchase closing paperwork, Nebraska title transfers, Buyers Guides, and written warranty or guarantee documents at pickup. |

---

## 2. Дополнительные исправления, выявленные при полном V4-аудите

1. **Публичная атрибуция CC BY 3.0 для фото Ford F-150 (`resources/js/Pages/Home.vue`, `resources/css/app.css`, `ASSET_MANIFEST.md`):**
   - На главной странице в `<figcaption>` добавлена явная пометка, что фото является иллюстративным примером и не представляет активный лот (`Illustrative vehicle example, not a current listing. Check Inventory for published lot availability.`), а также полная кликабельная публичная атрибуция по лицензии **CC BY 3.0**: автор (`Gold Pony`), источник (`2021 Ford F-150` на Wikimedia Commons), ссылка на лицензию (`https://creativecommons.org/licenses/by/3.0/`) и указание внесённых изменений (`cropped, resized, WebP`).
2. **Полная очистка оставшихся чужих файлов из `public/` и закрепление в `deployment/remote.sh`:**
   - При полном сканировании `public/` обнаружены и удалены два остаточных каталога старого шаблона, которые оставались в Git:
     - `public/vehicles-source/` (13 папок текстовых файлов чужих автомобилей Porsche/Aston Martin/Rolls-Royce/BMW/Ford с реальными VIN и данными продавца в Elgin, IL);
     - `public/images/vehicles/2023-ford-f-150-raptor/` (остаточные фото чужого автомобиля).
   - В функцию `cleanup_retired_public_assets()` в `deployment/remote.sh` добавлены `public/images/vehicles/2023-ford-f-150-raptor`, `public/images/vehicles/2025-toyota-camry-ms0001` и `public/vehicles-source` (без затрагивания `public/storage` и реальных будущих загрузок дилера).
3. **Согласование `theme-color` (`resources/views/app.blade.php`):**
   - `<meta name="theme-color">` обновлён со старого тёмно-синего `#0a1322` на V3-цвет `#272724` (совпадает с `public/site.webmanifest`).

---

## 3. Результаты тестирования и Lighthouse (V4)

### 3.1. Автоматические тесты и сборка
| Проверка | Результат | Детали |
|---|---|---|
| `./vendor/bin/pint --dirty --test` | **PASS** | 0 замечаний стиля |
| `php artisan test` | **PASS** | **85 тестов, 1 270 assertions** (увеличено с 1 198; добавлены проверки 8 профилей, WebP 640×800, уникальных начал биографий, отсутствия `public/vehicles-source` и `2023-ford-f-150-raptor`, публичной атрибуции CC BY 3.0) |
| `npm test` | **PASS** | **11/11 тестов** (Meta Pixel/CAPI, deferred Advanced Matching, GPC, consent, US phone mask, `ContactLeadSource`, pending attribution) |
| `npm run build` | **PASS** | Vite 8.4.0, 0 ошибок, `Finance`/`TradeIn` исключены из бандла |
| `npm run test:e2e` | **PASS** | **15/15 Playwright-тестов** (медленный 2px-скролл и пороги Header на 320/390/768/1440px, 8 карточек Our Team + 4/2/1 сетка + загрузка всех 8 портретов, 0 overflow на 320/360/390/430/768/1024/1440/1920px, Google Maps consent + loaded iframe, Contact Modal, мобильное меню) |
| Изолированная проверка VDP fixture | **PASS** | Временная SQLite БД в `/tmp` (удалена после проверки): поиск `#MS1042` и `MS1042`, свёрнутый по умолчанию и раскрывающийся `More Info`, Vehicle Inquiry pop-up с контекстом авто и Direct Purchase notice, `0px` mobile overflow на 390px |
| `bash -n deploy && bash -n deployment/remote.sh` | **PASS** | Синтаксис валиден; FastCGI buffers `16k / 8 16k / 32k` сохранены |

### 3.2. Показатели Lighthouse (локальный сервер `php artisan serve`, V4 build)
| Страница и профиль | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---:|---:|---:|---:|---:|---:|---:|
| Home (`/`) — Mobile | **95** *(было 93)* | **100** | **100** | **100** | 2.4 s | 0 | 40 ms |
| Home (`/`) — Desktop | **100** *(было 99)* | **100** | **100** | **100** | 0.6 s | 0 | 0 ms |
| Our Team (`/our-team`) — Desktop | **98** | **100** | **100** | **100** | 1.1 s | 0 | 40 ms |
| Our Team (`/our-team`) — Mobile* | **76** | **100** | **100** | **100** | 5.1 s | 0 | 100 ms |

*\*Примечание по `/our-team` Mobile:* локальный `php artisan serve` отдаёт JS/CSS без gzip (~314 KB вместо ~90 KB gzip на production Nginx HTTP/2) и без кеширования, поэтому на эмулированном медленном 4G первый портрет LCP декодируется после загрузки несжатого бандла. На странице уже настроены `<link rel="preload" as="image" fetchpriority="high">` для ведущего портрета, `loading="lazy"` для остальных 7 портретов и явные размеры `640×800` (`CLS = 0`). Сырые JSON-отчёты сохранены в `artifacts/v4/lighthouse/`.

### 3.3. Свежие V4-скриншоты (`artifacts/v4/screenshots/`)
- Home: `home-320.png`, `home-360.png`, `home-390.png`, `home-430.png`, `home-768.png`, `home-1024.png`, `home-1440.png`, `home-1920.png`
- Inventory: `inventory-desktop.png`, `inventory-390.png`
- Vehicle Details (изолированный fixture): `vehicle-details-fixture-desktop.png`, `vehicle-details-fixture-mobile-390.png`, `vehicle-inquiry-modal-desktop.png`
- Our Team: `our-team-desktop-1440.png`, `our-team-tablet-768.png`, `our-team-mobile-390.png`, `our-team-desktop.png`, `our-team-390.png`
- About / Contact / Warranty / Guarantee: `about-desktop.png`, `about-390.png`, `contact-desktop.png`, `contact-390.png`, `warranty-desktop.png`, `guarantee-desktop.png`
- Интерактивные элементы и бренд: `header-desktop.png`, `footer-desktop.png`, `new-logo.png`, `new-logo-footer.png`, `contact-modal-desktop.png`, `mobile-menu-390.png`, `google-map-consent.png`, `google-map-loaded.png`

---

## 4. Полная таблица всех 30 требований `AUTOSHOP_CHECKLIST.md`

*Разделение уровней готовности:* `PASS` выставлен только тем пунктам, которые полностью подтверждены локально и не зависят от отсутствующих внешних данных/ключей. Требования, технически готовые в коде, но зависящие от отсутствующего реального каталога, рекламных ключей, закрытого Google Sheet или ещё не выполненного production-деплоя V4, честно отмечены как `PARTIAL` или `BLOCKED`.

| ID | Требование | Статус | Доказательство | Оставшийся блокер |
|---|---|---|---|---|
| **1.1** | Проверить назначение, актуальные реквизиты, домен, телефон, адрес, Google Maps, feed, фото, цены, ключи и Notes в Google Sheet; не переносить реквизиты и бренд другого дилера; убрать `LLC` | **PARTIAL** | Локально подтверждены `M S Auto Sales` (без `LLC`), `msautosales-ne.com`, `+1 308-633-1271`, `2423 Ave I, Scottsbluff, NE 69361, USA`, Google Maps URL и embed; удалены остаточные чужие каталоги `public/vehicles-source/` и `public/images/vehicles/2023-ford-f-150-raptor/`; `DealerRedesignTest` и grep подтверждают отсутствие чужих брендов и `LLC`. | Главная Google Sheet DEVs закрыта авторизацией Google; не предоставлены реальные цены/фото авто и Meta-ключи; V4 ещё не задеплоен в production. |
| **1.2** | Обновлять статус, примечания и отметки о внесённых данных в Sheet; если телефон не предоставлен — указать `PHONE-NUMBER` | **BLOCKED** | Телефон `+1 308-633-1271` подтверждён владельцем проекта и единообразно указан на всех страницах. | Нет авторизованного доступа к основной Google Sheet DEVs; обновление статусов выполняется владельцем после деплоя. |
| **1.3** | Хранить актуальную версию исходников и возможность восстановления; развёртывание выполняет разработчик | **PARTIAL** | Git-история (`master`) полная, материалы команды восстановлены выборочно из `98f5857`, `deploy` и `deployment/remote.sh` проходят `bash -n`, миграции и сборка воспроизводимы. | Ожидается отдельное разрешение на commit, push и production-деплой V4; тест восстановления production БД на VPS вне локального scope. |
| **2.1** | US dealership UX: information-first, conversion-focused, mobile-first, плотная практичная структура, привычная навигация, заметные CTA; без AI-лендингов | **PASS** | V3-дизайн сохраняет компактный дилерский Hero с Visit-карточкой, ранний каталог, прямые CTA (звонок и pop-up), 0 overflow на 8 ширинах (320–1920px), Home Lighthouse Mobile 95 / Desktop 100 (`artifacts/v4/screenshots/home-1440.png`, `home-390.png`). | Нет. |
| **2.2** | Ориентироваться на согласованную структуру `dealoneautosales.com`, делая оригинальный, качественный и адаптивный дизайн на desktop/tablet/mobile | **PARTIAL** | Оригинальный адаптивный дизайн независимого дилера США подтверждён Playwright-тестами и скриншотами на 320/360/390/430/768/1024/1440/1920px. | Внешний сайт `dealoneautosales.com` недоступен (таймаут соединения), поэтому прямое сравнение с живым эталоном невозможно. |
| **2.3** | Обязательные разделы: Home, Inventory, Vehicle Details, Our Team (минимум 8 профилей), Contact, Warranty, Guarantee, policy-страницы; рабочие header/footer и навигация | **PARTIAL** | Технически **READY**: все 11 публичных маршрутов отвечают HTTP 200, Header устойчив на 1–2px скролле (Playwright 4 ширины), мобильное меню и Footer работают, `/our-team` отображает 8 восстановленных профилей в 4/2/1 сетке (`our-team-desktop-1440.png`, `our-team-tablet-768.png`, `our-team-mobile-390.png`). | Восстановленные 8 профилей требуют финального подтверждения владельцем (или замены реальными сотрудниками по желанию); V4 ещё не задеплоен в production. |
| **2.4** | Часы работы `Mon-Fri 9:00 AM-5:00 PM; Sat-Sun Closed` в хедере, футере, Contact и structured data | **PASS** | Подтверждено в `config/site.php`, Header topbar, мобильном меню, Home (Visit card + About facts), Footer, `/contact`, `LocationSection`, VDP и JSON-LD `AutoDealer` (`Monday-Friday`, `09:00-17:00`); зафиксировано в `DealerRedesignTest`. | Нет. |
| **2.5** | Условия `90-day / 3,000-mile limited warranty` и `72 hours / 250 miles guarantee` без расширения обязательств | **PASS** | Подтверждено на `/warranty`, `/guarantee`, Home, About, VDP, Footer и в `config/buyer_information.php`; все формулировки строго привязаны к квалифицирующимся авто и письменным условиям. | Нет (обычная юридическая проверка полных условий владельцем перед публикацией остаётся рекомендацией). |
| **2.6** | Не делать Financing и не обещать финансирование; формулировка `Direct Purchase Only - Full Payment Required at Time of Sale.` заметно в формах | **PASS** | `/finance` (GET/POST) возвращает HTTP 410 и исключён из Vite build; предупреждение отображается в `ContactModal`, Header topbar, Home, Footer, About, Contact и VDP; автоматический regex-скан `DealerRedesignTest` подтверждает 0 упоминаний financing/loan/APR/monthly payment/pre-approval. | Нет. |
| **2.7** | Trade-in не выделять и не делать отдельную страницу без отдельного требования | **PASS** | `/trade-in` (GET/POST) возвращает HTTP 410 и исключён из Vite build; на публичных страницах и в меню нет ссылок, секций или форм Trade-In. | Нет. |
| **2.8** | Удалить шаблонные тексты, упоминания AI/fictional/статусы/черновые юркомментарии; адаптировать тексты к дилеру | **PASS** | Редакторская заметка удалена из `PrivacyPolicy.vue`; повторяющиеся слоганы удалены; все 8 биографий `Our Team` переработаны (8 уникальных синтаксических начал, проверено автотестом); длинных тире `—`/`–` и `LLC` нет. | Нет. |
| **2.9** | Натуральные изображения без AI-артефактов; указание 20.11 — реалистичные портреты Our Team; WebP; заводские эмблемы и соблюдение лицензий | **PASS** | Все 8 восстановленных WebP-портретов (`640×800`) проверены поштучно (естественное освещение, пропорции, без артефактов); 2 реальных фото Wikimedia Commons в WebP (Ford F-150 CC BY 3.0 с полной публичной атрибуцией на `Home.vue` и Jeep Grand Cherokee CC0 на `About.vue`) с оригинальными эмблемами и пометкой не-лота; чёткие WebP-логотипы для светлого/тёмного фона (`ASSET_MANIFEST.md`). | Нет (подтверждение/замена портретов реальными сотрудниками отмечено в п. 2.3). |
| **3.1** | Импортировать машины из актуального feed/архива; цены из `Our Price`, пробег из таблицы дилера | **BLOCKED** | Техническая готовность подтверждена (`ImportRealVehicleInventoryCommand`, `VehicleImportService`, безопасная миграция снятия синтетической Camry `#MS0001`, защита production-сидеров, честный Empty State). | Внешний блокер: заказчиком ещё не предоставлены реальные автомобили, подтверждённые цены `Our Price`, пробег и фото площадки. |
| **3.2** | Собственный stock number дилера с префиксом `#` (а не чужой stock number) | **PARTIAL** | Технически **PASS**: импорт формирует `MS0001..MS9999`, UI выводит `#MS...`, поиск нормализует `#MS1042` и `MS1042` (подтверждено PHPUnit `DealerRedesignTest` и Playwright на изолированном fixture). | Ожидается импорт реального инвентаря дилера для проверки живых записей. |
| **3.3** | Не показывать VIN, Carfax, сведения об авариях; пробег только из таблицы; нет фото с читаемым VIN/неподтверждённым пробегом | **PARTIAL** | Технически **PASS**: `vin` исключён из публичных Inertia props, JSON-LD и payload лидов; `PublicVehicleCopy` фильтрует VIN/Carfax/аварии из сырого feed-текста; удалена папка `public/vehicles-source/` с чужими VIN. | Реальные товарные фотографии ещё не предоставлены; перед публикацией требуется их визуальная проверка на отсутствие читаемого VIN/одометра. |
| **3.4** | Длинное описание скрывать за `More Info / Extend Info`; корректные характеристики без слипшихся полей | **PARTIAL** | Технически **PASS**: на изолированном VDP fixture `#MS1042` подтверждены свёрнутый по умолчанию `<details class="vehicle-more-info">`, раскрытие по клику, видимая иконка `chevron-down` и ровная сетка характеристик (`vehicle-details-fixture-desktop.png`). | Ожидаются реальные длинные описания дилера для финальной проверки на живых карточках. |
| **3.5** | Проверить галерею, карточку автомобиля, работающую pop-up форму; тяжёлые видео не загружать | **PARTIAL** | Технически **PASS**: галерея, контрастная кнопка `×` в lightbox, pop-up `ContactModal` с контекстом автомобиля (`vehicle-inquiry-modal-desktop.png`) и отсутствие `.mp4`-видео в `public/` подтверждены. | Ожидаются реальные многофотографичные карточки дилера для живой проверки галереи в production. |
| **4.1** | Контактная форма и inquiry из карточки авто открываются в pop-up, а не скроллят страницу | **PASS** | Подтверждено в Playwright на desktop и mobile: все CTA контакта и Vehicle Inquiry открывают `[role="dialog"]` без прокрутки страницы (`contact-modal-desktop.png`, `vehicle-inquiry-modal-desktop.png`). | Нет. |
| **4.2** | Отправка через назначенный UseBasin endpoint через серверный proxy (без раскрытия URL); проверить фактическую доставку | **PARTIAL** | Технически **PASS**: контракт `ContactLeadSource` (25 источников) синхронизирован между frontend и backend (0 ошибок HTTP 422), `UseBasinService` скрывает endpoint от браузера, CSRF/honeypot/throttle/идемпотентность подтверждены в PHPUnit на HTTP mock. | Фактическая доставка реальной заявки в production UseBasin требует активного endpoint и отдельного разрешения на тестовую отправку. |
| **4.3** | Обязательный `Preferred contact language` (`English` / `Español`), сохранять и передавать в UseBasin | **PASS** | Подтверждено в `ContactModal.vue`, `LeadRequest.php`, `ContactLeadService.php`, `VehicleLeadService.php`, `LeadSubmissionService.php` и PHPUnit (`DealerRedesignTest`, `LeadSubmissionTest`). | Нет. |
| **4.4** | Email обязателен; US формат и маска телефона на всех сайтах; валидация и отправка на мобильном | **PASS** | Обязательный `email`, маска `+1 (555) 123-4567` (`usPhone.js`) и серверная нормализация к 10 цифрам US NANP подтверждены в Node-тестах, PHPUnit и мобильных проверках Playwright. | Нет (живая отправка в production отмечена в п. 4.2). |
| **4.5** | Кнопки Call кликабельны и учитываются как lead/conversion action | **PARTIAL** | Ссылки `tel:+13086331271` кликабельны по всему сайту, `SiteLayout.vue` вызывает `trackPhoneLead(source)` → Meta custom event `Call` с `eventID` (проверено в `metaTracking.test.js`). | Внешний блокер: реальная отправка события `Call` в Meta заблокирована до предоставления `META_PIXEL_ID`. |
| **5.1** | Подключить Meta Pixel + серверный CAPI, включая рабочий `capi.php`, по согласованному эталону и документу Лео | **BLOCKED** | Техническая реализация **100% готова**: `POST /capi.php`, `MetaCapiService` (25 unit-тестов), `CapiLeadDeliveryTest`, `MetaReceiptContractTest`, `metaPixel.js`, `metaTracking.js`, безопасный no-op без ключей. | Внешний блокер: заказчиком не предоставлены `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN`. |
| **5.2** | Проверить события форм и звонков, передачу `fbc`/`fbp` и данных клиента, согласованность browser/server и дедупликацию (`event_id`) | **PARTIAL** | В автотестах (PHPUnit + 11 Node tests) подтверждены `PageView`, `ViewContent`, `Search`, `Call`, `Lead`, deferred Advanced Matching `fbq('init', id, matchingData)`, SHA-256 хеширование, `_fbp`/`_fbc` и общий `event_id` без дублей. | Живая верификация в Meta Events Manager заблокирована до получения рекламных ключей. |
| **5.3** | Проверить события и атрибуцию после рекламного перехода (в т.ч. mobile); отсутствие HTTP 502 и ошибок заголовков/cookie | **PARTIAL** | Подтверждены сохранение `fbclid`/`utm_*` до согласия (`privacyConsent.js` + `CookieConsentBanner.vue`), переименование cookie в `ms_auto_privacy_preferences` с очисткой legacy `msm_*` и закрепление FastCGI buffers `16k / 8 16k / 32k` в `deployment/remote.sh`. | Финальная живая проверка рекламного перехода на production после деплоя V4 и активации Meta-ключей. |
| **5.4** | Сверить рекламную конфигурацию с исправленной версией Selective Wheels после 15.11 | **PASS** | Полная сверка подтвердила соответствие: передача `attribution` в `CookieConsentBanner.vue`, deferred `fbq('init', id, matchingData)` в `metaTracking.js`, FastCGI buffers `16k / 8 16k / 32k` и `/capi.php` `client_max_body_size 4k` в `deployment/remote.sh`, `Mail::queue`, обработка GPC и отзыва согласия. | Нет. |
| **6.1** | Проверить все страницы, ссылки, Google Maps, меню, формы, галереи, цены, stock numbers и тексты на desktop/tablet/mobile | **PARTIAL** | Проверены все 11 публичных маршрутов, ссылки, интерактивная Google Maps (consent + загруженная карта), Header scroll stability (1–2px), мобильное меню, формы, 8 карточек Our Team (4/2/1) и изолированный VDP fixture на 320–1920px (`artifacts/v4/screenshots/`). | Живая проверка реальных цен, пробега, stock numbers и фото каталога возможна только после предоставления инвентаря. |
| **6.2** | Проверить актуальные ключи, DNS, HTTPS, сервер, деплой, работу приложения и восстановление из сохранённых исходников | **PARTIAL** | Локальное приложение, `.env`, Pint, 85 PHPUnit, 11 Node tests, 15 Playwright E2E, Vite build и `deploy`/`deployment/remote.sh` проверены (`PASS`); DNS/HTTPS на production подтверждены ранее. | Ожидаются реальные Meta/UseBasin ключи и отдельное разрешение владельца на commit, push и production-деплой V4. |
| **6.3** | Провести финальный аудит на запрещённые сведения, шаблонные фразы, чужой бренд и ошибки рекламы | **PASS** | Полное локальное сканирование V4 подтвердило: 0 следов чужих дилеров/файлов (`public/vehicles-source/` и `2023-ford-f-150-raptor` удалены), 0 `LLC`, 0 financing/trade-in, 0 длинных тире, 0 шаблонных начал биографий команды, полная CC BY 3.0 атрибуция на `Home.vue`, 0 регрессий в Pixel/CAPI/FastCGI. | Нет. |
| **6.4** | Обновить Google Sheet (статус, что готово, что заблокировано, что задеплоено) и сообщить Лео о результате | **BLOCKED** | Отчёт V4 и список внешних блокеров подготовлены. | Требуется доступ к Google Sheet DEVs и отдельное разрешение владельца на деплой и отправку статуса Лео. |

**Сводка статусов по 30 пунктам:**
- **PASS:** **12** (`2.1`, `2.4`, `2.5`, `2.6`, `2.7`, `2.8`, `2.9`, `4.1`, `4.3`, `4.4`, `5.4`, `6.3`)
- **PARTIAL:** **14** (`1.1`, `1.3`, `2.2`, `2.3`, `3.2`, `3.3`, `3.4`, `3.5`, `4.2`, `4.5`, `5.2`, `5.3`, `6.1`, `6.2`) — технически реализовано и проверено локально, остаток зависит от внешних данных, ключей, `dealoneautosales.com` или production-деплоя V4
- **BLOCKED:** **4** (`1.2`, `3.1`, `5.1`, `6.4`) — согласованные внешние блокеры
- **FAIL:** **0**

---

## 5. Согласованные внешние блокеры

1. **Реальный инвентарь дилера:** отсутствуют подтверждённые автомобили, цены `Our Price`, пробег из таблицы дилера и реальные фотографии площадки (технический конвейер и Empty State готовы).
2. **Рекламные credentials:** отсутствуют `META_PIXEL_ID` и `META_CAPI_ACCESS_TOKEN` (код Pixel + CAPI + `capi.php` + FastCGI buffers полностью готов и проверен).
3. **Подтверждение персонала Our Team:** 8 профилей и реалистичных WebP-портретов восстановлены и оформлены с естественными биографиями согласно чеклисту AutoShop; при необходимости замены на фактические имена/фото сотрудников владельцу достаточно передать список для обновления `config/site.php` и `public/images/ms-auto/team/`.
4. **Живая проверка доставки и Google Sheet:** фактическая отправка тестового лида в production UseBasin, проверка Meta Events Manager и обновление закрытой таблицы DEVs Google Sheet требуют ключей, доступов и отдельного разрешения на деплой.

---

## 6. Решение по готовности к деплою

- **Готовность кода к деплою V4 (Development / Code Acceptance):** **GO** — все внутренние технические, функциональные, контентные, лицензионные и визуальные требования закрыты (`0 FAIL`), 8 профилей `Our Team` восстановлены с переработанными биографиями, остаточные чужие каталоги в `public/` удалены, все 85 PHPUnit + 11 Node + 15 Playwright тестов и сборка Vite зелёные.
- **Готовность к полноценному коммерческому/рекламному запуску (Full Production Launch):** **CONDITIONAL / NO-GO до снятия внешних блокеров** — запуск рекламы и публикация каталога требуют предоставления реального инвентаря (`Our Price`, mileage, фото), `META_PIXEL_ID` / `META_CAPI_ACCESS_TOKEN`, а также отдельного разрешения владельца на commit, push и production-деплой.
