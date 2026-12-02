# 04 — Meta Pixel, CAPI, consent и deduplication

**Обязательный инвариант эталона:** Meta — дополнительный рекламный канал. Его состояние не определяет успех бизнес-лида.

## Решение «разрешён ли Meta Lead?»

Meta `Lead` допустим, только когда одновременно соблюдены все условия:

1. Имеется **подтверждённый, сохранённый бизнес-лид** / accepted `LeadSubmission`.
2. Marketing consent был положительным **при отправке формы**.
3. Marketing consent остаётся положительным **при receipt/delivery**.
4. `preferred_contact_language === 'English'` (точное сравнение по эталону).
5. Доставка не дублирует уже обработанное событие с тем же `submission_id`/`event_id`.

**Español:** сохранить/доставить как обычный бизнес-лид через БД, UseBasin, notifications; **не** отправлять Pixel `Lead` и CAPI. Смена этого бизнес-правила требует явного требования, тестов и пересмотра consent/eligibility. Это не географическое правило и не языковая рекомендация для UI — это задокументированный gate рекламной конверсии.

## Согласование event_id

```text
form.submission_id (UUID)
        |                 \
        v                  v
browser Pixel Lead     server Meta CAPI Lead
     eventID                  event_id
        \                  /
         identical UUID => Meta deduplication
```

- Один UUID — один логический Lead. Не генерировать отдельный случайный event ID для browser и server.
- Browser `trackLead()` и `confirmServerLead()` требуют `meta_language_eligible === true`.
- Дополнительные in-memory и `sessionStorage` защитные множества предотвращают повтор browser-event/receipt, но **не заменяют серверную идемпотентность**.
- `Call` при клике телефона — отдельный custom event; page view, открытие формы и phone click **не** создают `Lead`.

## Эталонный server contract

- `LeadTrackingService`: включает `meta_language_eligible` в snapshot (`true` лишь для English).
- `LeadSubmissionService`: формирует `capi_payload` лишь при language eligible + marketing consent.
- CAPI retry/delivery **повторно** проверяет eligibility и consent.
- Для legacy submissions без нового флага допустим fallback к **сохранённому** `lead.payload.preferred_contact_language`, не к изменяемому состоянию браузера.
- `MetaCapiService::sendLead()` возвращает `LanguageExcluded` и **не вызывает Graph API**, если язык не English.
- `receipt_data` с контактами/Meta identifiers доступен браузеру только eligible + consented событию.
- На успехе CAPI записывается `capi_sent_at` и ограниченный безопасный ответ; ошибка не откатывает accepted business lead.

Названия классов подтверждены в **референсе MS Auto Sales**. В новом коде применять контракт, даже если реализация названа иначе.

## `/capi.php` как защищённый receipt bridge

Нельзя принимать `/capi.php` как открытый endpoint для создания conversion по любому `event_id`.

**Необходимо:**

- `POST` only; CSRF; same-origin; rate limiting; **максимум 4 КБ**.
- Строгий allowlist полей; неизвестные/произвольные поля отклоняются.
- Подтверждённый `LeadSubmission`, связанный с **текущей сессией**.
- Событие берётся из **сохранённого серверного immutable snapshot**, а не из недоверенного claims/контактных данных клиента.
- Повторно применить language+consent eligibility; не создавать новый бизнес-лид.

## PII, matching и transport

- Нормализовать и **хэшировать на сервере** email, phone, name, external ID согласно действующей реализации/Meta-спецификации.
- Принимать только валидированные `_fbp`/`_fbc` identifiers; включать их в deferred advanced matching, когда разрешено.
- Минимизировать context: IP/UA, безопасный `event_source_url` без query/fragment, необходимый business context.
- Не записывать/показывать сырые contacts, access token, request/response body Graph API в логах.
- В JS/HTML не публиковать server CAPI access token.

## Конфигурация разных дилеров

- Для MS Auto Sales в проверенном серверном `.env` использовались `META_PIXEL_ID=14029426847` и `META_PIXEL_ENABLED=true`. **Это не дефолты новых сайтов.**
- В новом сайте ID и CAPI доступ определять отдельно; секретный token хранить **только в защищённом runtime environment**.
- После изменения Pixel ID: очистить config cache, перезапустить queue worker и проверить конфигурацию в реально работающих процессах.
- `php artisan app:integrations:check` проверяет **наличие/формат конфигурации**, но **не доставку** в Meta.
- Действительное соответствие access token и Pixel ID, reception/dedup проверить через **Meta Events Manager → Test Events / Diagnostics** с разрешённым тестовым сценарием; не создавать фальшивый production Lead без авторизации.

## Тесты

| Сценарий | Бизнес-лид | Pixel Lead | CAPI Lead |
|---|---|---|---|
| English, consent на submit и receipt, accepted | Да | Разрешён | Разрешён, общий event_id |
| English, consent отсутствует на submit | Да | Нет | Нет |
| English, consent отозван к receipt/delivery | Да | Нет | Нет |
| Español, даже при consent | Да | Нет | Нет; `LanguageExcluded` |
| Нет подтверждённого submission | Нет Meta-конверсии | Нет | Нет |
| Неизвестный/чужой `submission_id` в `/capi.php` | Не создавать новый | Нет | Нет |
| Повтор receipt по одному событию | Без дубля | Без дубля | Без дубля |
| Временный сбой Graph API | Сохраняется | По eligible-flow | Ошибка логируется безопасно, бизнес-лид не отменяется |

Отдельно тестировать: разные `event_id` запрещены; payload >4 КБ, неподходящий метод, неверный origin/CSRF, rate limit, arbitrary fields, legacy eligibility, валидные/невалидные `_fbp`/`_fbc`, уже успешный `capi_sent_at`.
