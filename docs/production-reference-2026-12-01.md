# Эталон production-изменений MS Auto Sales от 1 декабря 2026

## Статус и источник

- Серверный набор изменений зафиксирован коммитом `93cbeeb` (`Adopt production site refinements and lead tracking rules`) и отправлен в `origin/master`.
- Локальный `master` получен fast-forward из `origin/master`.
- Предыдущая локальная работа по импорту инвентаря сохранена отдельно в ветке `codex/local-inventory-import-2026-12-01`, коммит `47b1c93`.
- Production Pixel настроен только в серверном `.env`: `META_PIXEL_ID=14029426847`, `META_PIXEL_ENABLED=true`. CAPI также включён. Секретный CAPI token не читался и не переносился в Git.
- В серверный коммит намеренно не вошли `.env`/`.bak`, 3 471 рабочее фото инвентаря из `public/images/vehicles` и другие временные резервные копии.

Этот документ описывает не только визуальный diff, но и текущие инварианты lead/CAPI-контура, которые следует переносить в будущие дилерские ветки.

## Эталонный поток формы и конверсии

```text
Vue form
  -> useLeadForm: UUID submission_id + honeypot website
  -> Laravel Form Request: серверная валидация
  -> LeadSubmissionService: lock + fingerprint + transaction
  -> Lead сохраняется локально
  -> UseBasin: внешняя доставка бизнес-лида
  -> LeadSubmission получает accepted + immutable Meta snapshot
  -> email notification
  -> при Marketing consent и English:
       Meta CAPI + browser Pixel Lead с одним event_id
```

Ключевые правила:

1. Бизнес-лид не зависит от Meta. Español, отказ от marketing cookies или недоступный Meta не мешают сохранению лида и его основной доставке.
2. `submission_id` является UUID формы и одновременно `event_id` для browser Pixel и CAPI. Это основа deduplication.
3. Повторная отправка с тем же UUID и тем же payload не создаёт второй Lead. Изменённый payload с тем же UUID отклоняется.
4. Перед внешним запросом статус становится `sending`. Неопределённый результат не ретраится как новый лид вслепую.
5. Meta-конверсия разрешена только для подтверждённого бизнес-лида, при marketing consent в момент отправки и в момент receipt/delivery, и только при `preferred_contact_language === 'English'`.
6. Browser receipt `/capi.php` не создаёт конверсию и не принимает решение клиента как истину. Он находит уже подтверждённый `LeadSubmission` той же сессии и доставляет сохранённый серверный snapshot.
7. `/capi.php` остаётся POST-only, CSRF-protected, same-origin, rate-limited и ограниченным 4 КБ. Произвольные поля отклоняются.
8. CAPI payload хранит хэшированные email/phone/name/external ID, валидированные `_fbp`/`_fbc`, IP/UA, безопасный URL без query/fragment и минимальный business context.
9. После успешного CAPI сохраняются `capi_sent_at` и ограниченный ответ Meta. Ошибка CAPI логируется без контактов, token и тела ответа и не отменяет принятый лид.

## Что изменено в CAPI и tracking

- `LeadTrackingService` добавляет в Meta snapshot флаг `meta_language_eligible`; значение `true` только для English.
- `LeadSubmissionService` создаёт `capi_payload` только при English и marketing consent.
- Повторная серверная доставка дополнительно проверяет language eligibility.
- Для старых записей без нового флага eligibility восстанавливается из сохранённого `lead.payload.preferred_contact_language`.
- `receipt_data` с контактами и Meta identifiers возвращается браузеру только для eligible + consented события.
- `MetaCapiService::sendLead()` возвращает отдельный статус `LanguageExcluded` и не обращается к Graph API для не-English лида.
- Browser `trackLead()` и `confirmServerLead()` требуют `meta_language_eligible === true`.
- Deferred advanced matching теперь передаёт не только email/name/phone/external ID, но и валидные `fbp`/`fbc`.
- Pixel Lead и CAPI используют один `event_id`; sessionStorage и in-memory sets дополнительно подавляют повтор browser-event/receipt.

Важно: серверная команда `php artisan app:integrations:check` проверяет формат и наличие конфигурации, но не делает внешний запрос в Meta. Совместимость имеющегося access token с новым Pixel ID нужно отдельно подтвердить в Meta Events Manager по реальным Test Events/Diagnostics.

## Формы и маршруты

В production активны два публичных сценария:

- общая contact-форма через `POST /contact`;
- vehicle inquiry через `POST /inventory/{vehicle}/inquiry`.

Обе формы уже имели обязательные email, 10-digit US phone и `preferred_contact_language` (`English` или `Español`). Серверный diff не менял разметку полей: он изменил последствия выбора языка для Meta. Español продолжает идти в локальную БД, Basin и notification flow, но исключается из Pixel/CAPI.

Также сохраняются следующие структурные решения:

- `/finance` и `/trade-in` отвечают `410`;
- `/service` и `/delivery` перенаправляют на contact;
- vehicle inquiry проверяет, что автомобиль публичен и доступен;
- honeypot `website`, UUID, CSRF и throttle обязательны;
- после успешной Inertia-отправки форма получает новый UUID;
- уведомления отправляются только после подтверждения основной доставки.

## Структура и визуальные изменения

- Бренд унифицирован с `M S Auto Sales` на `MS Auto Sales` в config, SEO/copy, mail sender fallback и PWA manifest.
- Новый основной логотип: `public/images/brand/ms-auto-logo-v6.png`; один и тот же файл используется в светлом и тёмном контексте.
- Добавлены реальные dealership-фото V7 для hero и About; старые V6 stock/editorial изображения больше не используются этими секциями.
- Обновлены favicon/app icons и cache-busting manifest/favicon URLs до `v=7`.
- Footer logo увеличен до 72 px и центрирован в колонке.
- Мобильное меню получило fade/slide transition и reduced-motion fallback.
- Home и inventory controller теперь передают `condition`; карточка показывает `Condition · Year · Make`.
- На VDP описание перенесено выше specifications и всегда раскрыто; прежний `<details>More Info</details>` удалён.
- Features на VDP показывают первые восемь пунктов, затем доступна кнопка Show all / Show fewer с `aria-expanded`, градиентом и поворотом chevron.

## Полный перечень файлов серверного коммита

| Область | Файлы | Назначение |
|---|---|---|
| Catalog payload | `app/Http/Controllers/HomeController.php`, `app/Http/Controllers/InventoryController.php` | Добавлено форматированное `condition` для карточек. |
| Lead/CAPI | `app/Services/Lead/LeadSubmissionService.php`, `app/Services/Lead/LeadTrackingService.php`, `app/Services/Meta/MetaCapiService.php`, `app/Services/Meta/MetaDeliveryStatus.php` | English-only Meta eligibility, snapshot/retry guard, новый delivery status. |
| Identity config | `config/app.php`, `config/lead.php`, `config/site.php` | `MS Auto Sales`, новый logo path. |
| Icons/PWA | `public/favicon.ico`, `public/favicon-16x16.png`, `public/favicon-32x32.png`, `public/favicon-192x192.png`, `public/apple-touch-icon.png`, `public/android-chrome-512x512.png`, `public/site.webmanifest` | Новый набор и версия V7. |
| New media | `public/images/brand/ms-auto-logo-v6.png`, `public/images/ms-auto/v7-home-hero.webp`, `public/images/ms-auto/v7-about-dealership.webp` | Новый логотип и dealership photography. |
| Shared UI | `resources/js/Components/BrandLogo.vue`, `LocationSection.vue`, `VehicleCard.vue` | Новый logo fallback, brand spelling, condition в карточке. |
| Pages | `resources/js/Pages/Home.vue`, `About.vue`, `Contact.vue`, `OurTeam.vue` | Brand spelling, SEO/copy, реальные фотографии и alt text. |
| VDP | `resources/js/Pages/Inventory/Show.vue` | Порядок описания, раскрытые details, collapsible features. |
| Browser Meta | `resources/js/Services/metaTracking.js` | Language gate и `fbp`/`fbc` advanced matching. |
| Styling | `resources/css/app.css` | Mobile-menu motion, feature expander, footer logo. |
| HTML shell | `resources/views/app.blade.php` | ICO + favicon/manifest cache version V7. |

## Инварианты для будущих дилерских веток

- Не связывать сохранение бизнес-лида с успехом Pixel/CAPI.
- Не генерировать разные ID для Pixel и CAPI одного accepted lead.
- Не отправлять Lead по открытию формы, просмотру страницы или клику телефона; phone click остаётся отдельным custom `Call` event.
- Не доверять контактам и conversion claims из `/capi.php`; источник истины — сохранённые `Lead` и `LeadSubmission`.
- Не ослаблять consent gate или English-only gate без явного изменения бизнес-требования и тестов.
- Не отправлять raw PII в CAPI; нормализовать и хэшировать matching fields на сервере.
- Не коммитить production `.env`, CAPI token, backup-файлы и рабочую медиатеку inventory.
- Production `.env` должен оставаться читаемым runtime-пользователю: на текущем VPS это `deployer:www-data` с режимом `0640`. Иначе после `config:clear` FPM/queue получают пустой `APP_KEY` и дефолтный SQLite.
- Сохранять dynamic inventory, availability scopes, server validation и idempotent submission flow.
- При смене Pixel ID очищать config cache и перезапускать queue workers.

## Проверка

- `npm run build` — production build проходит.
- После получения серверного коммита тестовые fixtures были обновлены под English eligibility, новое написание бренда и V7 assets; добавлен отдельный unit-test, что Español возвращает `LanguageExcluded` и не вызывает Meta.
- Финальная production-проверка: главная страница отвечает `200`, в live HTML присутствует Pixel ID `14029426847`, FPM и queue worker активны.
- Обязательные команды перед переносом эталона: `php artisan test`, `npm test`, `npm run build`, `php artisan app:integrations:check`.

