# Дозапрос по окружению En+ (после аудита №1) — отчёт read-only

> Актуальная инструкция внедрения: [docs/enplus-deployment.md](../enplus-deployment.md).

**Дата:** 2026-12-19
**Источник фактов:** локальный клон репозитория En+ `online.enplusgroup.com` (ветка `ENPLUS_143924_AI`, commit `3b2d9971e4`).
**Режим:** только чтение. Файлы в git-дереве не изменялись; БД не трогалась; коммитов/веток/PR нет.
**Вне git (боевые `dbconn.php`/`.settings.php`/`license_key.php`, каталог ядра `/bitrix`, CI-файлы) — даны готовые read-only команды (`.gitignore:5,68-74`).**

---

## 1. Краткая сводка

- **Ядро/PHP:** НЕ ПОДТВЕРЖДЕНО из репо — `bitrix/` gitignored. Команды §A-1.
- **Роутер:** сайт работает по классической модели Битрикс — страница-`.php` делает `require /bitrix/header.php`; REST идёт через штатный `Bitrix\Main\Routing\RoutingConfigurator` (файл `local/routes/routes.php` = closure-config), НЕ через `bx_router_start`. `bx.router` — библиотека-обёртка (`include.php` пуст), не диспетчер.
- **Как подключается routes.php:** closure из `local/routes/routes.php` подгружается ядром только при наличии `routing.value.config` в `.settings.php`; в stage-шаблоне `settings.php` ключа `routing` НЕТ → активация в боевом `.settings.php` (gitignored) — §A-3.
- **`/bitrix/services/main/ajax.php`:** stage nginx `root /var/www/html` + `location /`→FPM (`SCRIPT_FILENAME=$docroot$fastcgi_script_name`) — классический путь исполняется FPM, если файл есть в ядре. Проверка HTTP — §A-2.
- **Контроллеры/AJAX:** идиома En+ — `controllers` в `.settings.php` модуля (`beta.enplus/.settings.php`: `\Beta\Enplus\Controller → api`). Совместимо с `BX.ajax.runAction`.
- **Почта:** код использует и `\CEvent::Send`, и `\Bitrix\Main\Mail\Event::send`. Своего дренажа `b_event` в `local/cron/` НЕТ; `custom_mail` в репо не определён. Состояние очереди — §A-6 (SQL).
- **Cron без `b_agent`:** подтверждён шаблон `local/cron/**Cron.php` (`prolog_before.php` + `Agent::run()`). Планировщик задаётся вне репо — §A-8.
- **Vue:** в `local/vendors/script.js` есть Vue `2.6.12`; факт присваивания `window.Vue` по минифицированному бандлу НЕ подтверждён — проба §A-5. `local/templates/a-layout/style.css` физически есть.
- **БД connections:** stage — одно `default` `MysqliConnection`, slave нет → `FOR UPDATE` безопасен на stage; прод — §A-7.
- **`/booking`** свободен (0 совпадений в `urlrewrite.php`, `local/routes`, нет physical-dir).

---

## Q1. Версия ядра и PHP, сигнатуры

**Ответ:** ядро (`/bitrix`) не в git → версия и сигнатуры НЕ ПОДТВЕРЖДЕНЫ из репо. Косвенно: модули En+ хранят версию в `install/version.php` (примеры `enplus.gmfy/install/version.php`, `enplus.metrika/install/version.php`) либо inline в `CModule` (`beta.enplus/install/index.php`: `MODULE_VERSION='1.0.0'`).

**Источник:** `local/modules/beta.enplus/install/index.php` (инлайн-версия); `.gitignore:5` (`/bitrix`).

**НЕ ПОДТВЕРЖДЕНО → команды для человека (в контейнере stage, read-only, без запуска ядра/БД):**
```bash
# версия ядра
sed -n '1,40p' /var/www/html/bitrix/modules/main/classes/general/version.php
php -v
php -r 'echo PHP_VERSION,"\n";'
# сигнатуры
grep -nE "function (__construct|isAdmin|getRoles|getPermission)|abstract|class UserModel" \
  /var/www/html/bitrix/modules/main/lib/access/user/usermodel.php
grep -nE "__construct|function __construct" /var/www/html/bitrix/modules/main/lib/type/date.php
ls -la /var/www/html/bitrix/modules/main/lib/orm/fields/enumfield.php && \
  sed -n '1,60p' /var/www/html/bitrix/modules/main/lib/orm/fields/enumfield.php
grep -nE "protected .*\\\$action|__construct|class Base" \
  /var/www/html/bitrix/modules/main/lib/engine/actionfilter/base.php
```

## Q2. Docroot, `/bitrix/`, доступность `ajax.php` и CSS

**Ответ (факты):** docroot = `/var/www/html` (= корень репо, НЕ `public/`). `index` включает `bitrixsetup.php`; отдельного `location ~ \.php$` и `deny \.` в stage-конфе нет → `location /` отдаёт ВСЕ пути на FPM с `SCRIPT_FILENAME=$docroot$fastcgi_script_name`, значит `/bitrix/services/main/ajax.php` исполнится FPM, если файл есть в ядре. Ошибочные 404 от FPM (`fastcgi_intercept_errors on`) уходят в `@bitrix` → `bitrix/urlrewrite.php`. CSS/JS и `/local/assets` идут на `backend-static` (regex по расширению), то есть `/local/templates/a-layout/style.css` отдаётся статик-бэкендом.

**Источник:** `packages/stage-docker/nginx.conf:8-52`; `index.php:5,33`; `Test-Path local/templates/a-layout/style.css=True`.

**Фрагмент (nginx):**
```nginx
location ~* \.(jpg|...|js|css|...)$ { proxy_pass http://backend-static; }
location / { error_page 404 = @bitrix; root /var/www/html;
  fastcgi_pass backend-fpm:9000; fastcgi_index index.php;
  fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
location @bitrix { root /var/www/html; fastcgi_pass backend-fpm:9000;
  fastcgi_param SCRIPT_FILENAME $document_root/bitrix/urlrewrite.php; }
```

**НЕ ПОДТВЕРЖДЕНО (нет HTTP-доступа; боевой nginx-шаблон не в репо) → команды:**
```bash
# анонимно, только GET/HEAD
curl -sS -o /dev/null -w '%{http_code} %{content_type}\n' "https://<stage>/bitrix/services/main/ajax.php"
curl -sS "https://<stage>/bitrix/services/main/ajax.php" | head -c 300
curl -sS -I "https://<stage>/local/templates/a-layout/style.css"
# боевой конфиг (read-only)
nginx -T 2>/dev/null | sed -n '1,200p'
ls -la /var/www/html/bitrix/services/main/ajax.php /var/www/html/bitrix/header.php
```

## Q3. Тип роутера и механизм `local/routes/routes.php`

**Ответ (факты):** `local/routes/routes.php` — это closure над штатным ядровым `Bitrix\Main\Routing\RoutingConfigurator`, подключающий маршруты модулей через `include_once ... /routes.php` (gmfy). Внутри included-файла доступна переменная `$routes` (параметр замыкания). `bx.router/include.php` пуст (автоподключения диспетчера нет); `bx.router` даёт лишь `ExtendedRoutingConfigurator extends RoutingConfigurator` (расширяет `head/put/delete`) — вспомогательная библиотека. Stage-`settings.php` блока `routing` не содержит → активация маршрутов — в боевом `.settings.php` (gitignored).

**Источник:** `local/routes/routes.php:1-17`; `local/modules/enplus.gmfy/routes.php:1-22`; `bx.router/lib/bitrix/extendedroutingconfiguration.php:8-12`; `bx.router/include.php` (пусто).

**Фрагмент (routes.php — целиком):**
```php
<?php
use Bitrix\Main\Routing\RoutingConfigurator;
return function (RoutingConfigurator $routes) {
    include_once 'mobile_api.php';
    include_once 'mobile_api_v2.php';
    include_once __DIR__ . '/../modules/enplus.gmfy/routes.php';
    //NOTE: место добавления нового роутинга
};
```

**Фрагмент (gmfy routes.php — переменная `$routes`, глобальный include):**
```php
use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\Loader; use Enplus\GMFY\AjaxController;
Loader::includeModule('enplus.gmfy');
/** @var RoutingConfigurator $routes */
$routes->prefix('gmfy/api/v1')->group(function (RoutingConfigurator $routes) { ... });
```

**Вывод для модуля:** формат `enplus.booking/routes.php` (`$routes->prefix('booking/api/v1')->group(...)`) подходит 1-в-1; подключение — добавить одной строкой `include_once __DIR__ . '/../modules/enplus.booking/routes.php';` внутрь замыкания (префикс `booking/` не конфликтует — см. Q10). Боевой `bx_router_start`/`Main\Routing`/`routing_index.php` — проверить:
```bash
grep -rn "bx_router_start\|RoutingConfigurator\|routing_index" /var/www/html/bitrix/modules/main/ | head
php -r '$s=include "/var/www/html/bitrix/.settings.php"; var_export($s["routing"]??"NO_ROUTING_KEY");'
```

## Q4. Автолоад и пересечение namespace `Beta\Enplus`

**Ответ (факты):** composer (`local/composer.json`) регистрирует из проекта только `Adict\ => lib/Adict` (+ vendor-пакеты `BitrixPSR*`, `Bx\Geolocation`). `Beta\Enplus\` в composer, в `registerAutoLoadClasses`, в `.autoload.php` — не обнаружен (поиск по `local/modules` пуст). Значит `Beta\Enplus\…` грузит ядровый `Bitrix\Main\Loader` из `local/modules/beta.enplus/lib` (регистрация — в ядре, вне git). `beta.enplus/.settings.php` регистрирует контроллеры `\Beta\Enplus\Controller → api`.

**Риск перехвата `Beta\Enplus\Booking\`:** если ядро регистрирует `Beta\Enplus\` как префикс → `beta.enplus/lib`, то для `Beta\Enplus\Booking\Service\BookingService` путь `beta.enplus/lib/Booking/...` не найдётся и загрузка продолжится дальше по другим лоадерам. Точный порядок (classmap vs prefix) в ядре цитировать из git нельзя. Митигация: ваш `include.php` регистрирует точную карту классов `Loader::registerAutoLoadClasses('enplus.booking',[...])` ( exact-FQCN выигрывает у префиксов).

**Источник:** `local/composer.json:38-48`; `local/vendor/composer/autoload_psr4.php` (нет `Beta\Enplus`); `beta.enplus/lib/config.php:1` (`namespace Beta\Enplus;`); `beta.enplus/.settings.php:4-10`.

**НЕ ПОДТВЕРЖДЕНО (порядок в ядре) → проверка-resolver (в контейнере, поднимает ядро только на чтение):**
```bash
php -r 'require "/var/www/html/bitrix/modules/main/include/prolog_before.php";
\Bitrix\Main\Loader::includeModule("beta.enplus");
foreach ([\Beta\Enplus\ServiceList::class] as $c){ $f=(new ReflectionClass($c))->getFileName(); echo $c," => ",$f,"\n"; }
echo class_exists("Beta\\Enplus\\Booking\\Service\\BookingService")?"BOOKING_RESOLVED":"BOOKING_ABSENT(as expected before install)\n";'
# где ядро регистрирует Beta\Enplus:
grep -rn "registerClassPath\|registerAutoLoadClasses\|registerNamespace" /var/www/html/bitrix/modules/main/lib/loader.php | head
```

## Q5. Vue и ассеты `a-layout` (по файлам FS)

**Ответ (факты):** `header.php` грузит: `style.css` (физически существует, `local/templates/a-layout/style.css`), затем JS по порядку `/local/runtime/script.js`, `/local/vendors/script.js`, `…/a-layout/script.js`, и `CJSCore::Init(['jquery3'])`. `ui.vue`/`ui.bootstrap` не подключаются. Бандл `local/vendors/script.js` (3 МБ) содержит Vue `2.6.12`; найденные фрагменты только читают `window.Vue` (`window.Vue&&hu(window.Vue)`, `window.Vue?Oe=window.Vue…`) — факт присваивания `window.Vue` по минифицированному коду подтвердить нельзя.

**Источник:** `local/templates/a-layout/header.php:20-30`; `local/vendors/script.js` (grep `window.Vue`=1, `2.6.12`).

**Фрагмент (header):**
```php
$assets->addCss(SITE_TEMPLATE_PATH . '/style.css', true);
$assets->addJs('/local/runtime/script.js', true);
$assets->addJs('/local/vendors/script.js', true);
$assets->addJs(SITE_TEMPLATE_PATH . '/script.js', true);
CJSCore::Init(['jquery3']);
```

**НЕ ПОДТВЕРЖДЕНО:** (а) каталог `ui/vue` в ядре (gitignored); (б) рантайм-наличие `window.Vue`. Команды:
```bash
ls -la /var/www/html/bitrix/js/ui/vue/ 2>/dev/null | head -20        # есть ли ui.vue в ядре
# есть ли window.Vue на реальной странице a-layout:
curl -sS "https://<stage>/" -b "<auth>" | grep -o 'window.Vue[^,;)]\{0,20\}' | head
```
**Рекомендация:** цепочку `window.Vue → BX.VueVendor → BX.loadExt('ui.vue')` сохранить; для детерминизма — свой Vue 2 в бандле компонента.

## Q6. Почта и очередь `b_event`

**Ответ (факты):** кастомный код шлёт почту и старым (`\CEvent::Send`, напр. `local/lib/Adict/Events/ContestsIBlockEvents.php:174,230`, `beta.enplus/lib/events/iblockevents.php:292`), и новым API (`\Bitrix\Main\Mail\Event::send`, напр. `beta.enplus/lib/services/.../confrequestnotification.php:197`, `local/lib/Adict/Volunteering/Events/EventEasyToHelp.php:132`). В `local/cron/` дренажа `b_event`/`CheckEvents` нет (файлы: `updateFileWeather.php`, `gmfy/ClearEventCron.php`, `gmfy/SendEventCron.php`, `set-show-birhday/script.php`). `custom_mail` в репо не определён. Метод ядра `Mail\Event::send` не в git.

**Источник:** грепы по `local/lib`, `local/modules/{beta.enplus,enplus.gmfy}`; `local/cron/` листинг; `custom_mail` — 0 совпадений.

**НЕ ПОДТВЕРЖДЕНО (ядро + БД) → SQL/команды для человека (read-only):**
```sql
SHOW TABLES LIKE 'b_event%';
SELECT * FROM b_event_type WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' LIMIT 50;
SHOW COLUMNS FROM b_event_message;  -- затем SELECT только существующих коротких полей
SELECT ID,ACTIVE,EVENT_NAME,EMAIL_FROM,SUBJECT FROM b_event_message
 WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' LIMIT 50;
SHOW COLUMNS FROM b_event;          -- затем COUNT по НЕперсональной колонке статуса:
SELECT EVENT_NAME, COUNT(*) cnt FROM b_event
 WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' GROUP BY EVENT_NAME;
SELECT MODULE_ID,NAME,VALUE FROM b_option
 WHERE MODULE_ID='main' AND NAME IN ('email_from','server_name','site_name','agents_use_crontab');
```
```bash
grep -n "function send" /var/www/html/bitrix/modules/main/lib/mail/event.php | head   # send vs immediate
grep -rni "custom_mail" /var/www/html/bitrix/php_interface/dbconn.php /var/www/html/local/php_interface/ 2>/dev/null
```

## Q7. Соединения БД (`connections`) — master/slave

**Ответ (факты):** stage-шаблон `.settings.php` задаёт одно соединение `default`, `className=\Bitrix\Main\DB\MysqliConnection`, `options=2`, без slave/master-разделения. Значит `SELECT … FOR UPDATE` на одном соединении безопасен (нет read-реплики). Прод-`.settings.php` (gitignored) может отличаться — проверить.

**Источник:** `packages/stage-docker/settings.php:40-55` (пароль из env).

**Фрагмент (маскировано):**
```php
'connections' => ['value' => ['default' => [
  'className' => '\Bitrix\Main\DB\MysqliConnection',
  'host' => 'mysql', 'database' => 'prj', 'login' => '***', 'password' => '***', 'options' => 2,
]], 'readonly' => true],
```

**Команда для прода (маскирование, вывод без секретов):**
```bash
php -r '$s=include "/var/www/html/bitrix/.settings.php"; $c=$s["connections"]["value"]??[];
foreach($c as $k=>$v){ if(is_array($v)){unset($v["password"],$v["login"]);}
 echo $k,": ",json_encode($v),"\n"; }'
grep -rln "MysqliSlave\|getSlaveConnection\|getConnection('read')" /var/www/html/bitrix/modules/main/lib/db/ | head
```

## Q8. Внешний cron и шаблон `local/cron/**Cron.php`

**Ответ (факты):** единый шаблон подтверждён: константы, `if(empty($_SERVER['DOCUMENT_ROOT'])) $_SERVER['DOCUMENT_ROOT']=dirname(__DIR__,3);`, `require prolog_before.php`, `Loader::includeModule(...)`, `Agent::run()`. `gmfy` дополнительно хранит эталоны скриптов внутри модуля (`enplus.gmfy/file/cron/gmfy/*Cron.php`) — то есть скрипты кладутся в `local/cron/<name>/`. В репо нет crontab/`cron.d`/k8s-CronJob — планировщик задаётся вне git.

**Источник:** `local/cron/gmfy/SendEventCron.php:1-25`, `ClearEventCron.php:1-25`; `enplus.gmfy/file/cron/gmfy/`.

**Фрагмент:**
```php
<?php
define('NO_KEEP_STATISTIC', true); define('NOT_CHECK_PERMISSIONS', true);
define('CHK_EVENT', true); define('BX_NO_ACCELERATOR_RESET', true);
if (empty($_SERVER['DOCUMENT_ROOT'])) { $_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 3); }
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
use Bitrix\Main\Loader; use Enplus\GMFY\Agents\SendEventAgent;
try { if(!Loader::includeModule('enplus.gmfy')) throw new \Exception('...'); SendEventAgent::run(); } catch(\Exception $e){}
```

**Для модуля:** `local/cron/booking/NotificationCron.php`/`OverdueCron.php` — копия шаблона, `dirname(__DIR__,3)` = docroot (`local/cron/booking`→вверх 3), `Loader::includeModule('enplus.booking')`, `NotificationAgent::run()` / `OverdueAgent::run()`. **Расписание (кто вызывает) — НЕ ПОДТВЕРЖДЕНО → человек:**
```bash
grep -rns "local/cron\|Cron.php" /etc/cron* /var/spool/cron* 2>/dev/null
crontab -l -u bitrix 2>/dev/null; kubectl -n <ns> get cronjob -o wide 2>/dev/null
```
Ожидается: внешний cron перечисляет конкретные пути явно (значит добавить 2 явные строки) либо каталогом — уточнить у деплой-админа.

## Q9. Деплой rsync/Docker/opcache

**Ответ (факты):** боевого CI в репо нет: `.gitlab-ci.yml`, `app.Dockerfile`, `static.Dockerfile`, `.gitlab/` отсутствуют (упомянуты в `.dockerignore`, но не трекаются). Файла `rsync-include-modules.txt` в репо нет (в отчёте №1 он ошибочно приписан этому репо). `.dockerignore` НЕ исключает `.settings.php` (в отчёте №1 неверно). `packages/stage-docker/docker-compose.yml` — локальный стенд (`$CI_REGISTRY_IMAGE:app-$CI_COMMIT_REF_SLUG`, миграции через `sprint.migration/tools/migrate.php up`).

**Источник:** `.dockerignore:1-9`; `Test-Path .gitlab-ci.yml=False`; отсутствие `rsync-include-modules.txt`; `docker-compose.yml:14-53`.

**Фрагмент (.dockerignore целиком):**
```
node_modules
vendor
.git
packages/stage-docker
.gitlab-ci.yml
gitlab-ci
app.Dockerfile
static.Dockerfile
*.Dockerfile
```

**НЕ ПОДТВЕРЖДЕНО → человек:** прислать `.gitlab-ci.yml`/`app.Dockerfile` и `opcache`/`php.ini`:
```bash
cat /var/www/.../.gitlab-ci.yml ; grep -rn "rsync\|docker build\|opcache\|php-fpm\|/bitrix/cache" .gitlab-ci.yml *.Dockerfile ci/ packages/ 2>/dev/null
php -i | grep -i "opcache.validate_timestamps\|opcache.revalidate_freq\|date.timezone\|session.name\|sendmail_path"
```
Проверить, что деплой не режет `local/modules/**/.settings.php` и `local/templates/**/.default` (последние в `.gitignore` НЕ внесены — ок).

## Q10. Как открываются страницы с `enplus:*` компонентами

**Ответ (факты):** страницы — физические `.php`, которые `require /bitrix/header.php` и вызывают `$APPLICATION->IncludeComponent('enplus:…'/'beta.enplus:…', '<шаблон>', [params])`, затем `require /bitrix/footer.php`. Чистые URL вида `/birthdays/`, `/documents/company/` резолвятся физическими каталогами/`index.php` (в `urlrewrite.php` их нет). `enplus:web.push` вызывается прямо в `header.php:103`. `/booking` — 0 записей в `urlrewrite.php`, 0 в `local/routes`, physical-dir `/booking` отсутствует → имя свободно.

**Источник:** `index.php:5,22-33`; `birthdays/index.php:24`; `documents/company/index.php:21-23`; `local/templates/a-layout/header.php:103`; `urlrewrite.php` (grep `booking`=0).

**Фрагмент (`index.php`):**
```php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/header.php");
$APPLICATION->IncludeComponent('beta.enplus:main.vue', 'main-page', ['DI'=>ServiceLocator::getInstance(), ...]);
$APPLICATION->IncludeComponent('adict.enplus:birthday.widget', 'data', []);
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
```

**Вывод:** страницы бронирования делать физическими файлами `/booking/index.php`, `/booking/admin/index.php` (header→IncludeComponent `enplus:*`→footer); маршруты Битрикса не нужны и не конфликтуют.

## Q11. Приложение: конфиги и единый read-only блок

Уже приведены verbatim в Q3 (routes.php, gmfy), Q5 (header), Q7 (connections), Q8 (cron), Q9 (.dockerignore). Дополнительно:
```php
// local/modules/beta.enplus/.settings.php
return ['controllers'=>['value'=>['namespaces'=>['\\Beta\\Enplus\\Controller'=>'api']],'readonly'=>true]];
// local/composer.json (autoload)
"autoload": {"files":[...laravel-helpers...], "psr-4": {"Adict\\": "lib/Adict"}}
```
`.gitignore` значимые строки: `/bitrix`(5), `upload`(6), `/logs/*.log`(17), `/dbconn.php`(71), `/license_key.php`(72), `/settings.php`(73), `/license_restriction.php`(74). `.settings.php` и `.default/` в игноре НЕТ. `local/lib/composer.json` + `composer.lock` — отдельный composer для `local/lib` (уточнить у деплоя, устанавливается ли).

### Единый read-only блок для человека
```bash
# A-1 версия/PHP/сигнатуры
sed -n '1,40p' /var/www/html/bitrix/modules/main/classes/general/version.php; php -v

# A-2 ajax + css + docroot
ls -la /var/www/html/bitrix/services/main/ajax.php /var/www/html/bitrix/header.php
curl -sS -o /dev/null -w '%{http_code} %{content_type}\n' "https://<stage>/bitrix/services/main/ajax.php"

# A-3 активация маршрутов
php -r '$s=include "/var/www/html/bitrix/.settings.php"; var_export($s["routing"]??"NO_ROUTING_KEY");'

# A-5 ui.vue + рантайм window.Vue
ls -la /var/www/html/bitrix/js/ui/vue/ 2>/dev/null | head

# A-7 connections прод (маскировано) + MysqliSlave
php -r '$s=include "/var/www/html/bitrix/.settings.php";foreach(($s["connections"]["value"]??[]) as $k=>$v){unset($v["password"],$v["login"]);echo $k,": ",json_encode($v),"\n";}'

# A-8 планировщик
grep -rns "local/cron\|Cron.php" /etc/cron* 2>/dev/null; crontab -l -u bitrix 2>/dev/null

# A-9 CI/opcache
grep -rn "opcache.validate_timestamps\|rsync\|docker build" /var/www/.../ 2>/dev/null
```
```sql
SHOW TABLES LIKE 'b_event%';
SELECT * FROM b_event_type WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' LIMIT 50;
SHOW COLUMNS FROM b_event; SHOW COLUMNS FROM b_event_message;
SELECT EVENT_NAME, COUNT(*) cnt FROM b_event
 WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' GROUP BY EVENT_NAME;
SELECT MODULE_ID,NAME,VALUE FROM b_option WHERE MODULE_ID='main'
 AND NAME IN ('email_from','server_name','site_name','agents_use_crontab');
```

### Незакрытые пункты (НЕ ПОДТВЕРЖДЕНО)
- Версия ядра/PHP и ядровые сигнатуры (Q1) — gitignored, команды §A-1.
- Активация routing в боевом `.settings.php` (Q3) — §A-3.
- Рантайм-наличие `window.Vue` и каталог ядра `ui/vue` (Q5) — §A-5.
- Состояние/дренаж очереди `b_event` и `email_from` (Q6) — SQL §A-6.
- Прод `connections`/репликация (Q7) — §A-7.
- Источник расписания cron (Q8) и CI/opcache (Q9) — вне репо, §A-8/§A-9.

Порядок/поведение ядра (`Loader::autoLoad`, `Mail\Event::send`, `MysqliConnection` при транзакции) подтвердить только по исходникам ядра в контейнере — в git их нет.

---

## Отличия от отчёта №1 (важные поправки)
- Точка входа — классический `index.php` + `require /bitrix/header.php` в корне репо, а НЕ `public/index.php` + `bx_router_start`.
- `local/routes/routes.php` — ядровый `RoutingConfigurator` (closure-config), а не `bx.router`. Для модуля: добавить `include_once __DIR__.'/../modules/enplus.booking/routes.php';` в замыкание.
- `.dockerignore` НЕ режет `.settings.php`; в этом репо НЕТ `rsync-include-modules.txt` и боевого CI (gitlab/Dockerfiles не трекаются).
- `.gitignore` НЕ содержит правил на `.default/` и `.settings.php` (в отчёте №1 — неверно).
- Таблиц `b_mail_transport`/`b_mail_event`/`b_soc_messages`/`b_panel_menu` в модели En+ нет; почта — `b_event*` (точное имя уточнить через `SHOW TABLES LIKE 'b_event%'`).
