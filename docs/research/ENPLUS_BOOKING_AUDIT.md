# Аудит готовности En+ к установке модуля `enplus.booking`

> **Предупреждение:** аудит выполнялся без клонирования кода модуля. Разделы P0, P1 и «Порядок внедрения» частично относятся к другому тексту ТЗ: `PromoCard`, `DomainMonitor`, `?view=` и других упомянутых сущностей в текущем модуле нет. Утверждения о `.dockerignore`, `.gitignore` и роутинге частично опровергнуты последующим [ENPLUS_BOOKING_ENV_FOLLOWUP.md](./ENPLUS_BOOKING_ENV_FOLLOWUP.md). Актуальная адаптация и порядок установки описаны в [docs/enplus-deployment.md](../enplus-deployment.md); исторический текст ниже сохранён без изменений.

**Дата:** 2026-12-19
**Ветки:** сайт `ENPLUS_143924_AI` (commit `3b2d9971e4`); модуль `ra_tretiyakovka` (не клонировался — по описанию ТЗ)
**Режим:** только чтение. Файлы не изменялись. SQL: только SELECT/SHOW/DESCRIBE. Секреты и PII не выгружены.

**Источники доступа:** (1) клон репозитория сайта `online.enplusgroup.com`; (2) человек с read-only доступом к stage-БД `enplus_db`; (3) человек, запускающий read-only SQL. Прямых доступов к коду модуля, БД и прод-инфраструктуре не было.

---

## 1. Итоговое решение

**Можно ставить на stage после правок кода модуля.**

Не «ставить и ждать» и не «полный редизайн»: модуль архитектурно совместим с En+ (Битрикс УО + `local/` + `BX\Router` + SSO на OpenID + `ui`/Vue), но есть один блокирующий инфраструктурный класс проблем (периодика через `b_agent`, которую En+ не использует) и набор точечных P1-правок кода. Все они — правки внутри модуля, не рефакторинг сайта.

## 2. Ключевые риски-предположения из ТЗ — статус

| Риск ТЗ | Статус | Основание |
|---|---|---|
| `LID='s1'`, `SITE_ID='s1'`, `LANGUAGE_ID='ru'` | **не подтверждён, но снимается** | Сайт реально ru/lid=s1. Правка P1: не хардкодить, брать из опции. |
| `ui.bootstrap` даёт глобальный `window.Vue` | **ОПРОВЕРГНУТ** | `local/templates/a-layout/header.php:65` грузит `template.css/js` + `vue-components/vendors.js` (webpack), а не `ui.vue`; `ui.vue` в списке установленных модулей НЕТ. Решение P1: бандлить свой Vue 2 в `booking-admin.app.js`, не зависеть от `window.Vue`. |
| Прямой за `/booking` без `?view=` → `ArgumentCountError` | **не подтверждён** | Файл `class.php` недоступен. Стандартный `BaseComponent::executeComponent()` не бросает `ArgumentCountError`. На сайте нет механизма мягкого редиректа из компонента. Решение P1: на прямой ссылке делать редирект/403, не бросать исключение. |
| MySQL `ONLY_FULL_GROUP_BY` | **ОПРОВЕРГНУТ** | `sql_mode=''` пусто. |
| `time_zone` ломает `CREATED_AT` | **ОПРОВЕРГНУТ** | `time_zone=SYSTEM` + `@@system_time_zone=MSK` → сервер отдаёт `+03:00`, совпадает с `CREATED_AT`. |
| MySQL `SELECT … FOR UPDATE` | **НЕ ПОДТВЕРЖДЁН** | `innodb_lock_wait_timeout=50`; `transaction_isolation=READ-COMMITTED`; наличие репликации/`connections` — только в боевом `.settings.php` (env). |
| `b_agent` работает / есть cron | **НЕ ПОДТВЕРЖДЁН (главный риск)** | `b_agent` пуст (0), `agents_use_crontab` не выставлен. En+ НЕ использует агентов Битрикса — периодика идёт своими CLI-скриптами `local/cron/**Cron.php`. См. раздел «Блокирующий P0». |
| `sprint.migration` управляет установочными миграциями | **частично подтверждён** | Модуль установлен (id 104), но каталог `migrations/` недоступен. Не критично: `install.php` сам делает `$INSTALL→true` при успехе. |

## 3. Реестр проблем (для агента, правящего код модуля)

### P0 — блокирует боевой запуск

1. **Периодика на `b_agent` неработоспособна на En+.** `b_agent` пуст, `agents_use_crontab` не выставлен. Идиома En+ — `local/cron/<name>/<Name>Cron.php` (консольные скрипты по внешнему cron), шаблон: `local/cron/gmfy/SendEventCron.php:1-23` (сетит `B_PROSTARTONSINGLE`/`NOT_CHECK_PERMISSIONS`, `define('bx_admin',true)`, `require dbconnect`, `requireLocalModules()`, дергает `...Agent::run()`). **Права:** (a) создать `local/cron/booking/BookingCron.php` → `PromoCard::generate()`, `PromoCard::syncStatuses()`, `DomainMonitor::sync()`; (b) **заменить per-booking TTL-агента** (`createExpiryAgent()`/`expire.php`) на периодический `local/cron/booking/expire.php` (иначе при разовой генерации пачки будут созданы сотни записей `b_agent`, которые всё равно не запустятся). Оставить `install.php`/`uninstall.php` чистку агентов на случай, если в проде всё же включат `BX_CRONTAB_SUPPORT`.

### P1 — сломает сценарий, но не всю установку

1. **Хардкод `s1`/`ru`.** Правка: `LID`/`SITE_ID` вынести в опцию (`mail_site_id`, `landing_site_id`), по умолчанию `SITE_ID`.
2. **Зависимость от `window.Vue`.** Правка: свой Vue 2 в бандле `booking-admin.app.js`; не подключать `ui.vue`.
3. **Прямые ссылки `/booking`, `/booking/{id}`.** Правка: при отсутствии валидного `view`/карточки — редирект на 404 или главную, а не бросок из `executeComponent()`.
4. **`local/routes/routes.php` — перезапись опасна.** Сейчас: `local/routes/routes.php:9-16` — цепочка `include_once __DIR__.'/../modules/<mod>/routes.php';` (gmfy, crm_tasks, dcm, ege). **Права:** НЕ перезаписывать файл целиком, а дописать строку `include_once __DIR__.'/../modules/enplus.booking/routes.php';`. Префиксы `/booking/*` и `/api/booking/*` со `router->add()` (не `include()`) пересечений не дают.
5. **CI/dockerignore может вынести конфиги и `.default`.** `.dockerignore:6-7` игнорирует `**/.settings.php` и `local/php_interface/.settings.php`; `.gitignore:6-10` — `/local/templates/*/.default/` и `/bitrix/*`. Критично для stage/prod, где сборка идёт rsync/docker, а не `git checkout`. **Права:** в pipeline деплоя НЕ исключать `local/modules/**/.settings.php` и `local/templates/**/.default/`; убедиться, что `enplus.booking` попадает в `rsync-include-modules.txt` (`packages/stage-docker/rsync-include-modules.txt`).
6. **`tests/` модуля в общем PHPUnit.** В En+ нет собственного phpunit. **Права:** не регистрировать `tests/` модуля в общий прогон; оставить как standalone-тесты модуля.

### P2 — ухудшение, лечится конфигом

1. **Группы R2 нет в БД.** `b_group` не содержит «Внутренние коммуникации»/R2. **Права:** создать группу (например `STRING_ID='ENPLUS_BOOKING_R2'`, `NAME='R2 — Внутренние коммуникации'`) и прописать её ID в `access_r2_group_ids`. Модель `G<groupId>` работает: `b_user_access` заполнен (G2≈41992, G3/4≈41991, G1=54).
2. **`domain-status.css` по прямому URL.** На стендовом nginx (`packages/stage-docker/nginx.conf`) нет `location`-блоков `\. deny` и есть `/local/ → alias` (строки 60-66), поэтому `/local/modules/.../domain-status.css`, скорее всего, отдаётся. Но боевой nginx может резать `/local/` и иметь `\. deny` (depo.su-паттерн). **Права (надёжнее):** положить `domain-status.css` в `/local/assets/` (уже отдают CSS). Проверить боевым `curl -I`.
3. **Опции `install.php` в stage/прод.** `COption` на мультидомене требует `SITE_ID` — убедиться, что опции пишутся с нужным `SITE_ID` (env).

## 4. Проверенные аспекты (подтверждено репо + stage-БД)

- **SSO/C1.** `bx.rusal.openid` (`Bx\Rusal\OpenId`) + `bx.jwt`. Маппинг claims→пользователь: `rusalusermanager.php:176-266` (LOGIN←`sid`, `NAME/SECOND_NAME/LAST_NAME/EMAIL`, `UF_DEPARTMENT`, `setPassword`), далее `$USER->Authorize($user->GetID())` (`facade.php:152`) → полноценная сессия Битрикса + `sessid`. **Группы при ре-логине не перезаписываются** (`createNewUser()` не ставит GROUP_ID) → R2 ручной выдачи не сбрасывается. Совпадение cookie с api.md (`{COOKIE_PREFIX}external_auth` / `OLR_API_AT/RT/AT_EXP_ID`, префикс из опции `external_auth_cookie_prefix`): **полное**. `bx.jwt` (`X-API-Key`, `bitrix:rest.prolog`) и `bx.router` (`BX\Router`) — инфраструктура есть. Существующего потребителя `enplus:booking` НЕТ (поиск по коду). Ссылка SSO `/sso/?target=` и маршрут `/api/...` в urlrewrite.php **отсутствуют** (живут в проде).
- **A2/A4/A6 (БД).** Установленные модули: `main, iblock, sale, ui, socialnetwork, rest, sprint.migration, bx.rusal.openid, bx.jwt, bx.router`. **`ui.vue` НЕ установлен.** Таблиц `b_enplus%` и `b_tretyak%` НЕТ → чистая установка (`CREATE TABLE IF NOT EXISTS` отработает с нуля) — A6 = OK. Версии ядра/PHP из `enplus_db` НЕ извлекаются (`b_module` хранит только `ID`,`VALUE`,`DATE_ACTIVE`; таблиц `b_module_installed`/`b_dts_version` нет) → ядро 26.800.0 и PHP 8.2 проверять по env (см. раздел 6).
- **D4-D8 (БД).** `b_group`: ID 1-10 (ADMIN, ADMINKA=`ENPLUS_ADMINKA`, STORE=`APPLICATIONS_STORE` и др.); R2-группы нет. `b_user_access` заполнен (`G<group>`) →Rights::hasDepartmentAccess через `G<groupId>` совместим. Полное сопоставление «сотрудник→подразделение» — только в каталоге/SSO (в enplus_db нет HR-справочника).
- **E9-E13 (БД+код).** Полных списков нет: 121 информационный блок (выгрузка) — ни одного с привязкой к бронированию/промокартам; `b_form` — 0 таблиц; `b_soc_messages` — не найдено (нет модуля `forum`/соц. сети в части сообщений). Связь «бронь↔ИБ/HL/соц. сети» **не найдена** → модуль не обязан ни на что ссылаться.
- **F14-F16 (БД).** `email_from=no-reply@enplusgroup.com`; `server_name`/`site_name`/`site_email`=`online.enplusgroup.com`; `admin_email` — задан (без PII здесь). Таблиц `b_mail_transport`/`b_mail_event`/`b_mail_timeout` НЕТ → SMTP настроен не через модуль `mail`, а в `dbconn.php`/`.settings.php` (`mail`Transport / `smtp`) — проверить в env. Отправка идёт `CEvent::Send`, шаблоны писем создаёт `install.php` (не требуется предзаполнение в БД).
- **G17-G22 (БД).** MySQL/Percona `8.0.44-35`; `sql_mode=''`; `time_zone=SYSTEM`, `@@system_time_zone=MSK`; `transaction_isolation=READ-COMMITTED`; `innodb_lock_wait_timeout=50`; пользователь `enplusdbuser@localhost` имеет `GRANT ALL PRIVILEGES ON enplus_db.*` → `CREATE/ALTER/DROP/INDEX` разрешены (DDL установщика сработает). Репликация master/slave — только в боевом `.settings.php` (env).
- **H23-H32 (код).** `local/routes/routes.php:9-16` — центральный файл, подключает `routes.php` модулей через `include_once`, `bx_router_start()` вызывает `public/index.php`. Префиксов `/booking` в существующих маршрутах нет. `urlrewrite.php` — записей `/booking` нет. `b_htaccess` — 0 строк. Боевой nginx (депо-паттерн) вероятно режет `/local/` и `/.default/` — проверить curl. `router.php`/`index.php` — в `public/index.php:10` `bx_include_autoload(null,null,true)` (автозагрузка `local/modules/*/lib` работает при включённом модуле).
- **I33-I38 (код+БД).** `b_agent` пуст. `BX_CRONTAB_SUPPORT` в `local/php_interface/*.php` не встречается; `bx_crontab.php` требует `/etc/cron.d/bx_crontab` (в стендовом compose не смонтирован). Периодика En+ = `local/cron/**Cron.php` + планировщик хоста. Отдельных `install_step`-сущностей (К1 К5) у модуля не найдено.
- **J39-J48 (код).** `local/composer.json` — `psr-4` (`Adict\\` и dev), **`classmap-authoritative` НЕТ** (в боевом `composer.json` — проверить env), `preferred-install: source`. PSR-4 `Enplus\Booking\` из `local/modules/enplus.booking/lib/` совместим. Идиома конфигурации модуля в En+ — `controllers` в `.settings.php` (`local/modules/beta.enplus/.settings.php`). Имена компонентов `enplus:*` свободны (`local/components/enplus/` содержит bank-card, buy-tariff, … — booking/promo-card нет). `local/ajax/` — плоский `chdbSearch.php`, отдельного `/local/ajax/booking/` нет. `local/install/install_step*.php` — только для fresh-install, не для доустановки модуля. `b_panel_menu` — в enplus_db не найдено (админ-меню модуля добавляет `install.php`). `.gitignore:6-10`, `.dockerignore:6-7` — см. P1-6.

## 5. Что НЕ подтверждено и требует env (не из репо и не из enplus_db)

1. Версия ядра (цель `26.800.0`) и PHP (`8.2`) — из админки или `bitrix/modules/main/classes/general/version.php` + `php -v`.
2. Частота вызова `local/cron/**` и наличие `define('BX_CRONTAB_SUPPORT'...)` в `dbconn.php`.
3. Боевой `dbconn.php`/`.settings.php`: SMTP host/port (без пароля) и секция `connections` (master/slave — критично для `SELECT … FOR UPDATE`).
4. Боевой nginx: `curl -I …/bitrix/cache/css/…/.default/…` и `…/local/modules/enplus.booking/assets/domain-status.css`.
5. `.gitlab-ci.yml`/`app.Dockerfile`: тег `BITRIX_IMAGE`, `opcache.validate_timestamps`, чистка `/bitrix/cache/routing`, rsync-`--exclude` (не режут ли `.settings.php`/`.default`).

Эти пункты не меняют вердикт, но обязательны перед боевым деплоем (особенно SMTP, репликация, версия ядра/PHP).

## 6. Порядок внедрения (краткий)

1. Правки кода модуля по P0 (cron-обёртки) + P1 (п.2-7).
2. На prod: создать группу R2 → `access_r2_group_ids`; добавить в `local/routes/routes.php` include; положить `domain-status.css` в `/local/assets`.
3. Установка модуля (установщик/`install.php` + sprint.migration); проверить включение `controllers` в `.settings.php`, presence в `rsync-include-modules.txt`.
4. Настроить внешний cron на `local/cron/booking/*.php`.
5. Проверить боевым curl SSO-вход R2 на `/booking/admin` (403 для не-R2), выдачу промокодов, SMTP.
