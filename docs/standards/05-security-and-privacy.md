# 05 — Безопасность, приватность и runtime secrets

## Безопасность форм и CAPI

- Серверная валидация Laravel Form Request (либо эквивалент действующего проекта) обязательна, даже при валидирующем Vue UI.
- Проверять CSRF, throttle, honeypot `website`, UUID, payload fingerprint, транзакционность и конкурентность.
- `/capi.php`: POST only, CSRF, same-origin, rate limiting, лимит 4 КБ, allowlist входящих полей, session ownership и accepted submission.
- Не использовать браузерный payload как источник персональных контактов или доказательства серверной конверсии.
- Meta matching data — нормализовать и хэшировать на сервере; URL без query/fragment; logging без PII/токенов/сыра Graph API.
- Marketing consent — осознанный пользовательский выбор; проверять при submit и delivery. Не пытаться обходить блокировку рекламного трекинга.

## Границы Git и public assets

**Никогда не коммитить:** production `.env`, access/refresh/API tokens, CAPI secrets, `.bak` и дампы, server backups, файлы личных данных, временные логи, runtime cache с секретами, массовую рабочую медиатеку `public/images/vehicles` без отдельного и проверенного решения на version control.

**Можно коммитить при нормальной проверке:** конфигурационные шаблоны без ключей, исходный код, схемы, тестовые fixtures без реальных контактов, утверждённые логотипы/статические ресурсы, фиксацию контракта.

До commit просмотреть `git status`, staged diff, список больших/чувствительных файлов. При обнаружении секрета **не публиковать** его и организовать отдельную процедуру ревокации/ротации, если секрет уже раскрылся.

## `.env` и права runtime

Production-пример от 01.12.2026 (MS Auto Sales VPS):

```text
owner: deployer
runtime group: www-data
mode: 0640
```

Это **пример конкретного VPS**, не универсальная команда для произвольного сервера. Смысл инварианта: PHP-FPM и queue worker должны читать переменные окружения через надлежащие права, без world-readable secrets. На этом VPS потеря доступа после `config:clear` приводила к пустому `APP_KEY` и fallback на SQLite.

Для другого сервера: выяснить реального пользователя FPM, group, process manager и deployment layout. После очистки config cache сверить *эффективную конфигурацию* без вывода секретов, а также здоровье FPM/queue и подключение к целевой БД.

## Дополнительная проверка перед релизом

- [ ] Нет raw PII/secrets в коде, фронтенде, логах и Git.
- [ ] Consent проверяется в backend, не только в JS.
- [ ] Logout/session isolation не позволяют связывать чужие submissions.
- [ ] Безопасные redirect и корректная server-side validation.
- [ ] Доступ к `.env` есть у runtime-процессов, но нет у внешнего пользователя.
- [ ] Очистка кэша/рестарт worker не ломают `APP_KEY` и подключение к production DB.
