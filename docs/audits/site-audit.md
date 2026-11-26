# Selective Wheels: итог технического аудита

Дата: 2026-10-27. Ветка: `dev`; начальное рабочее дерево было чистым. Работа выполнена в текущей ветке без commit, push, переключения веток и production mutations.

**Статус:** реализация и локальная автоматизированная регрессия выполнены; полная внешняя приёмка BLOCKED по пунктам ниже. Отчёт не объявляет production-сайт или live Meta tracking проверенными.

## Найдено и исправлено

- Warranty/Delivery отсутствовали как полноценные страницы, старые URL вели в Contact. Добавлены нейтральные Warranty Information, Return Policy и Delivery Information с FAQ, inquiry и связями header/footer/vehicle/sitemap.
- Условия других дилеров не перенесены; money-back URL перенаправлен на информационную Return Policy.
- UseBasin отсутствовал. Все lead endpoints используют единый серверный flow с сохранением заявки, проверкой ответа провайдера, защитой от повторов, CSRF, rate limit и honeypot.
- Телефонный клик ошибочно отправлял Lead browser+CAPI. Удалены эти конверсии и публичный call conversion endpoint; Lead требует фактического Basin acceptance.
- Упорядочены browser/server ID и product parameters, matching, retry и consent; `/capi.php` реализован как защищённый Laravel receipt, с оговорёнными отличиями от legacy JSON.
- В Terms были MSM Auto / New York, а header/footer визуально показывали MSM Auto. Удалены старые SVG-логотипы, добавлен Selective Wheels wordmark, обновлены SVG/PNG/ICO favicons. Конфиг `site.logo` и fallback используют новый файл. Штатная палитра сохранена. Заказчик может заменить созданный wordmark утверждённым brand asset.
- Устранено сужение shared site props в VehicleController: на vehicle details сохраняются контакты и canonical domain.
- Поправлены focus management для мобильных filters, gallery и success state modal, показ provider validation errors и сохранение данных формы.
- Deploy-модуль усилен без замены другим скриптом; README и deployment README актуализированы. Добавлена недеструктивная таблица idempotency.

## Проверенные страницы и функции

| Область | Метод и результат |
|---|---|
| Home, About, Contact, Finance, Trade-In, legal | HTTP 200 в PHPUnit; Home и контактные CTA просмотрены в локальном Chrome |
| Inventory | SQL fixtures: filters, sort, pagination, empty state, available-only; просмотр мобильного каталога |
| Vehicle detail | Данные из БД, SEO props, unpublished/sold → 404; browser modal, stock/price и policy links |
| Images | Existing fallback тест; локальные file-backed gallery fixtures, смена фото ArrowRight, Escape, Tab и возврат фокуса |
| Warranty/Return/Delivery | HTTP, заголовки, sitemap, redirects; desktop Warranty/mobile Delivery и inquiry |
| Все lead forms | HTTP mocks для Contact/modal/vehicle/finance/trade-in/warranty/delivery; в браузере Warranty success и vehicle refusal→retry→success |
| Navigation/footer | Просмотр links; mobile menu, Escape и возврат фокуса; buyer info links в header/footer/details |
| Responsive | Проверено desktop и 390×844; drawer filters focus trap и gallery controls. Это spot-check, не полный device lab |
| SEO/sitemap/robots | SeoHead сохранён, canonical из shared site domain; новые страницы в sitemap, hidden vehicles исключены; robots/admin restrictions и Nginx fallback |
| Privacy/tracking | Consent before tracking, attribution после accept, revoke, server credential isolation и accepted-only conversions — tests |
| Admin/email | Guest redirect `/admin`, lead storage и Mail queue mock; реальный admin login, upload и доставка Resend не проверялись |
| Console | На просмотренной локальной vehicle page доступные warn/error logs пусты. Локальный Pixel отключён, внешняя отправка не имитировалась реальной библиотекой |
| Build | PASS; две существовавшие Vite warnings о runtime-resolved `/images/sections/msm-cta-road*.webp`. Файлы существуют и были загружены локальной галереей; generated build не редактировался вручную |

Browser QA использовал отдельную SQLite-базу и временный environment/storage в `/tmp`; synthetic fixtures и HTTP mocks не затрагивали рабочую или production БД. В форме использовались исключительно тестовые контактные данные. Локальный web server после проверки остановлен.

## Верификация

```bash
vendor/bin/pint --dirty
php artisan test --compact
npm test
npm run build
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Deployment -v
bash -n deploy deployment/remote.sh
git diff --check
```

Результат финальной проверки: PHP **41 tests / 434 assertions**; frontend **1 test scenario** с проверками четырёх событий, consent, ID, повторов и triggers; deployment **8 tests** с subtests ошибок; build и shell syntax PASS. Форматирование применялось только к изменённым PHP-файлам. Также выполнены `route:list` и изолированный `about`, config cache cycle. Если код меняется после этого отчёта, проверки требуется повторить по затронутым областям.

## BLOCKED / ручная приёмка

1. `https://selectivewheelspa.com/` при проверке из Chrome вернул `ERR_CONNECTION_REFUSED`. Production public pages/network/console и реальные загруженные автомобили не проверены. Локальные SITE defaults корректны; фактические серверные SITE_* и явно заданный SITE_LOGO нужно сверить перед rollout. Найденный локальный environment drift не исправлялся редактированием `.env`.
2. Нужен разрешённый test Meta dataset с настроенными server credentials и доступом к Events Manager. Live browser+server deduplication, Pixel Helper и matching quality не подтверждены. Другие Pixel IDs/tokens не копировались.
3. Требуется согласование LEO по Laravel адаптации legacy tracking и предварительному Search. Документ доступен, но полное соответствие его файловому протоколу не заявляется.
4. Нужна внешняя staging-проверка Basin inbox/ограничений и email worker/Resend. Реальные формы референсов или production не отправлялись.
5. Нужны фактические Warranty/Return/Delivery условия и review legal templates владельцем/юристом. Сейчас страницы намеренно информационные.
6. Нужна отдельная Ubuntu VM для полного initial/repeated/update/rollback infrastructure test, PHP 8.5 и Node 22.12+ validation. Изолированные command mocks не подменяют такую приёмку.

## Подробные документы

- [Warranty / Guarantee / Delivery](warranty-guarantee.md)
- [UseBasin](usebasin.md)
- [Meta Pixel / CAPI](meta-pixel-capi.md)
- [Подтверждённая Meta specification и event matrix](meta-specification.md)
- [Deployment](deployment.md)
