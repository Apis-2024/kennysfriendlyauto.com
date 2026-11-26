# Подтверждённая спецификация Meta и адаптация Laravel

Дата: 2026-10-27. Источник: [MetaPixel-Documentation](https://docs.google.com/document/d/1sWTvct6-DwGewp9Te25gz1JkHd8ICHXc/edit), версия 2.0 / 2026.
Документ прочитан через существующий авторизованный Chrome и экспортирован для анализа. Его пример относится к River Valley Powersports; чужие Pixel ID, контакты и credentials в реализацию не перенесены.

## Извлечённый контракт

| Событие | Подтверждённый trigger | Browser payload | Server payload |
|---|---|---|---|
| PageView | Открытие страницы, включая страницу подтверждения в примере | Уникальный eventID | CAPI для PageView в документе не предусмотрен |
| ViewContent | Открытие карточки | content_ids: [stock], content_type: product, value: цена, currency: USD | CAPI для ViewContent в документе не предусмотрен |
| Lead | Заявка принята Basin, показано подтверждение | Те же данные автомобиля и eventID заявки | event_name, event_time, event_id, action_source=website, event_source_url, user_data, custom_data |

Документ описывает bike-view.php → Basin → thank-you.php. Браузер и `/capi.php` отправляют Lead с одним ID. В user_data сервер хеширует email, телефон, имя и фамилию SHA-256 после нормализации; IP, user agent, fbp/fbc остаются нехешированными. Тестовый код — отдельное поле верхнего уровня.

Дополнительные детали документа:

- UTM первого перехода: source/medium/campaign/content/term, 30 дней, передаются Basin.
- `_fbc`: из fbclid, формат `fb.1.<timestamp_ms>.<click_id>`, 90 дней при отсутствии существующего cookie.
- `lead_event_id`: новый ID на отправку, 20 минут в cookie в исходном примере.
- Исходный пример хранит контактные данные и сведения автомобиля в cookies на 30 минут, затем читает их на thank-you.php.
- Browser advanced matching в примере использует нормализованные email/телефон/имена; server CAPI хеширует их.
- `test_event_code` в примере берётся из URL и сохраняется на час.
- Lead запрещено выводить из одного лишь посещения формы; нужен успешный приём Basin.
- Пример ViewContent использует `vc-<stock>`; для нового посещения в нашей реализации генерируется новый UUID, чтобы разные просмотры не сливались.

## Реализованная матрица

Все browser и CAPI события требуют действующего Marketing consent. Pixel и CAPI включаются независимо конфигурацией.

| Действие | Event | Browser trigger | Server trigger / CAPI | Параметры | ID и повторы | Проверки |
|---|---|---|---|---|---|---|
| Открытие страницы / Inertia navigation | PageView | После готовности Pixel или смены URL | Нет | eventID | UUID; повторная готовность на том же URL не дублирует | Frontend test |
| Карточка автомобиля | ViewContent | Готовность Pixel на карточке | Нет | stock (fallback: ID), product, цена, USD | UUID на просмотр; повторный вызов внутри страницы подавлен | Frontend test; browser карточка |
| Применённый поиск каталога | Search | Успешный ответ применения фильтров | Нет | search_string, content_category=inventory | UUID, одинаковый запрос подавлен, интервал ≥1 сек | Frontend test; HTTP фильтры |
| Contact / Vehicle Inquiry / Quote | Lead | Только success flash от сервера | После подтверждения UseBasin | form_type; для автомобиля stock/product/value/USD из БД | UUID submission_id общий browser/server; DB, cache lock и sessionStorage | Feature и frontend tests; browser success/error |
| Warranty / Delivery Inquiry | Lead | Тот же подтверждённый поток | То же | warranty_inquiry / delivery form_type | То же | Feature tests; browser Warranty |
| Trade-In (Finance retired 2026-10-27) | Lead | Тот же подтверждённый поток | То же | trade_in form_type; без финансовых предпочтений в Meta | То же | HTTP mock для обоих endpoints |
| Открытие формы / Submit / телефонный клик | Нет | Нет конверсии | Нет | — | — | Frontend test; `/tracking/call` отсутствует |
| Подтверждённое бронирование | Schedule не реализован | Нет подтверждённой системы бронирований | Нет | — | — | Требование не подтверждено |
| Завершённое обращение по телефону | Contact не реализован | Клик не доказывает завершённый контакт | Нет | — | — | Требование не подтверждено |

Search — локальное расширение предварительной матрицы задачи; в документе нет Search/Contact/Schedule. Оно не отправляется через CAPI. Утверждение о точном соответствии дополнительного Search бизнес-контракту требует согласования LEO.

## Отличия от файлового примера, которые требуют согласования при приёмке

1. Laravel возвращает подтверждение в текущую Inertia-страницу; отдельная thank-you.php не нужна. Raw PII не помещается в cookies, URL, flash или browser tracking payload.
2. CAPI вызывается сервером из подтверждённого потока, независимо от браузерного fetch. `/capi.php` — совместимый по URL защищённый receipt, не произвольный прокси.
3. Receipt принимает `{event_name: "Lead", event_id: "<uuid>"}` с CSRF и сессией. Он подтверждает только уже принятую заявку этой сессии и не отправляет Meta повторно. Legacy JSON с raw PII из ty-capi.js намеренно не поддерживается.
4. Идентификаторы matching передаются через CAPI; повторный Pixel init с PII и browser advanced matching из примера не добавлены. Инициализация Pixel одна на документ.
5. Тестовый код задаётся только на сервере в staging. URL/cookie посетителя не может переключить production-событие в диагностику. Production с заполненным кодом отклоняется проверкой, CAPI не отправляет такие события.
6. Consent обязателен для необязательного tracking, даже если исходный пример запускает его сразу.

Это функциональная и безопасная адаптация событий к существующей архитектуре, а не побайтовая копия PHP/JS из документа. Полное соответствие именно legacy-протоколу без согласования этих отличий не заявляется.


Client acceptance correction: see [current verification](meta-capi-verification.md). Finance endpoints are retired and warranty uses `warranty_inquiry`; this supersedes earlier active-form matrices.
