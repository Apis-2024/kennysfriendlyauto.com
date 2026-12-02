# M S Auto Sales — аудит по AutoShop и Selective Wheels

Дата: 24 ноября 2026. Ветка `master` сохранена. Исходный `AUTOSHOP_CHECKLIST.md` не изменён. Все изменения локальные; коммит, push и deploy не выполнялись.

## Источники

- Корневой `AUTOSHOP_CHECKLIST.md` и инструкции проекта.
- Текущие исходники `../selectivewheelspa.com`, включая сохранённые исправления 15.11 и `docs/audits/selective-server-changes-2026-11-15.md`.
- [Документ Лео Meta Pixel / CAPI](https://docs.google.com/document/d/1sWTvct6-DwGewp9Te25gz1JkHd8ICHXc/edit), прочитан через Google Drive; чужие credentials не переносились.
- [Таблица проектов](https://docs.google.com/spreadsheets/d/1TagP_nD2nfvbUCBmFq7y71u6NOFeHpTg0lIkTHozBu4/edit), вкладка DEVs, строка 24: текущий домен, Maps и ссылка на feed совпадают. Телефон в таблице отмечен FALSE, но пользователь в этом чате подтвердил действующий +1 308-633-1271.
- [Feed M S Auto Sales](https://docs.google.com/spreadsheets/d/1TNSRiXmWqtOizffBjCm7fja-pocVRJcvg3C0HsmhSrY/edit), Sheet1. Проверены заголовки и C/I/K1:100. В двух колонках Our Price нет числовых цен в этих строках; отдельной колонки mileage в заголовках нет.
- `dealoneautosales.com` не удалось открыть инструментом web; точное визуальное сравнение с ним не заявляется.

## Исправлено

| Область | Результат |
| --- | --- |
| Структура | Home, Inventory, динамические Vehicle Details, About, Our Team, Contact, отдельные Warranty/Guarantee, Privacy/Cookies/Terms. Ссылки в desktop/mobile/footer и sitemap обновлены. |
| Покупка | `/finance` и `/trade-in` возвращают 410 для GET/POST. Эти страницы исключены из frontend build. Активные тексты больше не предлагают финансирование или отдельную trade-in форму. |
| Ограничение оплаты | В header, формах и условиях: Direct Purchase Only — Full Payment Required at Time of Sale. |
| Часы | Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed. Единые config/shared props, header/footer/Contact и JSON-LD Home. |
| Warranty/Guarantee | 90 дней / 3,000 миль и 72 часа / 250 миль; квалифицирующиеся автомобили и письменные условия, без дополнительных обещаний. |
| Команда | 8 уникальных профилей и 8 WebP 640×800, суммарно 398,818 байт. Имена, должности и портреты подготовлены по прямому указанию пользователя; на сайте нет подписей о генерации. Путь и промпты: `MS-AUTO-TEAM-ASSETS.md`. |
| UX | Короткое вступление на главной, каталог сразу после него. Contact и inquiry открываются в popup; email и Preferred contact language обязательны; US phone mask и серверная нормализация к 10 цифрам. |
| Каталог | Stock отображается с # на главной, карточках и details. VIN исключён из публичных props/schema; VIN/Carfax/аварийные сведения и произвольный mileage в описании/features/alt фильтруются. Длинное описание за More Info. Price on request не раскрывает скрытую raw_price в Pixel. |
| Лиды | Серверный UseBasin proxy, локальное сохранение до сети, стабильный submission/event ID, блокировки, honeypot, throttle, CSRF. Язык сохраняется в payload лида и передаётся UseBasin и уведомлению. |
| Повторы | Повтор принятой заявки не создаёт второй лид/письмо/UseBasin-запрос. Отклонённая доставка допускает повтор с тем же лидом. Неопределённая доставка после timeout не повторяется автоматически. |
| Email | Как в Selective: очередь Mail::queue; адреса и тексты исключений исключены из журналирования notification service. |
| SEO | Начальные HTML-метаданные автомобиля используют уже очищенные props контроллера. Inertia head keys предотвращают дубли метаданных при навигации. |
| Storage | Создан относительный public/storage → ../storage/app/public. Реальные загрузки не изменены. |

## Meta / capi.php

`POST /capi.php` — настоящий PHP endpoint через Laravel MetaEventController, как в Selective; отдельный публичный скрипт с секретами не требуется.

- Он подтверждает/повторяет только принятый UseBasin лид текущей сессии. Произвольный JSON не создаёт конверсию.
- Pixel Lead и CAPI Lead используют один event_id, product content_ids по stock number (или DB ID как fallback), USD и серверную цену.
- email/phone/names/external_id хешируются на сервере; валидные fbp/fbc, IP, UA и campaign attribution передаются по согласию. Сообщение и VIN не входят в CAPI.
- Токен передаётся Authorization Bearer; в URL, HTML/JS и журналах его нет.
- Принята только успешная HTTP-доставка с events_received=1. До трёх попыток при 429/5xx/сбое соединения; ID, время и сохранённый payload неизменны. Постоянные 4xx не повторяются.
- Snapshot CAPI хранится зашифрованным; повтор после приёма не отправляет событие заново. Период старше семи дней отклоняется; test code запрещён в production.
- Нет Lead при открытии формы/страницы или телефонном клике. Телефон даёт custom Call, как исправленный Selective; фактический состоявшийся разговор этим не подтверждается.
- Учтён GPC и отзыв marketing consent. Browser receipt работает и при заблокированном Pixel.
- Повторная инициализация Pixel из серверного снимка Selective заменена обновлением matching через `fbq('set', 'userData', matchingData)`; поддержка и порядок аргументов сверены с [официальным fbevents.js](https://connect.facebook.net/en_US/fbevents.js). Init выполняется один раз на документ.
- Nginx-шаблон и обновление существующего managed vhost направляют /capi.php в Laravel, сохраняют TLS, устанавливают FastCGI buffers 16k / 8×16k / 32k. Это воспроизводит [исправление лимита upstream headers](https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_buffer_size), отмеченное 15.11. Скрипт на сервере не запускался.

## Проверено

- `php artisan test --compact`: 80 passed, 727 assertions, без warnings.
- `npm test`: 8 frontend tests (consent, GPC, matching, receipt, deduplication, price on request).
- `npm run build`: успешно; Finance/TradeIn chunks исключены.
- Pint для изменённых и новых PHP-файлов; `git diff --check`; `bash -n deployment/remote.sh` — успешно.
- Преобразование Nginx-конфига выполнено дважды на временном синтетическом TLS vhost: идемпотентно, сертификаты сохранены. Реальный nginx -t / reload не выполнялся.
- В браузере: 7 страниц × 5 ширин (320, 390, 768, 1024, 1440), без горизонтального overflow и битых изображений; desktop/mobile navigation, Escape, More Info, contact popup и vehicle popup.
- Две browser-заявки с English/Español сохранены в отдельной SQLite БД под /tmp, получено accepted от HTTP fake UseBasin. Production БД, Meta, реальные UseBasin endpoints и почта не использовались. Реальные dealer photos/lightbox и авторизованный admin CRUD требуют данных и отдельной проверки.

## Оставшиеся блокеры и запуск

1. В выгруженном проекте отсутствуют рабочий `.env` и `database/database.sqlite`. Наличие подключённых production БД и ключей на VPS не проверялось. Preflight `php artisan app:integrations:check` локально ожидаемо сообщает, что USEBASIN_FORM_ENDPOINT отсутствует. Нужен назначенный endpoint этого дилера, затем фактическая проверка доставки.
2. В локальной конфигурации Meta Pixel ID/токен и получатель email не настроены, Meta выключена. Нужны серверные настройки текущего дилера, enabled-флаги, пустой production test code и проверка в Events Manager. Секреты не читать/публиковать/коммитить.
3. Текущий feed не предоставляет готовые Our Price/mileage в проверенной области. Исторический каталог в репозитории не импортирован как инвентарь нового дилера. До публикации нужны подтверждённые stock numbers, цены, пробеги и фотографии; проверка снимков на читаемый VIN/пробег ещё требуется.
4. Подтверждённые периоды Warranty/Guarantee взяты из чеклиста. Полные письменные условия, исключения и фактическая политика дилера требуют проверки владельцем перед публикацией.
5. При запуске применить две добавленные миграции lead_submissions, настроить APP_KEY без ротации существующего, DB/cache/session/queue и worker, обновить managed Nginx через проверенный deployment workflow, очистить/собрать config cache. Затем проверить HTTPS, рекламный переход, cookies/headers, реальные формы/почту, CAPI дедупликацию и admin.

Google Sheets не изменялись; сообщения Лео не отправлялись. Сервер, DNS, HTTPS и production не изменены. Исторический отчёт MS-AUTO-REDESIGN-001 описывает прежний scope и не является текущим подтверждением соответствия чеклисту.
