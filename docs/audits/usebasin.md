# UseBasin: реализация и проверка

Дата: 2026-10-27. Ветка: `dev`. Реальные заявки провайдеру не отправлялись.

## Поток

Frontend → внутренние POST `/contact`, `/inventory/{slug}/inquiry`, `/trade-in` → Form Request → `LeadSubmissionService` → существующие lead services / БД → `UseBasinService` → подтверждение провайдера → Meta → очередь email → success.

Настройка только на сервере:

```dotenv
USEBASIN_FORM_ENDPOINT=https://usebasin.com/f/576863b9473a
```

Endpoint находится в `config/services.php`, не передаётся shared props и не включён в JS. Статическая проверка исходного frontend и production bundle не обнаружила внешний form endpoint или CAPI access-token configuration.

[Документация Basin](https://docs.usebasin.com/creating-forms/form-backend/) допускает JSON с `Accept: application/json`. Laravel проверяет одновременно HTTP 2xx и JSON `success: true`; redirect, HTML страницы ошибок и неопределённый ответ успехом не считаются. Фактический контракт аккаунта и доставку в его inbox ещё нужно проверить разрешённой staging-заявкой.

## Все найденные формы

| Форма | Внутренний маршрут | Тип |
|---|---|---|
| ContactModal: header, hero, footer, sticky bar, Contact page | `/contact` | contact |
| ContactModal: автомобиль / запрос информации или quote | `/contact` | vehicle_inquiry; автомобиль проверяется в БД |
| ContactForm (включая Warranty и Delivery) | `/contact` | contact / warranty_inquiry / return_inquiry / delivery по теме |
| Старый переиспользуемый VehicleInquiryModal | `/inventory/{slug}/inquiry` | vehicle_inquiry; backend сохранён |
| FinanceForm | GET/POST `/finance` → 410; component removed | retired |
| TradeInForm | `/trade-in` | trade_in |

Отдельных активных форм подтверждения appointment или Request Quote в репозитории не найдено. Запрос информации по автомобилю использует общий modal. Фильтры каталога — GET поиска, а не lead.

## Защита и повторные отправки

- CSRF Laravel сохранён; lead routes ограничены 10 запросами/минуту. Receipt `/capi.php` — 30/минуту.
- Honeypot `website`, обязательный UUID `submission_id`, серверная валидация всех полей и телефона (10–15 цифр).
- Кнопки отключаются при отправке; общий composable блокирует повторный вызов во время processing.
- Новая таблица `lead_submissions` хранит уникальный submission UUID, HMAC сессии и payload, ссылку на существующий lead, статус и неперсональный conversion receipt. Миграция добавляет таблицу без сброса данных.
- Межпроцессный cache lock на UUID. В production нужен общий lock-capable cache (штатный database cache подходит; для нескольких узлов file/array не подходят).
- Повтор принятого UUID возвращает тот же event ID; не повторяет Basin, email или CAPI. Изменённый payload с использованным ID отклоняется.
- Явный отказ Basin сохраняет локальный lead и введённые значения; повтор той же заявки использует тот же lead.
- Таймаут, непонятный ответ или прерывание после начала отправки оставляют `unknown`/`sending`: автоматическая повторная отправка запрещена, поскольку провайдер мог принять заявку. Интерфейс предлагает связаться с командой. Оператор сверяет Basin с локальной записью перед ручным решением. Автоматического reconciliation/webhook здесь нет.
- Ошибки провайдера возвращаются через validation error `submission`; форма не показывает ложный success и не очищает поля.
- Логи содержат только технический status/class/event UUID/form type; provider body, контакты, message и token не логируются.
- Email ставится в существующую Laravel очередь после сохранения lead и подтверждения Basin. Проблема почты или Meta не превращает принятый Basin lead в отказ.

`.htaccess` не используется: внешний action отсутствует за счёт серверного Laravel proxy и Nginx routing. Скрытый endpoint не заменяет CSRF/валидацию/rate limit.

## Проверки

`LeadSubmissionTest`: все типы, HTTP mocks, успешный ответ, provider rejection, HTML 200, connection failure, сохранение старых значений, повтор UUID, конкурентный lock, неизменность event ID, honeypot, phone/email, rate limit, CSRF, недоступные автомобили, Meta failure.

В браузере на отдельной SQLite-базе и HTTP mock проверены Warranty success и vehicle modal: отказ → видимая ошибка с сохранением данных → успешная повторная доставка. Никакая персональная информация реальных клиентов не использовалась.

Остаётся внешняя приёмка: владелец endpoint должен подтвердить доступ, лимиты плана, spam/domain restrictions, inbox и получателей. Production `.env` не изменялся; секреты не читались и не выводились.


2026-10-27 final client correction: finance submissions are retired; policy forms persist vehicle-interest/reference fields. See [client acceptance report](client-requirements-2026-10-27.md) for current tests and external inbox acceptance limits.
