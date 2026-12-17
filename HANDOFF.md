# HANDOFF — модуль бронирования промо-карт (En+)

Дата: 2026-12-17. Репозиторий: https://github.com/Sh1n0b1N3k0/ra_tretiyakovka (ветка `main`).

---

## Handoff для Kimi K3.1 Pro (сессия 17.12.2026, агент Kimi Code)

### Состояние на момент передачи

- **PR #10** (мерж в `develop`): переименование каркаса `tretyakovka.booking` → `enplus.booking` (модуль, компоненты, префикс таблиц `b_enplus_*`, namespace `Beta\Enplus\Booking\`, AJAX-префикс `enplus:`); README актуализирован (платформа «Управление сайтом», PHP 8.2, Третьяковская галерея); ТЗ v2.3 дополнено нормативной таблицей лимитов L-01…L-07 (п. 6.1); скетчи и прототип v2.18 приведены к нотации и слиты с правками ревью v2.13.1 (G4/G6/G8, W-01 без блокировки, C-01 = пред. рабочий день, восстановление через M4).
- **PR #11** (мерж в `develop`): **task-100 Done** — ORM-сущности D7 `CardStockTable`, `ClosedDateTable` (`local/modules/enplus.booking/lib/model/`); DDL проверен на MySQL 8.0 (5 таблиц создаются/удаляются), EXPLAIN подтвердил `idx_avail`.
- **Очередь:** 45 задач, выполнена 1. Следующие разблокированные: **task-101, task-102** (NSI API + recalc остатков). Критический путь — `tasks/README.md`.

### Принятые решения (не переоткрывать без причины)

- `BookingLimitTable` не существует: лимиты L-01…L-07 — опции модуля в `b_option` (db-schema §5, ТЗ v2.3 п. 6.1, инвариант I-04). Запись удалена из autoload `include.php`.
- Миграции БД — через `install/db/mysql/install.sql` при установке модуля (решение заказчика), НЕ через sprint.migration.
- Спецификации писать по версии в репозитории (`docs/specs/`); перенос актуальных specs из Cursor Library — отдельная отложенная задача (см. «Не опубликовано» ниже).
- Дизайн-документы актуальны в `docs/design/`: ТЗ v2.3, прототип v2.18, скетчи v2.18 (старые корневые файлы удалены реструктуризацией).

### Окружение рабочей машины (macOS, уже настроено)

- PHP 8.2.36: **`/opt/homebrew/opt/php@8.2/bin/php`** (keg-only; `/opt/homebrew/bin/php` — это 8.6, для проекта использовать 8.2). Composer 2.11.4.
- Docker Desktop запускается `open -a Docker`. Проверка DDL без Битрикса: `docker run -d -e MYSQL_ROOT_PASSWORD=testpass -e MYSQL_DATABASE=enplus_test mysql:8.0` → `docker exec -i <c> mysql -uroot -ptestpass enplus_test < install.sql`.
- **GitHub:** `gh` НЕ авторизован. Git push/PR работают по HTTPS через osxkeychain; PR и мержи создавать REST API с токеном из `printf "protocol=https\nhost=github.com\n\n" | git credential fill` (endpoint `POST/PUT /repos/Sh1n0b1N3k0/ra_tretiyakovka/pulls`).
- Ядро Битрикс локально недоступно (`BITRIX_IMAGE` лицензионный) — верификация кода: `php -l` + unit-тесты + MySQL в контейнере; интеграция — на демостенде.

### Напоминания по процессу

- Полный цикл тика: claim (`Статус: In Progress`, коммит `claim: task-NNN`) → код → `done: task-NNN` → PR в `develop` → слить немедленно → уведомление `✅ task-NNN → develop` + список тест-кейсов.
- Инварианты I-01…I-12 — в `AGENTS.md`, нарушение = инцидент. Ключевые для следующих задач: I-01 (только D7 ORM), I-02 (МСК в каждом методе со временем), I-04 (лимиты через `Option::get`), I-05 (`AVAILABLE = TOTAL − RESERVED` в той же транзакции).

---

## Что это

Модуль бронирования промо-карт Третьяковской галереи для интранета En+ на 1С-Битрикс: Управление сайтом 26.800.0. Разработка агентская, человек ревьюит PR и тестирует пакет задач на демостенде после релиза на `develop`.

## Стек и контракты (актуальные)

- PHP 8.2, MySQL 8.0, Vue 2.6.12, PSR-12 / PSR-1, `declare(strict_types=1)`.
- Модуль: `local/modules/enplus.booking/`. Namespace: `Beta\Enplus\Booking\` (PSR-4 в собственном `composer.json` модуля).
- Компоненты: `local/components/enplus/`.
- Таблицы: `b_enplus_booking`, `b_enplus_card_stock`, `b_enplus_calendar`. Создаются миграцией `sprint.migration` в `local/php_interface/migrations/`. В проекте En+ своих `b_enplus_*` пока нет.
- Site ID `s1`, UTF-8.
- Роуты: `local/modules/enplus.booking/routes.php`, подключение `include_once` в `local/routes/routes.php`, префикс `booking/api/v1`.
- Авторизация API: заголовок `X-API-Key: Bearer <token>`, middleware `BX\Router\Middlewares\AuthJWT`. Пользователь в контроллере — `$request->getAttribute('user')`. Права — `AccessStrategyInterface::checkAccess`.
- PHP → Vue: `VueDataProvider->push()` + eventBus + base64-JSON. Шаблон — пустой `<div id="...">`. Бандлы через `Bitrix\Main\Page\Asset`. CSS-атомы `.a-button`, `.a-input`, `.a-tag` из `local/templates/a-layout`.
- Почтовые типы в проекте не зарегистрированы. Создавать миграцией, отправка `\CEvent::Send('ENPLUS_T0x', 's1', $arFields)`.
- Агенты Битрикс: класс `lib/Agents/...::run()` + `CAgent::AddAgent`, снятие `CAgent::RemoveModuleAgents('enplus.booking')`.
- Статусы брони — PHP 8.2 `enum BookingStatus: string`.
- DI: `local/modules/enplus.booking/.settings.php`, получение через `ServiceLocator`.

Бизнес-правила: горизонт T+7, не больше 6 карт, таймаут 30 минут, одна активная бронь на пользователя. Состояния: Новая → Выдана → Закрыта, плюс Отменена и Просрочена. Часовой пояс МСК.

## Что уже в `main`

- `tasks/task-100.md` … `task-144.md` и `tasks/README.md` — очередь из 45 задач.
- `docs/requirements/` — 40 BP/US (BP-101..BP-119, US-0101..US-0122).
- `docs/test-cases/` — 49 тест-кейсов + README.
- `docs/specs/` — arch, db-schema, api, business-logic, notifications. Версия в репозитории может отставать от Library, см. «Не опубликовано».
- `docs/design/` — ТЗ интерактив v2.18, процессы и бизнес-требования v2.3, прототип v2.18, скетчи v2.18.
- `docs/agents/review-protocol.md`, `docs/user-guides/README.md` (заглушка).
- Docker: `docker-compose.yml`, `.env.example`, `Makefile`, `docker/nginx.conf`, `docker/README.md`. Образ Битрикс задаётся `BITRIX_IMAGE`.
- CI: `.github/workflows/ci.yml` (markdownlint, check-links, validate-tasks, concurrency), `.markdownlint.json`, `.mlc_config.json`, PR-шаблон.
- Каркас модуля в `local/modules/enplus.booking/` и компонентов в `local/components/enplus/` — переименовано из `tretyakovka.*`, префикс таблиц `b_enplus_*`, namespace `Beta\Enplus\Booking\`, AJAX-префикс `enplus:`.

## Открыто

Открытых PR по документации нет. PR #7 (обновление `AGENTS.md`: namespace `Beta\Enplus\Booking`, стек, инварианты I-09..I-12, многоагентный workflow, игнор `http://localhost` в link-check) смержен в `main`: https://github.com/Sh1n0b1N3k0/ra_tretiyakovka/pull/7.

## Не опубликовано (следующий PR, когда заработают воркеры)

Лимит использования команды исчерпан до 26.12.2026 (или раньше, если администратор поднимет лимит). Из-за этого не сделано:

1. Перенос актуальных `docs/specs/` из Library (`/cursor/stores/bc-ca7c607b-9ad8-413f-a15c-e7eb826c3955/docs/specs/`) поверх версий в репозитории. В Library уже есть JWT, роутинг, VueDataProvider, AccessStrategy, sprint.migration, PHP 8.2 enum.
2. Исследования En+ в `docs/research/`:
   - `/cursor/stores/self/uploads/enplus_repo_audit (2).md`
   - `/cursor/stores/self/uploads/enplus_booking_research.md`
   - `/cursor/stores/self/uploads/enplus_booking_frontend_research.md`
3. Skill-файлы `docs/agents/req-agent.md`, `spec-agent.md`, `arch-agent.md` и строка в таблице ролей `AGENTS.md`.
4. JSON как источник истины для отчётов агентов: схемы вывести из существующих MD (review-protocol, тест-кейсы, task/BP/US), `scripts/render-reports.py` генерирует MD, CI проверяет соответствие. Очередь `tasks/*.md` остаётся ручной.

~~Переименование каркаса `tretyakovka.booking` → `enplus.booking`~~ — выполнено (модуль, компоненты, префикс таблиц `b_enplus_*`, namespace `Beta\Enplus\Booking\`, AJAX-префикс `enplus:`).

## Как устроен конвейер

Ветки: `agent/task-NNN-slug` или `cursor/task-NNN-*` → PR в `develop` → пакетная проверка человеком на демостенде → тег → `main` → прод. В `main` и `develop` агенты напрямую не пишут.

Один тик: claim (`Статус: In Progress`, коммит `claim: task-NNN`) → код и unit-тесты → `done: task-NNN` → мерж в `develop` без ожидания QA → короткое уведомление со списком тест-кейсов. После пачки успешных проверок агент спрашивает, обновлять ли `docs/user-guides/`. Руководства заранее не пишутся.

Роли, которые уже описаны или согласованы: Dev, Review (`docs/agents/review-protocol.md`), Fix, REQ, SPEC, ARCH. State между агентами — git: каждый пишет свой файл, claim защищён от гонки отказом push (not fast-forward).

Автотесты пишет Dev-агент вместе с кодом. `phpcs` / `phpstan` / `phpunit` в CI добавлять вместе с первым PHP-файлом, не раньше.

## Локальный запуск

Скопировать `.env.example` в `.env`, прописать лицензионный `BITRIX_IMAGE` и `DB_PASSWORD`, затем `make up`, `make migrate`. Команды: `make test`, `make lint`, `make shell`.

## Группы доступа En+ (из `.access.php`, уточнить на сервере)

Group 1 — администраторы. Groups 3/4 — основные сотрудники (кандидаты в R1). Groups 6/9/10 — раздел `/meeting`, ближайший аналог бронирования. Group 8 — редакторы контента.
