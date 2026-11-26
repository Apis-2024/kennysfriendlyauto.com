# Deployment: аудит, исправления и границы проверки

Дата: 2026-10-27. Используется существующий `deploy` + `deployment/remote.sh`. Production deployment, SSH к реальному серверу, Git push/merge/rebase не выполнялись. Ветка осталась `dev`.

## Исправления

| Область | Результат |
|---|---|
| Local Git | Требуется чистая текущая `main`; автоматическое переключение/создание ветки удалено. Fetch и fast-forward только при реальном вызове deploy, отказ при ahead/diverged |
| SSH | BatchMode, IdentitiesOnly, ForwardAgent=no, StrictHostKeyChecking=yes, игнорирование SSH aliases через `-F /dev/null` |
| GitHub | Только `git@github.com:OWNER/REPO.git`; отдельный серверный ключ `DEPLOY_GIT_SSH_KEY`. Его read-only registration на GitHub нужно подтвердить вручную |
| Initial | Ubuntu 24.04 preflight, пакеты PHP/Composer/Node/PostgreSQL/Nginx/Certbot/cron и optional Redis; clone, env, storage, build, миграции, permissions, worker и scheduler сохранены |
| Runtime | PHP 8.3–8.5; Composer запускается именно выбранным PHP, затем check-platform-reqs. Node 22.12+ проверяется. PHP 8.5 требует доступных пакетов в заранее настроенном доверенном apt repository |
| Повторный initial | `.env`, APP_KEY и PostgreSQL entities не заменяются. Частично созданная БД без `.env` требует ручной сверки. Nginx TLS-конфигурация сохраняется |
| Nginx | Exact `/capi.php` → Laravel с лимитом 4 KiB, `/robots.txt` с Laravel fallback; прочие PHP-файлы закрыты. Managed config обновляется точечно с backup и `nginx -t` |
| Интеграции | До миграций config:clear и app:integrations:check; после optimize/config:cache повторная проверка. Отсутствующий Basin endpoint, неправильный Pixel/version, отсутствующий CAPI token и production test code дают failure без вывода значений |
| Очередь | Queue restart сохранён, email заявки ставится в очередь; worker systemd настраивается при initial |
| Health | Проверяются `/up` и `/` через реальный local vhost. При неуспехе запрашивается maintenance, команда завершается с ошибкой |
| Recovery | Предыдущий SHA сохраняется в storage/app/deploy-previous-sha и не перезаписывается no-op/retry без нового pull. Ошибки пробрасываются, автоматического отката БД нет |

Host keys нужно сверить по независимому источнику и заранее внести в known_hosts на workstation/VPS. Не использовать слепой ssh-keyscan как доказательство подлинности. Секреты Meta и Basin конфигурация остаются в application `.env` сервера; wrapper их не транспортирует и не печатает. TLS config:cache также сопровождается интеграционной проверкой.

## Выполненные изолированные проверки

Команды:

```bash
bash -n deploy deployment/remote.sh
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Deployment -v
```

8 unittest methods, все PASS; failure cases выполняются subtests:

- simulated initial и repeated initial с сохранением `.env`;
- normal update и no-op update;
- SSH failure в local `check`, strict known-host options, local dirty/wrong branch и remote wrong branch до fetch;
- Git fetch failure, Composer failure, npm failure;
- migration failure, missing `.env`, integration/Meta check failure;
- health failure с maintenance и ненулевым exit;
- recovery SHA сохраняется при no-op;
- новая Nginx конфигурация и повторное обновление существующей, сохранение TLS marker, единственный exact `/capi.php`, robots fallback, PHP 8.5 socket;
- source не выполняет deployment; запуск через stdin (`bash -se`, как SSH) действительно вызывает preflight.

Тесты запускают реальные orchestration functions с fake command binaries и временными каталогами. Root wrapper ограничен mock/локальными временными файлами. Это **не** проверка настоящего apt, PostgreSQL setup, systemd, Certbot issuance или Nginx runtime. `nginx -t` в изолированных тестах замокан; его реальный запуск остаётся в deploy-скрипте.

Изолированный Laravel CLI отдельно выполнил migrate в SQLite и config:cache → app:integrations:check → config:clear. Окружение и storage находились в `/tmp`, ключи тестовые; production secrets не использовались.

## BLOCKED перед production

Полная установка на чистой Ubuntu 24.04 VM, повторная установка, реальные service permissions, PostgreSQL, signed repositories, TLS renewal, read-only GitHub key и фактический SSH server не проверены: отдельная тестовая VM не предоставлена. Тесты на PHP 8.5 также не запускались; локальный runtime PHP 8.3.6 / Laravel 13.17.0, frontend build — Node 24.19.0. Production pipeline предусматривает Node 22.12+, но реальная сборка на этой версии ещё нужна на staging.

До разрешённого rollout: подготовить и проверить backup БД/storage/`.env`/старого code+build, проверить SITE_* и canonical domain на сервере, заполнить integrations без тестового кода, прогнать staging и live test dataset acceptance. `dev` не соответствует deploy preflight `main`; перенос коммитов в разрешённую deployment-ветку выполняет владелец отдельно. Текущая задача не даёт разрешения на commit/merge/deploy.

Rollback readiness ограничена предыдущим SHA и документированной процедурой. Автоматического atomic release, резервирования БД или restore drill нет. При сбое нельзя автоматически делать reset или rollback миграций; сначала проверить совместимость кода и схемы, восстановить утверждённые backups, пересобрать cache, перезапустить worker и только затем выполнить `artisan up`.
