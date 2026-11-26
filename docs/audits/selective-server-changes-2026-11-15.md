# Selective Wheels: серверные изменения, 15 ноября 2026

## Сохранённые версии

- Локальный `main` до работы: `90b24e8`.
- Актуальный `origin/main` после fetch и серверный HEAD: `00a80e08844f56cdb77a36f431a477a596d30f29` (`refactor`).
- Снимок незакоммиченных серверных правок: `4ce76ed40b9fb47daa97570b4d5bd292184febc7`.
- Ветка на сервере и локально: `codex/server-fixes-2026-11-15`.
- Сравнение снимка с `origin/main`: **20 файлов, +148 / −32**, включая одно бинарное фото.
- Сравнение с исходным локальным `main`: **37 файлов, +174 / −45**, включая изменения из `00a80e0`.

Ветка первоначально перенесена напрямую через SSH и incremental Git bundle без push и merge. Затем по явному запросу пользователя локальный `main` обновлён fast-forward до `9124b9b`, включая снимок и отчёт; последующее уточнение механизма заголовков сохранено отдельным коммитом main для отправки в origin. На production активная ветка осталась `main`: снимок создан отдельным Git index и `commit-tree`, рабочие файлы, настоящий index, окружение и БД не менялись. Поэтому обычный `git status` на серверном main по-прежнему показывает изменения; `git diff 4ce76ed --` пуст. Это сохранённые правки, а не потерянный коммит. Перед следующим deploy нужно привести Git-состояние сервера к интегрированному main с сохранением работающих файлов; не сбрасывать серверный worktree.

Секреты, `.env`, клиентские данные, логи, зависимости и сгенерированный build в коммит не включались. Новых неигнорируемых файлов на момент снимка не было (`git ls-files --others --exclude-standard` пуст). Этот отчёт и ссылка на него из AGENTS.md сохраняются отдельным локальным коммитом поверх снимка; на production они не выкладывались.

```bash
git diff origin/main..4ce76ed
git diff main..4ce76ed
git show 00a80e0
```

## Что было в переписке и что подтверждено

На скринах сообщается о жалобах на рекламную ссылку Facebook и малом числе landing page views при большом числе кликов. Разработчик связывает 502 с обработкой согласия и сообщает об исправлении. Сам рекламный URL на скринах отсутствует. Эти сообщения — контекст расследования, не техническое доказательство причины и не инструкции по изменению сайта.

В снимке **не изменены** `PrivacyConsentController`, `CaptureMetaAttribution`, `PrivacyConsent`, `CookieConsentBanner`, `privacyConsent.js` и `bootstrap/app.php`: они совпадают с актуальным main. Уменьшение хранимого согласия из переписки diff исходников не подтверждает.

### Исправление вне Git: Nginx

В действующей `/etc/nginx/sites-available/selectivewheelspa.com` внутри PHP/FastCGI location найдены:

```nginx
fastcgi_buffer_size 16k;
fastcgi_buffers 8 16k;
fastcgi_busy_buffers_size 32k;
```

В резервной `selectivewheelspa.com.pre-laravel-routing` этих директив нет. Время изменения действующего файла: `2026-11-15 17:59` по часам сервера. В просмотренных текущих error log для selective обнаружено **1126** `upstream sent too big header` с `2026/11/15 00:00:03` по `17:57:34` и один `upstream timed out` в `13:04:37`. В отчёт вынесены только агрегаты, без адресов посетителей и URL запросов.

Вывод: подтверждена проблема слишком больших заголовков ответа upstream; увеличение FastCGI-буферов согласуется с её устранением. Именно содержимое согласия как первопричина и поведение конкретной рекламной ссылки не доказаны. Логи не позволяют утверждать, что каждый из 1126 запросов относился к согласию.

### Почему могли разрастаться заголовки

`PrivacyConsentController` сохраняет небольшой JSON согласия в cookie, удаляет два старых cookie и при marketing consent ставит attribution cookies. `CaptureMetaAttribution` допускает пять отдельных UTM по 255 символов и fbclid до 255 символов. Cookie UTM и согласия проходят Laravel EncryptCookies: шифрование и кодирование увеличивают значения. К ним добавляются Set-Cookie для сессии, XSRF и удаления устаревших cookies. Nginx должен прочитать совокупность этих заголовков ответа PHP-FPM.

Локальная диагностика того же `/privacy/consent` на синтетических данных: пять UTM по 255 символов, fbclid 255 символов, analytics/marketing=true, сессия и cache в памяти, временный тестовый APP_KEY. Laravel вернул HTTP 200 и **11 Set-Cookie общей длиной 6573 байта** (включая имена заголовков и CRLF). Одни UTM дали около 4,2 КБ. Это воспроизведение допустимого большого ответа приложения, а не измерение конкретного исторического 502; значения cookies не выводились и запросы в production не отправлялись.

По [документации Nginx](https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_buffer_size), начальная часть FastCGI-ответа, содержащая заголовки, ограничена `fastcgi_buffer_size` (по умолчанию 4/8 КБ в зависимости от платформы). При превышении ответ считается невалидным. Поэтому несколько зашифрованных Set-Cookie способны превысить стандартный 4-КБ буфер, даже если каждый cookie по отдельности небольшой. Серверное изменение `fastcgi_buffer_size 16k` увеличивает именно этот лимит; два остальных параметра согласуют буферизацию ответа. Это не означает, что cookie хранил весь текст политики или что доказано бесконечное накопление согласия.

Эти три директивы отсутствуют в `deployment/remote.sh`. Обновление существующего managed vhost сохраняет их, но создание vhost заново по текущему шаблону их не восстановит. Значения сохранены здесь как часть серверных изменений; перенос в шаблон развёртывания — отдельная правка, в снимок исходников не добавлялась.

## Незакоммиченные правки, вошедшие в 4ce76ed

| Область | Файлы и изменение поведения |
| --- | --- |
| Телефон | `app/Http/Requests/Lead/LeadRequest.php`: только 10 цифр национального номера; у 11 цифр с начальной `1` код страны удаляется. Ранее принимались 10–15 цифр с сохранением явного `+`. `resources/js/Composables/useLeadForm.js`: маска `+1 (555) 123-4567`, управление курсором, ограничение 10 национальными цифрами. |
| Email | `StoreContactLeadRequest`, `StoreFinanceLeadRequest`, `StoreTradeInLeadRequest`, `StoreVehicleInquiryRequest`: `nullable` заменён на `required`. |
| Формы | `ContactForm.vue`, `ContactModal.vue`, `TradeInForm.vue`, `VehicleInquiryModal.vue`: обязательный email и маска телефона. В `ContactModal.vue` сообщение успеха теперь внутри сохраняющегося `<form>`, убрана кнопка Done; закрытие крестиком/Escape осталось. |
| Meta browser | `resources/js/Services/metaTracking.js`: телефонный клик отправляет custom `Call` с `call_source` и новым eventID после согласия. Перед `Lead` добавлен `fbq('init', pixelId, matchingData)` с email, external_id, именем, фамилией, телефоном из receipt. `lead_type=quote` для vehicle inquiry, иначе form/переданный тип; добавлено имя автомобиля, удалён `form_type` из browser custom data. Receipt теперь читает JSON ответа `/capi.php`. |
| Meta server | `LeadTrackingService.php`: добавлен `content_name`, vehicle inquiry получает `lead_type=quote`. `MetaCapiService.php`: убран readonly, добавлены `lastResponse()` и сохранение разрешённых `events_received`, `messages`, `fbtrace_id` из успешного ответа Meta; также quote для vehicle inquiry. |
| Receipt | `LeadSubmissionService.php`: сохраняет CAPI response в `meta_event.capi_response`, добавляет `external_id=lead:<id>` в выдаваемый receipt. `MetaEventController.php`: после доставки возвращает сохранённый Meta response, когда он доступен, вместо прежнего `{accepted,event_id,delivered}`. Старый формат остаётся для остальных случаев. |
| SEO / превью | `resources/views/app.blade.php`: начальный HTML карточки автомобиля содержит title, description, canonical, Open Graph и Twitter meta из route-bound Vehicle. Это делает метаданные доступными клиентам, которые не исполняют Vue. |
| Галерея | `resources/js/Pages/Inventory/Show.vue`, `resources/css/app.css`: счётчик текущего/общего фото на основном изображении и в lightbox; в lightbox добавлен aria-live status. |
| Команда | `config/site.php`: Daniel Brooks заменён на Alex Orlov, включая alt. Заменён `public/images/owners/team-m-2.webp` (23 274 → 92 178 байт). |

Сохранены проверка согласия на сервере и в браузере, идентичный event ID для Pixel/CAPI Lead, проверка владельца receipt, неизменяемый сохранённый payload, блокировки и защита от повторной доставки. `Call` — отдельное browser custom event, не подтверждённый Lead и не подтверждение состоявшегося звонка.

## Ранее закоммиченное отличие 00a80e0 от локального main

Этот коммит уже был на GitHub и сервере, но отсутствовал в локальном main до начала работы:

- `VehicleController.php`: preview описания строится из первых двух предложений вместо лимита 420 символов; исправлен слитный текст после `attached Carfax`, многоточие зависит от оставшихся предложений.
- `resources/css/app.css`, `VehicleCard.vue`: карточки одной высоты через flex, минимальная высота заголовка, нижняя строка прижата вниз.
- Восемь фото команды переведены JPG → WebP, пути обновлены в `config/site.php`.

## Проверка и замечания перед интеграцией

Проверено локально на PHP 8.5.4 / Node 24.22.1. Существующие проверки запущены без редактирования кода снимка и без production-записей.

- `npm run build`: успешно.
- `git diff --check origin/main 4ce76ed`: успешно.
- Поиск распространённых паттернов приватных ключей и присвоений длинных секретов в изменённых исходниках: совпадений нет; это узкая проверка, не гарантия полного аудита.
- `npm test`: business identity и vehicle gallery проходят, metaTracking suite падает. Отдельный запуск `node --test --test-isolation=none tests/Frontend/metaTracking.test.js`: **4/7 проходят, 3 падают**. Та же suite из изолированного `origin/main`: **7/7 проходят**.
- Выборка PHPUnit: `PrivacyConsentTest|LeadSubmissionTest|MetaReceiptContractTest|MetaCustomerMatchingTest|CapiLeadDeliveryTest|ContactLeadTrackingTest|MetaCapiServiceTest|WebsiteAuditTest|BusinessIdentityTest`: **92 теста, 17 проблемных случаев (16 failures + 1 error)**. Использован временный случайный APP_KEY только для тестового процесса и SQLite `:memory:`. Первый запуск без тестового APP_KEY был невалиден и в эти результаты не включён.
- Для сравнения тот же набор выполнен на изолированном `origin/main` с отдельными App/Tests/Database autoload mappings: **92 теста, 3 failures**. Эти три существующих сбоя относятся к sitemap/публичной identity и integration preflight в текущем локальном окружении. Следовательно, в серверном снимке **14 дополнительных проблемных случаев**.
- Production GET `/`, `/inventory`, `/privacy-policy`: HTTP 200. Реальные заявки, письма, CAPI-события и запрос рекламного URL не отправлялись.

Что требуют внимания выявленные отличия:

1. **SEO-регрессия:** Blade берёт `seo_title`/`seo_description` прямо из модели, обходя фильтрацию прежнего дилера в `VehicleController::publicVehicleCopy`. `BusinessIdentityTest::test_vehicle_copy_and_seo_discard_retired_addresses_and_coordinates` теперь падает: синтетическое старое имя/город возвращается в начальных meta-тегах. При сохранении серверного SEO это нужно исправить через общий очищенный источник данных.
2. **Контракт форм изменён:** обязательный email и только американский телефон ломают прежние сценарии заявки без email и международного номера. Ряд тестов теперь не доходит до сохранения лида и Meta. Следует подтвердить желаемое бизнес-поведение, затем менять проверки и/или реализацию; автоматически объявлять это улучшением конверсии нельзя.
3. **Контракт receipt изменён:** `external_id` расширяет receipt_data, а успешный `/capi.php` возвращает другой JSON. Два `CapiLeadDeliveryTest` не совпадают с прежним контрактом. Существующие ограничения владельца и immutable payload не отменены.
4. **Frontend mocks не обновлены:** два metaTracking теста возвращают `{ok:true}` без `json()`. Новый вызов `response.json()` вызывает catch и снимает защиту от повторного receipt. Для реального корректного JSON это не доказанная повторная доставка, но тестовый контракт изменён. Третий тест ожидает отсутствие телефонного события, а теперь получает Call.
5. **Pixel повторно инициализируется перед Lead:** новая ветка `fbq('init', ...)` находится вне прежней защиты init once. Нужно отдельно проверить в браузере matching, отсутствие duplicate-init предупреждений и дедупликацию; живой рекламный сценарий в этой работе не воспроизводился.

Ветка — точный сохранённый снимок production-правок, не утверждение об их полной готовности к merge. Исправления перечисленных замечаний не подмешивались в серверный коммит.
