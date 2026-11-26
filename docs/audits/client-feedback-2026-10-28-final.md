# Selective Wheels — финальные правки клиента, 28.10.2026

**Технический статус: READY FOR REVIEW.**

**Контент команды: READY FOR REVIEW.** По последующему прямому указанию владельца восемь написанных профилей используются в презентации без пометок о согласовании. Имена, должности и биографии являются авторским контентом, который владелец планирует заменить в будущем; независимая проверка сведений о персонале не заявляется.

Работа выполнена в текущей ветке `main`, исходный коммит `170bd9e`. В начале были только восемь новых неотслеживаемых фотографий пользователя. Они сохранены без переименования, перекодирования и удаления. Коммит, push, новая ветка, production deploy, reset/reinitialization БД и изменение реальных credentials не выполнялись. Браузер использовал отдельную SQLite-БД в `/tmp/sw-acceptance-client-feedback-20261028`; реальные UseBasin и Graph запросы были подменены.

## Утверждённые тексты и согласованность

| Элемент | Итоговый текст / поведение |
| --- | --- |
| Public brand | **Selective Wheels** |
| Warranty H1 / title | **90-Day / 3,000-Mile Limited Warranty** |
| Warranty условия | 90 calendar days / 3,000 additional miles / whichever occurs first / qualifying vehicles / written warranty terms |
| Guarantee H1 / title | **72-Hour / 250-Mile Money-Back Guarantee** |
| Guarantee вводный текст | Qualifying vehicles are covered by a 72-hour / 250-mile money-back guarantee, subject to the applicable written return conditions. |
| Guarantee показатели | **72 HOURS**, **250 MILES**; оба ограничения действуют одновременно |
| Notice heading | **NO FINANCING AVAILABLE** |
| Notice supporting text | **Selective Wheels does not offer in-house financing.** |
| Team Hero | **Meet Our Team** |
| Адрес | **318 Spruce St, Windber, PA 15963, USA** |

Названия политик имеют один источник — `config/buyer_information.php`; общие props передают их домашней странице, buyer navigation и Vehicle Detail. Короткие навигационные метки Warranty и Guarantee и оба отдельных маршрута сохранены. Sitemap и прежние 301 aliases продолжают работать. Страницы не объединены: Warranty описывает механическое покрытие и claims, Guarantee — условия возврата и денежных расчётов.

Удалены противоречащие новым срокам утверждения о неподтверждённой программе/отсутствии стандартного периода. Остальные ограничения, exclusions, документы, порядок обращения и FAQ сохранены. Не добавлены неподтверждённые бесплатные ремонты, возмещение, seller-paid transport, точка начала возвратного периода или срок выплаты refund. Для этих деталей страницы направляют к письменной политике Selective Wheels.

Notice по-прежнему использует общий контрастный компонент, размещённый перед полями формы. Новый текст также используется в footer, Terms и Privacy. Финансовая анкета и finance Lead events не добавлялись; `/finance` остаётся 410.

## Branding и конфигурация

`.env.example` исправлен для `APP_NAME`, `SITE_NAME`, `SITE_SHORT_NAME`, `MAIL_FROM_NAME`, `LEAD_NOTIFICATION_FROM_NAME`. Нормализатор PublicBrand предотвращает вывод старого Selective Wheels LLC, даже если это значение осталось в существующем окружении. Он используется в публичном site name, app name и sender names; Filament получает branding из `site.name`.

Для юридического имени предусмотрен отдельный `SITE_LEGAL_NAME`. Оно не подменяет публичное имя и не раскрывается в shared Inertia props. Юридические реквизиты/исторические записи не подвергались глобальной замене. Реальный `.env`/`.env.deploy` не читался и не изменялся для получения credentials.

Поиск по активным исходникам и `.env.example` не обнаружил прежнего абсолютного текста о финансировании, ссылок на старые `/images/team/` и старых трёх профилей. Строка старого бренда остаётся только в совместимом нормализаторе/регрессионных тестах и исторических audit-отчётах, а не в публичном UI.

## Восемь локальных фотографий и предлагаемые профили

Каталог реально просканирован. Имена отличаются от примера в ТЗ: фактически используются `team-m-n.jpg` / `team-w-n.jpg`. Расширение всех восьми — JPEG; размер каждого 600×600. От 40,958 до 192,173 bytes на файл, поэтому дополнительное перекодирование не потребовалось. Другие старые файлы каталога и три прежних team asset физически сохранены, активных ссылок на них нет.

Группы **m/w** взяты из маркировки владельца. Изображений **5 m / 3 w**, поэтому вместо предложенной Olivia Carter добавлен David Carter. Имена не устанавливают личность людей на фотографиях.

| Реальное имя файла в `public/images/owners` | Маркировка владельца | Предлагаемое имя | Предлагаемая должность |
| --- | --- | --- | --- |
| `team-m-1.jpg` | m | Michael Bennett | General Manager |
| `team-m-2.jpg` | m | Daniel Brooks | Sales Manager |
| `team-m-3.jpg` | m | James Mitchell | Senior Vehicle Specialist |
| `team-m-4.jpg` | m | Robert Collins | Inventory Manager |
| `team-m-5.jpg` | m | David Carter | Administrative Specialist |
| `team-w-1.jpg` | w | Emily Parker | Customer Relations Manager |
| `team-w-2.jpg` | w | Sarah Thompson | Sales Coordinator |
| `team-w-3.jpg` | w | Jessica Morgan | Delivery Coordinator |

Каждая карточка имеет уникальную короткую биографию о роли, без стажа, образования, наград, сертификатов, достижений, личных историй или контактных данных. Полные тексты централизованы в `config/site.php`.

После уточнения владельца approval flag удалён из конфигурации, shared props, `.env.example` и интерфейса. Our Team и About показывают восемь профилей без служебных пометок; alt и metadata используют обычные имена и должности. Фотографии и нейтральные биографии сохранены, неподтверждённые достижения и стаж не добавлялись.

Фото выводятся в едином квадратном контейнере с `object-fit: cover`, правильными размерами и lazy loading. Пропорции лиц сохранены. Grid: 1 колонка на 320/390, 2 на 768/1024, 4 на 1440 px (2 ряда). Карточек ровно восемь, изображения не смешаны с автомобильным каталогом.

## Сопоставление с референсом

[Deal 1 Auto Sales Our Team](https://dealoneautosales.com/our-team) просмотрен в реальном браузере на desktop и 390 px. Наблюдались Meet Our Team Hero, вводный блок, 8 карточек, supporting section и Contact/Inventory CTA. На широком desktop — 4 колонки, на 390 px — 1. Selective Wheels сохраняет эту иерархию и собственную золотую палитру/типографику, добавляя запрошенные биографии. Имена, фото, коммерческие утверждения и несовпадающие alt reference-сайта не копировались.

## Выполненные проверки

| Проверка | Результат |
| --- | --- |
| `php artisan test --compact` — изолированный PHP 8.5.4 | **PASS: 92 tests, 1013 assertions** |
| `node --test --test-isolation=none tests/Frontend/metaTracking.test.js` | **PASS: 4 scenarios** |
| `npm run build` | **PASS**; два прежних предупреждения runtime CTA image URL, файлы существуют |
| Laravel Pint по изменённым PHP | **PASS / formatted** |
| `git diff --check` | **PASS** |
| Шесть страниц × пять viewport | **PASS: 30 проверок**, no horizontal overflow / old brand / old notice / failed loaded images |
| Vehicle Inquiry × пять viewport | **PASS**, точный notice без обрезки, включая 320 px |
| 8 owner images | **PASS**, файлы существуют, все загрузились с naturalWidth 600; image 404 не обнаружены |
| Console | **PASS**, JavaScript errors/warnings не обнаружены |
| Contact / Vehicle / Warranty / Guarantee | **PASS**, принятые тестовые отправки и существующие success states |
| Browser/server Meta event IDs | **PASS**, четыре типа Lead совпали с исходящими synthetic CAPI payload |

В пяти ширинах просмотрены Homepage, Warranty, Guarantee, Our Team, Contact и динамический Vehicle Detail. Для notice отдельно проверены 320, 390, 768, 1024 и 1440 px. В локальном тестовом окружении намеренно заданы старые публичные branding values с LLC, чтобы проверить их нормализацию при фактическом рендеринге. Metadata/title/canonical сохранили правильный публичный бренд и домен.

Регрессионные тесты сохраняют CSRF, validation, сохранение lead, UseBasin acceptance, success/error, consent, Pixel/CAPI deduplication и защищённый `/capi.php`. Код интеграций и реальные credentials не менялись. Принятые типы остались `contact`, `vehicle_inquiry`, `warranty_inquiry`, `return_inquiry` — новый finance event отсутствует. См. [meta-lead-comparison.json](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/meta-lead-comparison.json) и [browser-leads.json](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/browser-leads.json).

Это проверка технического контракта с `Http::fake` и `fbq` stub, а не заявленная доставка в реальные Basin inbox или Meta Events Manager. Живые credentials, production cache/queue, реальные письма и внешний приём событий в этой задаче не активировались.

## Скриншоты

- Warranty Hero: [warranty-hero-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/warranty-hero-1440.png), [warranty-hero-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/warranty-hero-390.png).
- Guarantee Hero: [guarantee-hero-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/guarantee-hero-1440.png), [guarantee-hero-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/guarantee-hero-390.png).
- Our Team full grid: [our-team-desktop-full.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/our-team-desktop-full.png).
- Our Team mobile: [our-team-mobile.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/our-team-mobile.png), [our-team-mobile-full.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/our-team-mobile-full.png).
- Contact Form: [contact-form-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/contact-form-1440.png), [contact-form-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/contact-form-390.png).
- Vehicle Inquiry: [vehicle-inquiry-1440.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/vehicle-inquiry-1440.png), [vehicle-inquiry-390.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/vehicle-inquiry-390.png), [vehicle-inquiry-320.png](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/vehicle-inquiry-320.png).
- DOM measurements: [responsive-acceptance.json](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/responsive-acceptance.json), [modal-acceptance.json](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/modal-acceptance.json).

## Изменённые файлы

- `.env.example`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Providers/Filament/AdminPanelProvider.php`
- `config/app.php`
- `config/buyer_information.php`
- `config/lead.php`
- `config/mail.php`
- `config/site.php`
- `resources/css/app.css`
- `resources/js/Components/NoFinancingNotice.vue`
- `resources/js/Components/TeamSection.vue`
- `resources/js/Layouts/SiteLayout.vue`
- `resources/js/Pages/BuyerInformation.vue`
- `resources/js/Pages/Home.vue`
- `resources/js/Pages/Inventory/Show.vue`
- `resources/js/Pages/OurTeam.vue`
- `resources/js/Pages/PrivacyPolicy.vue`
- `resources/js/Pages/Terms.vue`
- `tests/Feature/WebsiteAuditTest.php`
- `app/Support/PublicBrand.php`
- `tests/Feature/ClientContentFeedbackTest.php`
- `docs/audits/client-feedback-2026-10-28-final.md`

Восемь owner JPG остаются предоставленными пользователем неотслеживаемыми файлами до обычного Git review; их содержимое не изменено. Generated build не редактировался вручную, lockfiles и миграции не менялись.

## Остаточные вопросы и готовность к релизу

**READY FOR REVIEW:** все технические правки и локальная приёмка завершены.

**Контентного блокера нет.** Владелец прямо поручил использовать написанные имена, роли и биографии до будущей замены. Предыдущие пометки о блокировке отменены этим уточнением.

Утверждены конкретные Warranty/Guarantee периоды из нового задания; полный письменный порядок возврата, точка начала отсчёта, перевозка, exclusions, inspection и refund timing остаются предметом реальной политики владельца. Новые обязательства по этим деталям не выдуманы. Прежние audit snapshots отражали более раннее отсутствие утверждённых сроков; настоящий отчёт и текущий конфиг их заменяют в части новых требований.

**Production deploy не выполнялся и не разрешён этим отчётом.** Для релиза нужны обычный review/commit workflow, backup и отдельное разрешение на deploy. При разрешённом релизе необходимо очистить/пересобрать Laravel config cache, чтобы новые display values вступили в силу. Production `.env`, зарегистрированное юридическое имя и внешние провайдеры требуют проверки владельцем в рамках релиза.


## Уточнение владельца: профили без служебных пометок

Выполнено прямое указание использовать написанные имена, должности и биографии до будущей замены. Блокировка и approval flag удалены; обычные карточки отображаются на Our Team и About, alt и SEO description очищены от пометок согласования. Браузер подтвердил восемь карточек и отсутствие этих пометок.

Повторная проверка после уточнения: ClientContentFeedbackTest — 3 tests / 245 assertions, PASS; production build — PASS; Pint и git diff check — PASS. Полный прогон 92 tests / 1013 assertions в таблице выше относится к предыдущему состоянию до удаления approval flag.

[Актуальный вид профилей без пометок](/home/zaur/.codex/visualizations/2026/10/27/01a17ecd-7fb4-7581-99cf-64667398f1b5/client-feedback-20261028/our-team-without-approval-labels.png). Ранее сохранённые скриншоты с пояснением согласования являются историческими.
