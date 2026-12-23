# HANDOFF — модуль бронирования промо-карт (En+)

**Актуально на:** 2026-12-22, `develop` @ `9fe61b1`.
**Репозиторий:** <https://github.com/Sh1n0b1N3k0/ra_tretiyakovka>, рабочая ветка `develop`.

Этот файл описывает **текущее** состояние. Подробный исторический handoff предыдущего агента с пошаговыми инструкциями — в [`docs/agents/en-plus-kimi-k31-handoff.md`](docs/agents/en-plus-kimi-k31-handoff.md). Если он расходится с этим файлом или с кодом, верен код и этот файл.

## Что это

Модуль `enplus.booking` для интранета En+ (`online.enplusgroup.com`) на 1С-Битрикс «Управление сайтом» 26.800.0: сотрудники бронируют промо-карты Третьяковской галереи, администратор выдаёт и принимает их. Разработка агентская, человек ревьюит PR и тестирует пакет задач.

## Состояние

- Очередь: **47 задач (task-100…146), Done — 38, Blocked — 8, In Progress — 1, To Do — 0.** Код Phase 1–3 написан. Task-146 (месячная сетка календаря, поля дат справа, «Осталось карт», надпись про понедельники) — код и тесты готовы, ждёт мержа PR и приёмки по прототипу v2.18.
- Автотесты: 143 группы PHP unit, 53 standalone PHP-теста, 131 JS, 75 групп интеграционных на MySQL 8.0 (вместе с unit — 218). Все проходят. С 2026-12-22 запускаются в CI.
- Модуль на En+ ещё **не устанавливался** ни на stage, ни на prod.

### Blocked — что нужно для снятия

| Задача | Чего ждёт |
|--------|-----------|
| 108 | QA календаря-матрицы в Firefox и Edge |
| 126, 127 | проверка агентов и почтовых шаблонов на реальном ядре / демостенде |
| 129 | реальный SMTP и доставка писем |
| 139 | серверная настройка группы R2 по [`docs/access-roles.md`](docs/access-roles.md) |
| 142, 144 | проверка вёрстки на физических устройствах (<768px) |
| 145 | демостенд с ядром 26.800.0 и host middleware En+ |

### Главный блокер установки

Не проведены read-only проверки stage En+ **S0–S8** — задача для человека с доступом: [`docs/agents/en-plus-stage-checks-task.md`](docs/agents/en-plus-stage-checks-task.md). Без них инструкция [`docs/enplus-deployment.md`](docs/enplus-deployment.md) требует остановиться (версия ядра и сигнатуры классов, master/replica для `SELECT … FOR UPDATE`, путь почты, cron, `window.Vue`, CI/rsync En+). На 2026-12-22 провести их нет возможности.

## Контракты (как в коде)

- PHP 8.2, MySQL 8.0, Vue 2.6, PSR-12, `declare(strict_types=1)`.
- Модуль `local/modules/enplus.booking/`, namespace `Beta\Enplus\Booking\`, компоненты `local/components/enplus/` (`booking.form`, `booking.my`, `admin.board`, `nsi.panel`, `eventlog`).
- **Таблицы** создаёт `install/db/mysql/install.sql` в `DoInstall()`: `b_enplus_booking`, `b_enplus_card_stock`, `b_enplus_closed_date`, `b_enplus_access_log`, `b_enplus_event_log`. `sprint.migration` и каталог `migrations/` не используются.
- **API** — [`docs/specs/api.md`](docs/specs/api.md), 25 действий:
  - основной транспорт — `BX.ajax.runAction('enplus:booking.<Controller>.<method>')` с сессией Битрикса и `sessid`;
  - дублирующие REST-маршруты — `routes.php`, префикс `booking/api/v1`, имена `enplus.booking.<resource>.<action>`, подключаются строкой `include_once` в существующий `local/routes/routes.php` En+;
  - **JWT (`X-API-Key`, `AuthJWT`) не реализован** — вход через SSO En+ (`bx.rusal.openid`) создаёт обычную сессию.
  - **ошибки** — `errors[]` со строковым `code`, `message` и `customData`; все причины валидации сразу; HTTP 200 + `status=error`, отказ в доступе — 403 (`BaseController::runProcessingException()` → `Controller\ErrorMapper`, api.md §1.4).
- **Права:** фильтр `Access` в `BaseController` → `BookingAccessController::can()` + `BookingAccessPolicy`. R1 — любой авторизованный, R2 — администраторы и группы из опции `access_r2_group_ids`. Отказ — HTTP 403 + запись в `b_enplus_access_log`.
- **Лимиты L-01…L-07** и прочие настройки — опции модуля в `b_option` (`default_option.php`), чтение через `Option::get`.
- **Периодические задачи** (уведомления, просрочка, архив):
  - `use_cagent_scheduler='Y'` (по умолчанию, так работает локальный стенд) — агенты Битрикса в `b_agent`;
  - `'N'` — внешний cron на `local/modules/enplus.booking/cron/{run_notifications,run_overdue,drain_mail}.php`. **На En+ обязательно `'N'`**, выставляется до `DoInstall` (deployment §5.3), потому что En+ не использует `b_agent`.
- **Почта:** `CEvent::Send` с типами `ENPLUS_T01/T02/T03/TEST`, установщик `MailTemplateInstaller`, сайт и язык — опции `mail_site_id`/`mail_language_id`.
- **DI:** сервисы зарегистрированы в `.settings.php`, получение через `ServiceLocator`.
- **Время:** инвариант I-02 — методы, работающие со временем, вызывают `date_default_timezone_set('Europe/Moscow')`. Тесты проверяют, что после вызова пояс — МСК.

## Окружение разработки

- **Автотесты без Битрикса:** `php tests/run-all.php` или `make test-local`. Подробно и про MySQL для интеграционных — [`tests/README.md`](tests/README.md).
- **Стенд на реальном ядре:** [`docker/kernel-stand/`](docker/kernel-stand/README.md) — бесплатная демо-редакция «Бизнес», PHP 8.2, nginx, MySQL 8.0, cron, Mailpit. `make -C docker/kernel-stand install`, затем `make -C docker/kernel-stand smoke`. Нужен доступ к `quay.io`, Docker Hub и `www.1c-bitrix.ru`.
- Корневые `docker-compose.yml` и `Makefile` (`up`, `migrate`, `test`, `lint`) рассчитаны на лицензионный `BITRIX_IMAGE` и `sprint.migration`. Они устарели; для работы используйте `kernel-stand` и `make test-local`.
- **CI** (`.github/workflows/ci.yml`): `php -l`, все тесты с MySQL 8.0, markdownlint, проверка ссылок, валидация task-файлов.

## Процесс

Ветки задач `cursor/task-NNN-*` или `agent/*` → PR в `develop` → пакетная проверка человеком → `main` после UAT. В `main` напрямую не пишут. Цикл claim → implement → done описан в [`AGENTS.md`](AGENTS.md).

Перед PR: `php tests/run-all.php` с `TEST_MYSQL_DSN` — exit 0.

## Открытые вопросы

1. Результаты S0–S8 со stage En+ (см. выше).
2. Пользовательские руководства `docs/user-guides/` не написаны: по правилу `AGENTS.md` они пишутся после QA-раунда.
3. Возможный перенос репозитория в корпоративный GitLab (`gitlab.rusal.ru`). Тогда CI нужно перевести в `.gitlab-ci.yml`.
4. Невлитые ветки на GitHub: `agent/handoff-kimi-k31` (аудит тест-кейсов от 18.12 — проверить, нужно ли что-то перенести), остальные (`agent/add-handoff`, `agent/docker-setup`, `agent/fix-readme-stack`) устарели.
