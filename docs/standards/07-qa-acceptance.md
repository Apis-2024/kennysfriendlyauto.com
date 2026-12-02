# 07 — QA / acceptance checklist для дилерского сайта

> Заполнить фактическими результатами. Галочка без выполненной проверки не считается доказательством.

## A. Автоматические проверки

Эталонный набор MS Auto Sales на 01.12.2026:

```bash
php artisan test
npm test
npm run build
php artisan app:integrations:check
```

По отчёту эталон прошёл **93 PHP tests / 1 568 assertions**, **11 JS tests**, production build и config integration check. **Это исторические числа, не обязательная квота для следующих сайтов.** В новом проекте выяснить актуальные команды, сохранить результаты в task report.

- [ ] Backend suite прошёл (команда/число тестов/исключения указаны).
- [ ] Frontend suite прошёл.
- [ ] Production assets собираются.
- [ ] Config check прошёл и не выдан за проверку Graph API.
- [ ] Миграции и тестовые fixtures обновлены при необходимости.

## B. Бизнес-лиды и формы

- [ ] Обе формы (contact и vehicle inquiry либо их локальные аналоги) отправляют валидные данные.
- [ ] Требуемые email/US phone/language (или согласованный вариант) валидируются **на сервере**.
- [ ] UUID формируется корректно и обновляется после успешной отправки.
- [ ] Honeypot, CSRF, throttle и ошибочная валидация работают.
- [ ] Идентичная повторная отправка идемпотентна.
- [ ] Payload collision на прежнем UUID отвергается.
- [ ] Конкурентные отправки не порождают дубли.
- [ ] Неопределённая внешняя доставка не ретраится слепо.
- [ ] UseBasin/primary delivery и notification не зависят от Meta.
- [ ] Inquiry для недоступного/непубличного авто отклоняется.

## C. Meta и согласие

- [ ] Использован Pixel ID именно этого сайта, не ID из референса.
- [ ] English + consent at submit & receipt + accepted → eligible.
- [ ] Español + consent → бизнес-лид есть, Pixel/CAPI нет (`LanguageExcluded`).
- [ ] English + no marketing consent → бизнес-лид есть, Pixel/CAPI нет.
- [ ] Consent отозван перед receipt → Meta не отправляется.
- [ ] Pixel `eventID` и CAPI `event_id` равны `submission_id`.
- [ ] Page view/open form/phone click не создают Lead; phone click — только custom `Call` где предусмотрено.
- [ ] Повторные browser events / `/capi.php` receipt блокируются.
- [ ] `/capi.php` POST-only, CSRF, same-origin, rate limit, ≤4 КБ, allowlist; session ownership проверено.
- [ ] No raw PII в CAPI/log; `_fbp`/`_fbc` валидируются.
- [ ] Legacy language eligibility и refusal/retry проверены.
- [ ] Реальная доставка и dedup Meta проверены в Events Manager (или явно помечены **не проверено**).

## D. UI и контент

- [ ] Home, inventory, VDP, about, team, contact, footer, карта протестированы на 3 классах viewport.
- [ ] Навигация, все CTA, telephone link, email link, формы, scroll/focus, меню работают.
- [ ] Данные авто из feed/таблицы: price, mileage, condition, year/make/model, availability, images.
- [ ] VDP: описание видно без скрытого `details`; features expand/collapse доступен и корректен.
- [ ] Только проверенные фото/достоверные alt, нет фальшивых dealership/staff/reviews.
- [ ] Иконки, logo, SEO, OpenGraph, canonical, PWA/manifest согласованы.
- [ ] Переходы и scroll анимации не препятствуют reduced-motion accessibility.
- [ ] Site-specific 410/redirect/status корректны, links не ведут на удалённые страницы.

## E. Git и production

- [ ] Diff проверен, нет `.env`, secrets, `.bak`, дампов и случайного inventory media.
- [ ] Прежние локальные изменения не потеряны.
- [ ] Deployment/rollback понятны и соответствуют репозиторию.
- [ ] После обновления config cache queue/FPM перечитывают корректные переменные.
- [ ] Проверены правильный DB target, runtime права `.env` и работа queue.
- [ ] Live endpoints дают ожидаемые HTTP statuses.

## Итоговая запись

```text
Site / branch / commit:
Reviewed files:
Executed tests and results:
Manual checks performed:
Meta Events Manager: confirmed / not verified / not applicable
Production deploy: done / not done
Outstanding risks:
Explicit deviations from reference:
```

**Запрещено** отмечать Meta как `confirmed`, опираясь только на Pixel ID в HTML и `app:integrations:check`.
