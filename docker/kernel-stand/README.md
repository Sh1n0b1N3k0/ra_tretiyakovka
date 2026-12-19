# Локальный стенд `enplus.booking` на реальном ядре Битрикса (Docker)

Стенд поднимает **настоящее ядро 1С-Битрикс «Управление сайтом», редакция «Бизнес»** (бесплатная демо-версия без лицензионного ключа) на официальных Docker-образах Битрикса и устанавливает модуль `enplus.booking` и его компоненты из этого репозитория.

Это альтернатива моку ядра: здесь реально работают D7 ORM, SQL и транзакции, роутер `BX.ajax.runAction`, CSRF-фильтр, `AccessController`/группы пользователей, `b_user_access`, очередь почтовых событий `b_event`, агенты `CAgent`, планировщик cron и Vue из модуля `ui.vue`.

## Состав и образы

Compose-проект называется `enplus-kernel-stand` (задано `name:` в `compose.yml`) — он **не пересекается** по именам контейнеров, томам и портам с `enplus-preview-*` и `ra_reporter-*`.

| Сервис | Образ | Назначение |
|--------|-------|------------|
| `php` | `quay.io/bitrix24/php:8.2.36-fpm-v1-alpine` | PHP 8.2 FPM (`arm64`/`amd64`), `msmtp` → Mailpit, Xdebug |
| `nginx` | `quay.io/bitrix24/nginx:1.30.8-v1-alpine` | HTTP фронт, маршрутизация через `/bitrix/routing_index.php` |
| `mysql` | `mysql:8.0` | MySQL 8.0 (`utf8mb4`, `InnoDB`, `+03:00`, `READ-COMMITTED`) |
| `cron` | `quay.io/bitrix24/php:8.2.36-fpm-v1-alpine` | `crond`: раз в минуту `cron_events.php` от имени `bitrix` |
| `mailpit` | `axllent/mailpit:v1.33.0` | Перехват всей исходящей почты стенда (SMTP + веб-UI) |

Что монтируется из репозитория (bind-mount, правки видны сразу благодаря `opcache.validate_timestamps=1`, `revalidate_freq=0`):

- `../../local/modules/enplus.booking` → `/opt/www/local/modules/enplus.booking`
- `../../local/components/enplus` → `/opt/www/local/components/enplus`
- `../../local/routes` → `/opt/www/local/routes`
- `./pages` → `/opt/www/booking` — страницы стенда на штатных `bitrix/header.php` и `bitrix/footer.php`
- собранный `a-layout` CSS + шрифты Geologica из `docs/design/a-layout-kit` → `/opt/www/local/templates/a-layout` (`:ro`)

## Требования

- Docker Desktop на macOS (проверено на `arm64`, Docker 29.x) или Linux.
- На хосте для сборки CSS: `node`/`npm` (`install-product.py` запускает `npm exec --yes --package=sass@1.77.8 -- sass ...`).
- Python 3.9+ (только стандартная библиотека).
- Свободно ~3–4 ГБ на диске для тома ядра и БД. Первый `install` скачивает архив дистрибутива (~398 МБ, потоково `curl | tar` без сохранения архива на диск).

## Быстрый старт

Из корня репозитория:

```bash
# Полная установка (первый раз — скачивание дистрибутива, мастер, модуль, seed).
# Повторный запуск идемпотентен: уже установленное ядро не скачивается заново.
make -C docker/kernel-stand install

# Повторяемый smoke на реальном ядре (33 проверки, exit code != 0 при провале)
make -C docker/kernel-stand smoke
```

Команды из каталога `docker/kernel-stand` (`make -C docker/kernel-stand <цель>` или `cd docker/kernel-stand && make <цель>`):

| Цель | Что делает |
|------|------------|
| `make up` | `docker compose up -d` — поднять уже установленный стенд |
| `make install` | Собрать CSS `a-layout`, поднять контейнеры, установить ядро (если ещё нет), настроить `.settings.php`/`dbconn.php`, установить модуль и сидировать данные |
| `make seed` | Повторно выполнить `scripts/seed.php` (пароли пользователей из `.env`, группы, опции, недостающие даты остатков, шаблоны писем, агенты) |
| `make smoke` | Проверить ядро, AJAX, CSRF, права, REST-маршруты, остатки, Mailpit |
| `make down` | Остановить и удалить контейнеры только проекта `enplus-kernel-stand` (тома и БД сохраняются) |
| `make reset` | **Удаляет тома `enplus-kernel-stand` (все данные БД и `/opt/www` стенда)** и ставит стенд с нуля |

Не запускайте `docker compose` без `-f` или смены каталога из корня репозитория — в корне лежит отдельный `docker-compose.yml` с другими переменными.

## Адреса и порты

| Что | URL / хост |
|-----|------------|
| Главная стенда | `http://localhost:8588/` |
| Бронирование (R1, нужна авторизация) | `http://localhost:8588/booking/` |
| Рабочее место R2 — доска | `http://localhost:8588/booking/admin/` |
| Рабочее место R2 — НСИ | `http://localhost:8588/booking/admin/?tab=nsi` |
| Рабочее место R2 — журнал | `http://localhost:8588/booking/admin/?tab=log` |
| Форма входа | `http://localhost:8588/booking/login.php` (редирект через `?redirect=/booking/admin/`) |
| Админ-панель Битрикса | `http://localhost:8588/bitrix/admin/` |
| Mailpit UI (письма) | `http://localhost:18025` |
| MySQL с хоста | `127.0.0.1:13306` (БД `enplus_bitrix`; логин/пароль в `.env` или `root` / `DB_ROOT_PASSWORD`) |
| SMTP Mailpit внутри сети compose | `mailpit:1025` (оттуда отправляет `msmtp` в PHP и cron) |

Порты можно изменить в `.env` (`HTTP_PORT`, `MAILPIT_UI_PORT`, `DB_HOST_PORT`) — порты 8080/8081 намеренно не используются, чтобы не конфликтовать с превью.

## Учётные записи

Пароли хранятся только в локальном файле `docker/kernel-stand/.env` (он в `.gitignore`). `install-product.py` создаст `.env` из `.env.example` при первом запуске и допишет недостающие ключи.

| Логин | Роль / группа | Пароль (ключ в `.env`) |
|-------|---------------|------------------------|
| `admin` | Администратор Битрикса (`/bitrix/admin/`) | `BITRIX_ADMIN_PASSWORD` (по умолчанию `LocalAdmin123`) |
| `r1user` | Сотрудник R1, группа `Enplus Stand R1` (ID 6 на чистой установке) | `STAND_R1_PASSWORD` |
| `r1second` | Сотрудник R1, группа `Enplus Stand R1` (для проверок без лимита активной брони первого пользователя) | `STAND_R1_PASSWORD` |
| `r2admin` | Администратор выдачи R2: состоит в `Enplus Stand R2` (ID 7) и **не** в группе 1; ID группы записан в `Option('enplus.booking', 'access_r2_group_ids')` | `STAND_R2_PASSWORD` |

На чистой установке Битрикса системные группы занимают ID 1–5, поэтому группы стенда получают ID 6 и 7. На продуктивном стенде En+ ID групп ролей другие — их нужно брать из БД заказчика и прописывать в `access_r2_group_ids`.

`seed.php` выставляет R2-права через `access_r2_group_ids`, синхронизирует `b_user_access` (`CAccess::RecalculateForUser` + `UpdateCodes` в отдельных PHP-процессах, чтобы обойти внутрипроцессный кеш `CAccess`) и записывает OQ-4 контакты, лимиты из `default_option.php` (если ещё не заданы), почтовые шаблоны `ENPLUS_T01/T02/T03/TEST` и агенты модуля.

## Почта, cron и агенты

- `sendmail_path = msmtp -t -i`; `msmtp` настроен на `mailpit:1025` без TLS/auth (`conf/mail/msmtprc`). Вся почта попадает только в Mailpit, наружу не уходит.
- В `dbconn.php` добавлено `define("BX_CRONTAB_SUPPORT", true);`, в опциях `main` — `agents_use_crontab = Y`.
- Контейнер `cron` запускает каждую минуту (`conf/crontabs/root`):
  `su -m bitrix -c 'cd /opt/www && php -f /opt/www/bitrix/modules/main/tools/cron_events.php'`
  Флаг `-m` обязателен: он сохраняет `PHP_INI_SCAN_DIR` и `TZ`, поэтому CLI PHP под cron получает `Europe/Moscow` и `sendmail_path` к `msmtp`.
- Агенты `NotificationAgent` (00:30 МСК) и `OverdueAgent` (12:00 МСК) регистрируются с ближайшим временем следующего запуска в формате `d.m.Y H:i:s` (формат, который принимает `CAgent::CheckFields` в этой версии ядра) и не дублируются при повторном `seed`.
- Код `NotificationAgent` не читает опцию `agent_dry_run` — на локальном стенде это безопасно, потому что вся отправка идёт только в Mailpit.

## Полезные особенности и отладка

### Xdebug

Расширение Xdebug в образе установлено. По умолчанию в `conf/php/zz-stand.ini` стоит `xdebug.mode = Off` (чтобы не тормозить запросы). Для отладки:

1. Измените в `conf/php/zz-stand.ini` на `xdebug.mode = debug` и при необходимости добавьте `xdebug.client_host = host.docker.internal` и `xdebug.start_with_request = yes`.
2. Пересоздайте PHP и cron:
   `cd docker/kernel-stand && docker compose up -d --force-recreate php cron`

### Кеш скомпилированных маршрутов

Битрикс кеширует скомпилированные регулярные выражения маршрутов (`CompileCache`) на год, а ключ кеша зависит от `filemtime` с точностью до секунды. Если вы быстро отредактировали `local/modules/enplus.booking/routes.php` и маршруты ведут себя по-старому, очистите кеш маршрутов:

```bash
cd docker/kernel-stand && docker compose exec -T php rm -rf /opt/www/bitrix/cache/routing
```

`finalize-product.py` (вызывается из `install-product.py`) уже делает эту очистку автоматически.

### Защита от повторных запросов `statistic`

`seed.php` выставляет `Option::set('statistic', 'DEFENCE_ON', 'N')`. Без этого антиграббер модуля `statistic` при сериях быстрых AJAX-запросов отдаёт HTML 503 (`/bitrix/activity_limit.php`).

## Ограничения стенда — чем он отличается от прода En+

1. **Версия ядра `main` — `26.150.0`** (из публичного демо-архива `business_encode.tar.gz`), а целевая версия по `AGENTS.md` — **`26.800.0`**. Демо без ключа не получает коммерческие обновления через `update_modules`. Как получить точное ядро `26.800.0`:
   - восстановить на этом окружении бэкап стенда En+ через штатный `restore.php` (предварительно положив файл бэкапа в `/opt/www` и удалив старые таблицы/файлы ядра по инструкции Битрикса), **или**
   - использовать внутренний образ/дистрибутив En+ нужной версии, **или**
   - ввести пробный/коммерческий ключ на шаге `check_license_key` (тогда установщик обновит ядро; в текущем скрипте ключ намеренно не используется).
2. **Нет корпоративного SSO En+ (`bx.rusal.openid`)** — вход локальный по логину и паролю Битрикса. Контракт авторизации `X-API-Key: Bearer <token>` / `AuthJWT` (I-10) здесь против шлюза En+ не проверяется.
3. **Шаблон страниц — штатный `bitrix/header.php`/`footer.php` + CSS атомов `a-layout`** с шрифтами Geologica, но не полный продакшен-шаблон `a-layout` En+ и без продуктовой шапки En+. Поэтому UAT `task-145` на полном host-шаблоне En+ требует окружения En+.
4. **Демо-решение не установлено.** Мастер останавливается на `select_wizard`, затем `finalize-product.py` штатно завершает файловую часть (удаляет `readme.html`, `install.config`, `restore.php`, `bitrixsetup.php` — те же файлы, что удаляет сам мастер при успешном завершении).
5. **Локальный debug включён.** В `/opt/www/bitrix/.settings.php` выставлено `exception_handling.debug = true`, в PHP `display_errors = On`: в JSON `errors` и HTML `<pre>` выводятся стектрейсы. Чтобы проверить поведение без стектрейсов, поставьте `debug` в `false` в массиве `exception_handling.value` файла `/opt/www/bitrix/.settings.php` внутри контейнера и перезапустите `php`.
6. **Отказ в доступе при прямом открытии страниц анонимом.** В AJAX `Access` фильтр идёт первым (`array_unshift` в `BaseController`), поэтому аноним и R1 на чужой экшен получают **HTTP 403** `Access denied` (не 401) и запись в `b_enplus_access_log`. При прямом открытии `/booking/` анонимом компонент `booking.form` выбрасывает `AccessDeniedException` из `executeComponent()`, и ядро показывает страницу ошибки со статусом 500 (при `debug=true` — с `<pre>`). Проверку страниц нужно выполнять под авторизованными пользователями соответствующей роли.
7. **Синхронизация между Vue-компонентами на одной странице.** `booking.form` и `booking.my` монтируются как отдельные корни Vue: после создания брони форма сразу показывает «Бронь №N создана» и блокирует повторное создание, а обновлённый список «Мои активные брони» и цифры матрицы появляются после перезагрузки страницы (после отмены в `booking.my` список обновляется сразу на клиенте).
