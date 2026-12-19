# Задача для сотрудника с доступом на stage: read-only проверки окружения En+ под установку `enplus.booking`

**Кому:** сотруднику с доступом по SSH к stage-окружению сайта En+ (`online.enplusgroup.com`, репозиторий ветки `ENPLUS_143924_AI`) и read-only доступом к stage-БД. Это задача для человека, а не для автономного агента.

**Цель:** за ~15–20 минут собрать точные значения параметров окружения, которые нельзя получить из git-репозитория (ядро и боевые `.settings.php`/`dbconn.php` в `.gitignore`), чтобы передать их агенту-разработчику модуля `enplus.booking` до установки на stage.

**Контекст:** на сайте En+ сейчас **нет модуля бронирования**. Модуль `enplus.booking` будет установлен впервые из репозитория `Sh1n0b1N3k0/ra_tretiyakovka` (ветка `develop`). Ниже нужно проверить только окружение сайта En+. По результатам двух предыдущих проверок (отчёты в `docs/research/ENPLUS_BOOKING_AUDIT.md` и `docs/research/ENPLUS_BOOKING_ENV_FOLLOWUP.md`) часть фактов уже известна из репо — здесь собираются только недостающие параметры с реальных файлов и БД контура.

## 1. Правила безопасности (обязательно прочитать до начала)

1. **Только чтение.** Не изменяйте никакие файлы сайта, не редактируйте `.settings.php`/`dbconn.php`, не устанавливайте и не обновляйте модули Битрикса, не запускайте миграции, `sprint.migration`, агентов или `cron_events.php`, не отправляйте тестовые письма. Не перезапускайте контейнеры, PHP-FPM, nginx, MySQL и cron. Не используйте `crontab -e` — только чтение.
2. **По умолчанию работаем на stage.** Если отдельный пункт помечен «для прода тоже полезно», выполняйте его на проде только если у вас уже есть разрешённый read-only доступ и вы пометите вывод как `PROD`. По умолчанию достаточно stage.
3. **SQL — только `SELECT` и `SHOW`.** Никаких `INSERT`, `UPDATE`, `DELETE`, `ALTER`, `DROP`, `TRUNCATE`, `CREATE`, `CALL` и `INTO OUTFILE`. Все SQL ниже не читают пароли, хеши, токены и персональные данные сотрудников — выполняйте их строго в приведённом виде, без `SELECT *` по `b_user`, `b_event` или `b_option`.
4. **Пароль БД вводите интерактивно.** Запускайте клиент `mysql` с флагом `-p` без значения (он спросит пароль в приглашении и не запишет его в историю shell) или используйте уже настроенный у вас локальный клиент с правами только на чтение. Не вставляйте пароль в командную строку и не присылайте строку подключения с паролем.
5. **HTTP-проверки только анонимные.** В `curl` ниже не передаются куки, `sessid` или токены авторизации. Не добавляйте флаг `-b` с вашими куками сессии. Для проверки `window.Vue` (шаг 7) куки вообще не нужны — используется обычная консоль браузера.
6. **Не пересылайте секреты и ПДн в отчёте.** Все команды ниже отфильтровывают секреты и персональные поля сами. Перед отправкой итогового текста бегло просмотрите вставленные выводы: там не должно быть значений `password`, `pass`, `token`, `secret`, `client_secret`, `private_key`, `license_key` или ФИО/email сотрудников. Если случайно попало — замените значение на `***` (название самого ключа оставьте).

## 2. Шаг 0 — подготовка переменных и информация о контуре

Выполните в shell на stage (если сайт работает внутри Docker-контейнеров и файлы внутри контейнера лежат в другом пути — зайдите в php/web контейнер через `docker compose exec -T <имя_сервиса> sh` или `docker exec -it <имя_контейнера> sh`, где работаете только на чтение, и укажите пути внутри контейнера; имя сервиса/контейнера смотрите через `docker ps --format '{{.Names}} {{.Image}}'` — это безопасная команда).

Скопируйте и выполните, **подставив реальный адрес stage вместо `https://STAGE_HOST_PLACEHOLDER`** (без завершающего слэша):

```bash
DOCROOT="/var/www/html"
STAGE_URL="https://STAGE_HOST_PLACEHOLDER"
[ -d "$DOCROOT" ] || echo "WARNING: DOCROOT $DOCROOT not found — поправьте путь вручную"
echo "DOCROOT=$DOCROOT STAGE_URL=$STAGE_URL"
date
date +%Z
hostname
uname -a
```

Дополнительно из каталога репозитория сайта (обычно совпадает с `DOCROOT`, либо укажите реальный путь клонированного git-репо):

```bash
cd /path/to/enplus/repo 2>/dev/null || cd "$DOCROOT"
git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "NO_GIT_REPO_AT_THIS_PATH"
git rev-parse HEAD 2>/dev/null || true
```

В отчёт (раздел `S0`) вставьте вывод этих команд. Проверьте глазами, что `STAGE_URL` заменён с плейсхолдера на реальный адрес.

## 3. Шаг 1 — версия ядра Битрикса, версия PHP и сигнатуры ядра

Зачем: наш модуль на локальном стенде проверен на ядре `main 26.150.0`, а целевая версия на En+ — `26.800.0`. Нужно подтвердить точную версию и убедиться, что сигнатуры базовых классов ядра совместимы (особенно наследование `UserModel` и типы дат).

Выполните (только чтение файлов, ядро Битрикса не запускается):

```bash
echo "=== version.php ==="
sed -n '1,60p' "$DOCROOT/bitrix/modules/main/classes/general/version.php"
echo "=== php -v ==="
php -v
echo "=== UserModel methods ==="
grep -nE "class UserModel|abstract|function (isAdmin|getRoles|getPermission)" "$DOCROOT/bitrix/modules/main/lib/access/user/usermodel.php"
echo "=== Date __construct ==="
grep -n -A 5 "function __construct" "$DOCROOT/bitrix/modules/main/lib/type/date.php" | head -20
echo "=== EnumField ==="
ls -la "$DOCROOT/bitrix/modules/main/lib/orm/fields/enumfield.php"
grep -nE "class EnumField|function __construct|values" "$DOCROOT/bitrix/modules/main/lib/orm/fields/enumfield.php" | head -20
echo "=== ActionFilter Base ==="
grep -nE "class Base|function __construct|\\\$action" "$DOCROOT/bitrix/modules/main/lib/engine/actionfilter/base.php" | head -25
```

Дополнительно — проверка поведения почтовой очереди на этом ядре (только строки кода без запуска):

```bash
echo "=== Mail/Event.php send() ==="
grep -n -A 45 "function send(" "$DOCROOT/bitrix/modules/main/lib/mail/event.php" | head -60
echo "=== EventManager checkEvents / executeEvents ==="
grep -n -A 22 "function checkEvents(" "$DOCROOT/bitrix/modules/main/lib/mail/eventmanager.php" | head -30
grep -n "bulk\|LIMIT\|lock(\|unlock(" "$DOCROOT/bitrix/modules/main/lib/mail/eventmanager.php" | head -20
```

В отчёт (раздел `S1`) вставьте весь вывод.

## 4. Шаг 2 — наличие ключевых файлов ядра и расширения `ui.vue` на диске

Зачем: модуль `ui` установлен, но `ui.vue` в Битриксе — это JS-расширение, файлы которого должны лежать на диске. Нужно убедиться, что фронт сможет загрузить Vue через стандартный механизм ядра.

```bash
ls -la "$DOCROOT/bitrix/services/main/ajax.php" "$DOCROOT/bitrix/header.php" "$DOCROOT/bitrix/footer.php"
ls -la "$DOCROOT/bitrix/routing_index.php" "$DOCROOT/bitrix/urlrewrite.php"
echo "=== /bitrix/js/ui/vue ==="
ls -la "$DOCROOT/bitrix/js/ui/vue/" 2>&1 | head -25
echo "=== module source ui/vue ==="
ls -la "$DOCROOT/bitrix/modules/ui/install/js/ui/vue/" 2>&1 | head -25
```

В отчёт (раздел `S2`) вставьте вывод целиком (включая возможные `No such file or directory` — они тоже важная информация).

## 5. Шаг 3 — анонимные HTTP-проверки публичных URL stage

Зачем: проверить, что запросы к стандартному AJAX Битрикса и к CSS шаблона реально доходят до PHP/статики, а не перехватываются чужим роутером или правилом запрета. Все запросы анонимные (`GET`, без кук и без POST), сайт этим ничего не меняет.

Проверьте, что `STAGE_URL` на шаге 0 заполнен реальным хостом (например `STAGE_URL='https://stage.online.enplusgroup.com'` — реальный адрес возьмите из вашего доступа), затем выполните:

```bash
echo "=== ajax.php status and first bytes ==="
curl -sS -m 20 -o /tmp/enplus_ajax_check.txt -w 'HTTP_CODE=%{http_code} CONTENT_TYPE=%{content_type}\n' "$STAGE_URL/bitrix/services/main/ajax.php"
head -c 500 /tmp/enplus_ajax_check.txt; echo
rm -f /tmp/enplus_ajax_check.txt

echo "=== a-layout style.css status ==="
curl -sS -m 20 -o /dev/null -w 'HTTP_CODE=%{http_code} CONTENT_TYPE=%{content_type} SIZE=%{size_download}\n' "$STAGE_URL/local/templates/a-layout/style.css"
```

Если curl с машины, с которой вы работаете, не достучался до stage из-за сетевой изоляции — повторите те же строки `curl` **внутри контейнера nginx/web на самом stage** с адресом `http://127.0.0.1` (или локальным именем виртуального хоста через `-H 'Host: <stage-host>'` — пример: `curl -sS -i -H 'Host: <stage-host>' 'http://127.0.0.1/bitrix/services/main/ajax.php' | head -c 600`).

В отчёт (раздел `S3`) вставьте статусы и первые 500 символов ответа `ajax.php`. Отдельно одной строкой укажите: HTML-страница 404 nginx это или ответ PHP Битрикса (JSON/текст ошибки/редирект).

## 6. Шаг 4 — блоки `routing` и `connections` из `.settings.php` (без секретов)

Зачем: нашему модулю для REST-маршрутов `/booking/api/v1/...` нужна регистрация в штатном `routing.config` (не перезаписывая чужие файлы), а транзакциям с `SELECT ... FOR UPDATE` — одно соединение с БД (master, без ухода на read-реплику).

Выполните (скрипт только читает PHP-массив конфига, не подключая ядро Битрикса, и удаляет `password`, `login`, `dsn` из вывода):

```bash
php -r '
$paths = [$argv[1] . "/bitrix/.settings.php", $argv[1] . "/local/.settings.php"];
$found = null;
foreach ($paths as $p) { if (is_file($p)) { $found = $p; break; } }
if (!$found) { echo "NO_SETTINGS_FILE_FOUND in bitrix/ or local/\n"; exit(0); }
$s = include $found;
echo "FILE=" . $found . "\n";
echo "TOP_KEYS=" . implode(",", array_keys($s)) . "\n";
echo "=== routing ===\n";
var_export($s["routing"] ?? "NO_ROUTING_KEY");
echo "\n=== connections (masked) ===\n";
foreach (($s["connections"]["value"] ?? []) as $k => $v) {
    if (is_array($v)) { unset($v["password"], $v["login"], $v["dsn"]); }
    echo $k . ": " . json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
}
' "$DOCROOT"
```

Дополнительно проверьте константу `BX_CRONTAB_SUPPORT` и наличие функции `custom_mail` — **только номера строк и имена найденных конструкций**, без вывода соседних строк с паролями БД:

```bash
echo "=== BX_CRONTAB_SUPPORT and custom_mail lines (numbers/defines only) ==="
grep -nE "BX_CRONTAB_SUPPORT|function custom_mail" "$DOCROOT/bitrix/php_interface/dbconn.php" "$DOCROOT/local/php_interface/"*.php 2>/dev/null || echo "NONE_FOUND"
```

Если `function custom_mail` найдена — откройте этот файл сами в редакторе на чтение и **своими словами опишите механику** (отправляет через внешний API, через SMTP или стандартно; какой `From` выставляет; есть ли ограничения на получателей). Сам код функции и значения паролей/ключей не вставляйте.

В отчёт (раздел `S4`) вставьте вывод команд и ваше краткое описание механики `custom_mail` (или `custom_mail отсутствует`).

## 7. Шаг 5 — SQL-проверки на stage-БД (только чтение, без секретов и ПДн)

Подключитесь к **stage** БД вашим штатным способом с вводом пароля в приглашение (например `mysql -h <stage-db-host> -u <ваш_readonly_user> -p enplus_db --default-character-set=utf8mb4`). Выполните внутри клиента ровно следующий набор:

```sql
-- S5.1 Версия СУБД, режимы SQL, изоляция и часовой пояс (наш код рассчитан на MSK и корректный SQL-режим)
SELECT VERSION() AS db_version;
SELECT @@GLOBAL.sql_mode AS global_sql_mode, @@SESSION.sql_mode AS session_sql_mode,
       @@GLOBAL.transaction_isolation AS tx_isolation,
       @@GLOBAL.time_zone AS global_tz, @@SESSION.time_zone AS session_tz, @@system_time_zone AS system_tz;

-- S5.2 Сайты и языки (только конфигурация сайта)
SELECT * FROM b_lang LIMIT 20;

-- S5.3 Группы пользователей (только конфигурация групп — нужны ID для выбора или создания группы R2)
SELECT * FROM b_group ORDER BY ID LIMIT 50;

-- S5.4 Несекретные опции main (белый список точных имён — флаги фоновых заданий, время/отправитель)
SELECT MODULE_ID, NAME, VALUE FROM b_option
WHERE MODULE_ID = 'main'
  AND NAME IN ('email_from', 'server_name', 'site_name', 'agents_use_crontab', 'check_events', 'check_agents');

-- S5.5 Нет ли уже опций нашего модуля (до установки ожидается 0 строк)
SELECT COUNT(*) AS enplus_booking_options FROM b_option WHERE MODULE_ID = 'enplus.booking';

-- S5.6 Состояние ВСЕЙ очереди писем Битрикса b_event — только COUNT по коду статуса (без C_FIELDS и адресов!)
-- Показывает, копится ли очередь и с какой даты стоят старые неотправленные письма
SELECT SUCCESS_EXEC, COUNT(*) AS cnt
FROM b_event GROUP BY SUCCESS_EXEC ORDER BY cnt DESC LIMIT 20;

SELECT COUNT(*) AS pending_count, MIN(DATE_INSERT) AS oldest_pending, MAX(DATE_INSERT) AS newest_pending
FROM b_event WHERE SUCCESS_EXEC = 'N';

-- S5.7 Агенты b_agent — только агрегаты (проверка, что на En+ агенты не используются)
SELECT COUNT(*) AS total_agents, SUM(CASE WHEN ACTIVE = 'Y' THEN 1 ELSE 0 END) AS active_agents FROM b_agent;
SELECT COUNT(*) AS booking_agents FROM b_agent WHERE MODULE_ID = 'enplus.booking';

-- S5.8 Уже существующие таблицы модуля (до установки ожидается пустой список)
SHOW TABLES LIKE 'b_enplus%';
```

В отчёт (раздел `S5`) вставьте результаты каждого запроса под его номером (`S5.1`…`S5.8`). Если какой-то запрос вернул ошибку неизвестного столбца — не исправляйте наугад с `SELECT *`, просто пришлите текст ошибки и результат `SHOW COLUMNS FROM <имя_таблицы>`.

## 8. Шаг 6 — как внешний cron вызывает скрипты `local/cron` и что с расписанием

Зачем: на En+ не используются агенты `b_agent`, вместо них периодические скрипты лежат в `local/cron/**`. Мы добавим туда скрипты нашего модуля — нужно знать, перечисляет ли crontab каждый скрипт явно или вызывает пачкой, и с какой частотой уже разбирается почта.

Выполните (все команды только читают; `sed` дополнительно маскирует возможные значения `pass`/`token`/`key`/`secret` на случай если они передаются в командной строке):

```bash
echo "=== local/cron listing ==="
ls -la "$DOCROOT/local/cron" 2>&1 | head -60

echo "=== system cron files mentioning local/cron or Cron.php ==="
grep -rnsE "local/cron|Cron\.php|cron_events" /etc/crontab /etc/cron.d /var/spool/cron 2>/dev/null \
  | sed -E 's/((pass|token|key|secret)[^ =]*=)[^ ]+/\1***/Ig' || echo "NO_MATCHES_IN_ETC"

echo "=== current user crontab (read-only -l) ==="
crontab -l 2>/dev/null | sed -E 's/((pass|token|key|secret)[^ =]*=)[^ ]+/\1***/Ig' || echo "NO_USER_CRONTAB"

echo "=== bitrix user crontab if readable (read-only -l) ==="
crontab -l -u bitrix 2>/dev/null | sed -E 's/((pass|token|key|secret)[^ =]*=)[^ ]+/\1***/Ig' || echo "CANNOT_READ_BITRIX_CRONTAB"
```

Если планировщик настраивается в Kubernetes (`kubectl` доступен и у вас read-only права) — выполните ТОЛЬКО `-o wide` (не `-o yaml`, потому что в `yaml` бывают переменные окружения с секретами; замените `<namespace>` на реальный namespace):

```bash
kubectl -n <namespace> get cronjobs -o wide 2>&1 | head -40
```

В отчёт (раздел `S6`) вставьте выводы и одним предложением ответьте: перечислены ли скрипты `local/cron` в расписании явно по путям или запускаются по общей маске/скрипту-обёртке, и как часто выполняются задачи (интервал).

## 9. Шаг 7 — проверка `window.Vue` в браузере и загрузки `style.css` на шаблоне `a-layout`

Зачем: в бандле шаблона `local/vendors/script.js` вшит Vue `2.6.12`, но по минифицированному коду нельзя понять, попадает ли он в глобальный `window.Vue`. От этого зависит, будет ли наш фронт брать уже загруженный хостом Vue или подгружать `ui.vue` из ядра. Куки и пароли здесь не нужны.

Как сделать в обычном браузере (Chrome/Edge/Firefox):

1. Откройте любую публичную страницу сайта stage, которая работает на шаблоне `a-layout` (например главную `$STAGE_URL/`, можно даже не входить под логином, если шаблон тот же).
2. Откройте инструменты разработчика клавишей `F12` (или `Cmd+Option+I` на macOS) и перейдите на вкладку **Console** (Консоль).
3. Вставьте и выполните строку:

   ```javascript
   typeof window.Vue + ' | version=' + (window.Vue && window.Vue.version)
   ```

4. Затем выполните вторую строку (проверяет наличие стандартной загрузки расширений Битрикса и локальных скриптов шаблона на странице):

   ```javascript
   typeof BX + ' | loadExt=' + (typeof BX !== 'undefined' && typeof BX.loadExt) + ' | scripts=' + Array.from(document.scripts).map(s => s.src).filter(Boolean).filter(s => s.includes('vendors') || s.includes('runtime')).join(',')
   ```

5. Не копируйте вкладку Network с заголовками Cookie или HAR-архив целиком — скопируйте только две строки результата из консоли.

В отчёт (раздел `S7`) вставьте две полученные строки и адрес URL страницы, на которой проверяли.

## 10. Шаг 8 — где лежат боевые CI и Dockerfile сборки (если доступны)

В основном репо сайта файлов `.gitlab-ci.yml` и `app.Dockerfile` нет (они не отслеживаются в git). Если у вас есть доступ к репо CI/деплоя En+ или к их копии на stage — укажите путь к ним и выполните по конкретным файлам (подставьте реальные пути в переменные `CI_FILE` и `DOCKERFILE` вместо плейсхолдеров; если файлов нет под рукой — просто напишите `НЕТ ДОСТУПА К CI`, это нормально, не ищите их рекурсивным grep по всему диску):

```bash
CI_FILE="/path/to/.gitlab-ci.yml"
DOCKERFILE="/path/to/app.Dockerfile"
grep -nE "rsync|--exclude|--include|docker build|COPY |ADD |opcache|cache" "$CI_FILE" "$DOCKERFILE" 2>/dev/null \
  | sed -E 's/((pass|token|key|secret)[^ =:"]*[:=])[ ]*[^ ,;"]+/\1 ***/Ig' | head -80
```

В отчёт (раздел `S8`) вставьте путь к CI/Dockerfile (в каком репозитории они лежат, ссылку на репозиторий без токена) и вывод команды.

## 11. Как вернуть результат (шаблон отчёта)

Соберите ответ в одном сообщении/Markdown-файле строго по шаблону ниже — по нему агент-разработчик (или агент в Kimi Code) сразу сведёт результаты с кодом модуля без дополнительных вопросов:

````markdown
# Результаты stage-проверок окружения En+

- Исполнитель (ФИО или логин сотрудника — по желанию): <...>
- Дата и время выполнения: <...>
- Контур: stage (и отдельно пометить, если какой-то шаг выполнялся на prod)
- Как выполнялось (на хосте напрямую / внутри контейнера `<имя>`): <...>

## S0. Окружение и репозиторий
```text
<вывод шага 0>
```

## S1. Версия ядра, PHP и сигнатуры
<вывод шага 1 в блоке кода>

## S2. Файлы ядра и ui/vue на диске
<вывод шага 2 в блоке кода>

## S3. Анонимные HTTP-проверки (статусы + первые 500 символов ajax.php + вывод «это JSON/ответ PHP или HTML 404 nginx»)
<вывод шага 3>

## S4. Блоки routing и connections, BX_CRONTAB_SUPPORT и custom_mail
<вывод шага 4 без секретов + краткое описание механики custom_mail своими словами или «отсутствует»>

## S5. Результаты SQL (S5.1–S5.8)
<результаты каждого запроса по номерам>

## S6. Внешний cron и расписание
<вывод шага 6 + 1 предложение о способе перечисления скриптов и интервале>

## S7. window.Vue в браузере на шаблоне a-layout
- URL страницы: <...>
- Строка 1 (`typeof window.Vue ...`): <результат>
- Строка 2 (`typeof BX ...`): <результат>

## S8. CI / Dockerfile сборки (или «НЕТ ДОСТУПА К CI»)
<путь/репозиторий + отфильтрованный вывод или пометка об отсутствии>
````

Перед отправкой ещё раз проверьте: нет ли в тексте реальных паролей, токенов, ключей API, `client_secret`, содержимого `C_FIELDS` писем или построчных ФИО/email сотрудников. Если сомневаетесь в какой-то строке — замените её на `***` и отметьте, что заменили значение.
