# Kenny’s — сверка с Selective Wheels и AUTOSHOP_CHECKLIST.md

Дата: 26.11.2026. Проверена локальная рабочая копия Kenny’s и эталон `../selectivewheelspa.com`. Production не изменялся. Телефон, email и остальные реквизиты подтверждены пользователем; актуального feed пока нет.

Этот отчёт уточняет решения от 18.11: текущий чеклист прямо задаёт часы, текст оплаты, сроки Warranty/Guarantee и новые генерированные портреты. Оригинальные фотографии не удалены. Персональные имена и биографии сотрудников не выдуманы.

## Выполненные исправления

| Требование | Результат |
| --- | --- |
| Структура платформы Selective | Сохранены Laravel/Inertia/Vue, модели, миграции, Filament, storage, обработка лидов, очереди и серверный Basin proxy. Новый frontend framework не добавлен. |
| Обязательные страницы | Home, Inventory, Vehicle Details, Our Team, Contact, Warranty, Guarantee, Delivery и policy-страницы доступны. Warranty/Guarantee добавлены в основную desktop/mobile-навигацию. |
| Практичный mobile UX | Уменьшены заголовок и отступы hero; на мобильном убрана высокая декоративная фотография. В начале страницы — локация, поиск inventory, Contact и условия оплаты. Сокращены общие вертикальные отступы. |
| Часы | `Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed (local time)` в единой конфигурации, header, footer, Contact и Home. Та же информация передаётся в AutoDealer structured data. |
| Оплата | Точный текст `Direct Purchase Only — Full Payment Required at Time of Sale.` в общей конфигурации, заметном блоке всех форм и на Home. `/finance` остаётся 410. |
| Warranty | 90-day / 3,000-mile limited warranty для подходящих автомобилей, до наступления первого лимита, с условиями письменного договора. Дополнительные покрытия и услуги не придуманы. |
| Guarantee | 72-hour / 250-mile guarantee для подходящих автомобилей; оба лимита и письменные условия обязательны. Бесплатная обратная доставка и гарантированный срок возврата денег не добавлены. |
| Trade-in | Самостоятельная публичная страница перенаправляет на Contact, ссылки и sitemap-запись удалены. Существующий POST-обработчик оставлен для совместимости платформы и также требует язык связи. |
| Preferred contact language | Обязательный выбор English / Español в общей форме, pop-up и сохранённой legacy-форме. Сервер проверяет значение. Выбор сохраняется в JSON payload лида, отправляется в Basin и email; миграция не нужна. В Meta язык не передаётся. Select включён в клавиатурный focus trap. |
| Email и US-телефон | Сохранены обязательный email, серверная проверка 10 цифр национального номера и маска `+1 (555) 123-4567`. |
| VIN / Carfax / аварии | VIN удалён из публичных vehicle props и Specifications. Общий фильтр убирает запрещённые сведения из описаний, features, alt и SEO, включая начальный HTML. Внутренние записи и импортные исходники сохранены. |
| Пробег и stock | Унаследованные значения не считаются подтверждёнными. До проверки собственного feed скрыты public mileage/stock, фильтрация и сортировка по неподтверждённому пробегу. После импорта используются значения БД; чужие префиксы SW/MSM/Selective/CFL блокируются. `#` добавляется в интерфейсе. |
| Длинное описание | Preview ограничен двумя предложениями и 450 символами, раскрытие — `More Info`. |
| Our Team | Восемь новых реалистичных портретов, профили по функциональным ролям. Нет чужих персональных имён, вымышленных регалий и черновых пояснений на странице. |
| Сырой архив | Nginx возвращает 404 для `/vehicles-source/`, сохраняя архив для внутренних операций импорта. |
| Проверка перед запуском | Production preflight требует проверки собственного inventory и фотографий, включённых Pixel/CAPI и валидных интеграционных настроек. Секреты не печатаются. |

## Подробная сверка CAPI / capi.php

`/capi.php` реализован PHP-контроллером Laravel: `POST /capi.php → MetaEventController::receipt`. Отдельный исполняемый `public/capi.php` не нужен: второй обходной обработчик нарушил бы общий session/CSRF/consent-поток.

Контрольные суммы **14 ключевых файлов** совпадают с исправленным локальным Selective: PHP controller/request/service CAPI, submission/tracking/Basin services, capture attribution, consent controller/helper, JS Pixel/consent, bootstrap и services config. Список и SHA-256: [selective-comparison.json](../../artifacts/kennys-checklist-qa/selective-comparison.json). Перед изменениями прочитан [отчёт о production snapshot после 15.11](selective-server-changes-2026-11-15.md).

Проверенные контракты:

- Сначала сохраняется лид и подтверждается `success=true` от Basin; только затем формируется Lead. Открытие формы и отказ/таймаут Basin не создают конверсию.
- Browser `Lead.eventID` и CAPI `Lead.event_id` используют один submission UUID. Телефонный клик остаётся отдельным custom `Call`, как в исправленном Selective; это не подтверждённая заявка Basin.
- CAPI работает независимо от загрузки Pixel. Receipt принимает только уже принятую заявку той же сессии; не создаёт новый лид из произвольных данных браузера.
- Receipt: POST, CSRF, Origin/Sec-Fetch-Site, ownership HMAC, UUID, allowlist, 4 KiB, throttle 30/min. Неизвестная/чужая заявка — 404; неизвестные поля — 422; CSRF — 419; размер — 413; throttle — 429.
- Повторная доставка использует исходный сохранённый immutable payload, время и ID; введённые в receipt email/phone/price не могут его заменить. Успешный `events_received=1` сохраняет `capi_sent_at`; дальнейшие receipt не отправляют событие снова.
- Marketing consent нужен и в момент принятия заявки, и в момент отправки. GPC, отказ и отзыв согласия блокируют tracking и передачу атрибуции. После отзыва raw matching-поля удаляются из flash.
- Email/phone/name/external_id берутся из сохранённого Lead; сервер хеширует нормализованные значения один раз. IP, user agent, fbp/fbc передаются без хеширования. Token остаётся серверным; тестовый код в production запрещён.
- После успешной доставки `/capi.php` сохраняет нативный JSON Meta (`events_received`, `messages`, `fbtrace_id`), иначе сообщает `accepted`/`delivered`. Обе формы ответа сохранены.

Дополнительные исправления относительно эталона:

1. Browser advanced matching теперь нормализует US-телефон с кодом `1`, email и имена согласованно с PHP CAPI. Сохранён предусмотренный production snapshot повторный Pixel init перед Lead; живая проверка предупреждений Meta по-прежнему нужна.
2. `200` с `delivered: false` больше не помечает receipt как окончательно доставленный: последующий вызов может повторить проверку с тем же ID. Доставленный ответ по-прежнему подавляет повторы.
3. При скрытом неподтверждённом stock browser и CAPI используют один fallback — ID автомобиля из БД. Обе серверные ветки inquiry используют ту же публичную идентичность; старый stock не выдаётся за stock Kenny’s.
4. Новый и обновляемый managed Nginx vhost используют Laravel-маршрут `/capi.php`, лимит тела 4k и FastCGI buffers минимум `16k / 8 × 16k / 32k`. Старые меньшие значения повышаются, большие сохраняются с согласованным размером остальных буферов. TLS сохраняется; повторная обработка не дублирует блоки. Это покрыто изолированными deployment-тестами.

Тест с пятью UTM по 255 символов и fbclid 255 подтверждает HTTP 200 consent и размер заголовков больше 4 KiB, но меньше 16 KiB. Это проверка ответа приложения, а не заявление о живой проверке production Nginx или рекламной ссылки.

## Проверка и артефакты

- PHP: `php artisan test --compact --colors=never --display-skipped` — **227 passed, 4 skipped, 2 740 assertions**. Отдельный прогон CAPI/checklist — **49 passed, 408 assertions**. Четыре пропуска требуют отдельной disposable PostgreSQL acceptance-БД; за пройденные они не выдаются.
- Frontend: `npm test` — четыре файла тестов прошли, включая consent/events/deduplication, pending receipt retry, matching normalization, gallery и формы.
- Deployment: `python3 -m unittest discover -s tests/Deployment` — 25 тестов прошли. `bash -n deploy deployment/remote.sh` — успешно. Pint изменённых PHP — успешно.
- `npm run build` — успешно. Два предупреждения Vite о public font URLs проверены в браузере: оба локальных WOFF2 загружаются, HTTP-ошибок нет.
- Браузер: **36 открытий 12 страниц** на 375 / 768 / 1440 px; без горизонтального переполнения, runtime JS errors и HTTP-ошибок. Contact modal проверен на всех трёх ширинах: обязательность языка/email/телефона, выбор Español, US-маска, текст оплаты, Escape.
- Скриншоты и результаты: [kennys-checklist-qa](../../artifacts/kennys-checklist-qa), [results.json](../../artifacts/kennys-checklist-qa/results.json). QA использует изолированную SQLite `/tmp/sw-acceptance-kennys-checklist.sqlite` с одной явно обозначенной preview-записью, не реальный feed Kenny’s.
- **5 691 общий файл** фотографий автомобилей, оригинальных портретов, storage и import-исходников совпадает с Selective по SHA-256. Изменений/удалений в этих общих файлах нет. Новые WebP занимают около 304 KiB.
- Новые портреты: `public/images/kennys/team/*.webp`. Генерация — built-in `image_gen`; все восемь просмотрены. Полные финальные промпты и точные пути: [kennys-team-prompts-2026-11-26.json](kennys-team-prompts-2026-11-26.json).
- Изменения конфигурации применены через локальный `config:clear`. Список **52 изменённых исходных файлов**, новых компонентов/тестов/портретов/отчётов и `.env.example`: [source-changes.json](../../artifacts/kennys-checklist-qa/source-changes.json). Исходные файлы в ходе этой сверки не удалялись.

Структура обязательных buyer-страниц дополнительно сверена с текущими [Home](https://dealoneautosales.com/), [Warranty](https://dealoneautosales.com/warranty) и [Guarantee](https://dealoneautosales.com/money-back-guarantee) эталона. Его реквизиты, портреты и дополнительные обещания в Kenny’s не переносились.

## Оставшиеся внешние проверки и деплой

- Пользователь подтвердил отсутствие актуального feed. До его получения нельзя подтвердить состав inventory, Our Price, mileage, собственные stock numbers и отсутствие читаемого VIN/неподтверждённого одометра на фотографиях. После импорта нужны review и только затем `INVENTORY_DEALER_DATA_VERIFIED=true` / `INVENTORY_PHOTOS_REVIEWED=true`. Эти флаги не заменяют проверку данных.
- Production secrets/окружение не читались и не менялись. Реальная доставка Basin/email, Meta Test Events, advertiser event settings для Call, живая browser/server deduplication, рекламный mobile-переход, DNS/HTTPS/VPS и 502 не проверялись. В локальных функциональных тестах внешние HTTP/email подменены fakes, Pixel отключён.
- Оригинальный Google Sheet и полный актуальный внешний документ Лео не предоставлены; Drive-поиск Kenny/MetaPixel результата не дал. Использованы локальная спецификация и исправленный Selective snapshot. Google Sheet не изменялся; сообщения Лео не отправлялись.
- `.git` Kenny’s — пустой недоступный как репозиторий каталог. Ветку, remote и Git diff подтвердить нельзя. Репозиторий не инициализировался, ветки не переключались, commit/push не выполнялись.
- Production deployment **не выполнялся**. Изменения локальные; готовность публичного запуска не заявляется до внешних проверок.
