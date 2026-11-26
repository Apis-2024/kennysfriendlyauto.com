# Meta Pixel и CAPI: аудит и результат

Дата: 2026-10-27. [Спецификация и event matrix](meta-specification.md) — отдельный документ с источником и всеми архитектурными отличиями.

## До изменений

В проекте уже были consent-gated Pixel (`CookieConsentBanner.vue`), browser service, CAPI service, attribution middleware и lead tracking. GTM или второго Pixel bootstrap в просмотренном frontend не найдено. Существовавший `/tracking/call` считал телефонный клик Lead и позволял клиенту инициировать server conversion; он удалён. Дублирующая новая система Pixel не добавлялась.

## Что наблюдалось на Beers Motors

Источник: [главная](https://beersmotors.net/) и [карточка автомобиля](https://beersmotors.net/unit-view.php?slug=2025-gmc-yukon-xl-denali-ultimate), существующий Chrome пользователя, read-only inspection DOM/script elements.

- Один inline `fbq` bootstrap с загрузкой `connect.facebook.net/en_US/fbevents.js` и init их собственного Pixel. Чужой ID не перенесён и здесь не публикуется.
- На главной — `PageView`; на карточке — `PageView` с UUID `window.fbEventID` и чтением `_fbp`/`_fbc` в inline helper.
- Подключены `/js/utm-tracker.js`, `/js/fbclid-tracker.js`, `/js/lead-tracking.js`.
- Форма quote на карточке имеет внешний Basin action другого проекта, поля form_type/equipment/name/email/phone/zip_code/comments. Inline обработчик делает fetch с Accept JSON и вызывает `window.TrackLead(form)` только после HTTP success.
- Навигация и карточка ссылаются на delivery/warranty/guarantee и показывают коммерческие сроки другого дилера. Они не перенесены.

Ограничения наблюдения: публичный lead-tracking.js блокировался browser client, shell DNS для домена недоступен; доступный browser inspector не предоставляет network/performance и значения cookies. Поэтому фактические CAPI requests, cookie lifetimes, ViewContent/Lead payload на проводе и наличие server handler у Beers **не подтверждены**. Реальная форма другого бизнеса не отправлялась. PHP source или server secrets не получались. В доступных warning/error console logs референса записей не было; это не доказательство полной работоспособности tracking.

## Google Docs

Документ доступен и прочитан авторизованно. Подтверждены PageView, product ViewContent и Lead после Basin success, общий event ID, SHA-256 matching, `_fbc`, UTM и роль `/capi.php`. Пример относится к другому бизнесу. Полная матрица, поля и изменения протокола находятся в [meta-specification.md](meta-specification.md).

## Реализация

- Browser: PageView, ViewContent, Lead; Search после применённого запроса как отмеченное в спецификации локальное расширение. Contact/Schedule без подтверждённого бизнес-действия не создаются.
- Server: только подтверждённый Lead после `success: true` UseBasin. Цена, stock и vehicle context берутся из доступного автомобиля в БД.
- Browser `eventID` и CAPI `event_id` равны сохранённому submission UUID. Новый намеренный запрос получает новый UUID. DB idempotency, cache lock и browser sessionStorage предотвращают повторную отправку при повторе POST, смене flash props и восстановлении истории.
- CAPI: website action_source, текущий event_time, URL без query/fragment, hashed normalized em/ph/fn/ln; IP/UA/fbp/fbc не хешируются. Пустые matching fields исключены, формат cookies проверяется. Message, VIN trade-in, кредитные предпочтения и прочие поля формы не передаются Meta.
- Token только в server config, передаётся Authorization header, не URL. Логи содержат status/class/event UUID/type, без body и PII.
- До трёх попыток на connection/429/5xx с тем же payload, time и ID. Постоянные 4xx не повторяются. Синхронная ограниченная отправка, не отдельная unmanaged PHP-система; после исчерпания попыток остаётся диагностическая запись в логах, фонового replay/outbox нет. Максимальный сетевой бюджет Meta около 6 секунд плюс задержки и network overhead.
- UseBasin failure и Meta failure диагностируются раздельно; уже принятый lead остаётся успешным при ошибке Meta.
- URL `/capi.php`: POST-only Laravel receipt; CSRF, session ownership, допустим только Lead и существующий accepted UUID, 4 KiB body, rate limit. Неподтверждённый UUID — 404, произвольные поля/credentials/event names — 422. Ничего не пересылает повторно. Nginx exact location передаёт URL в Laravel.

## Конфигурация и согласие

`META_PIXEL_ENABLED`, `META_PIXEL_ID`, `META_CAPI_ENABLED`, `META_CAPI_ACCESS_TOKEN`, `META_CAPI_API_VERSION`; старый `META_GRAPH_API_VERSION` оставлен как fallback. `META_CAPI_TEST_EVENT_CODE` разрешён только для staging. `META_ALLOW_NON_PRODUCTION` — существующий явный переключатель для разрешённой отладки. Default flags выключены.

Consent остаётся серверным encrypted HttpOnly cookie. До Marketing согласия Pixel не загружается, CAPI и attribution не отправляются. Accept сохраняет первые UTM/fbclid текущего landing page сразу; UTM — 30 дней, fbc — 90 дней. Отзыв удаляет cookies и вызывает Pixel consent revoke. Повторное разрешение возобновляет tracking текущей страницы без повторного init. Contact forms работают и при отказе.

Изолированно выполнены config:cache → app:integrations:check → config:clear с тестовым environment path и фиктивным APP_KEY, без production secrets. Production test code отклоняется также runtime guard.

## Проверки и BLOCKED

PASS: PHP HTTP mock tests для payload, хеширования, consent/отзыва/подделки, retries, production test-code guard, accepted-only flow, idempotency и receipt. Frontend test проверяет PageView/ViewContent/Search/Lead, IDs, consent, повтор и отсутствие Lead для phone/form open. Browser проверены страницы, success/error форм, gallery и отсутствие доступных console warnings/errors на просмотренной локальной карточке; внешняя Pixel библиотека в локальной проверке отключена.

**BLOCKED — внешняя приёмка:** нет разрешённого тестового Pixel/dataset и настроенных test credentials; Meta Events Manager / Test Events и Meta Pixel Helper не использовались. Реальные browser+server события, качество matching и deduplication в Meta не подтверждены. Тестовые события не отправлялись в production dataset.

Требуется согласование LEO по отличиям от legacy cookies/thank-you/advanced matching/ty-capi JSON и по Search. Нельзя объявлять реализацию полностью соответствующей legacy-протоколу или прошедшей production tracking acceptance до этой проверки.
