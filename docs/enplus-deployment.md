# Установка `enplus.booking` на сайт En+

Инструкция предназначена для первого внедрения текущего модуля из `develop` на существующий сайт En+. Сначала выполняется установка на stage, затем — после QA и отдельного разрешения — на production. Любое несовпадение окружения с перечисленными предусловиями останавливает установку до разбора, а не исправляется вслепую на сервере.

Исторический аудит содержит сведения о другом тексте ТЗ. Актуальны эта инструкция и отчёт `docs/research/ENPLUS_BOOKING_ENV_FOLLOWUP.md`; сущности `PromoCard`, `DomainMonitor`, параметр `?view=` и корневой `install.php` к этому модулю не относятся.

## 1. Подтверждённые факты и незакрытые вопросы

### 1.1 Факты из read-only исследований

Источники: `docs/research/ENPLUS_BOOKING_ENV_FOLLOWUP.md` и исторический `docs/research/ENPLUS_BOOKING_AUDIT.md` с учётом исправлений followup.

- Docroot сайта — `/var/www/html`; это корень классического сайта Битрикса, а не каталог `public/`.
- Публичные страницы — физические PHP-файлы с `require /bitrix/header.php` и `require /bitrix/footer.php`.
- `local/routes/routes.php` — closure-конфиг штатного `Bitrix\Main\Routing\RoutingConfigurator`; `bx.router` не является единой точкой входа сайта.
- `/booking/` и `/booking/admin/` свободны: физических страниц и конфликтующих записей в исследованных `urlrewrite.php` и `local/routes` не найдено. Перед копированием это проверяется повторно на конкретном контуре.
- В `local/components/enplus/` уже есть компоненты En+, включая `bank-card`, `buy-tariff` и другие. Общий каталог нельзя заменять.
- `bx.rusal.openid` создаёт полноценную сессию Битрикса после SSO. При повторном входе группы пользователя кодом En+ не перезаписываются, поэтому вручную выданная группа R2 должна сохраняться; это проверяется на stage фактическим повторным SSO-входом.
- En+ не использует `b_agent` для периодики: на исследованном контуре таблица была пуста, а задачи запускаются внешним cron через PHP-скрипты. Для модуля на En+ нужен режим `use_cagent_scheduler='N'`.
- Почтовый сайт и язык — `s1` и `ru`; `main.email_from=no-reply@enplusgroup.com`. SMTP и другие секреты в модуль не переносятся.
- Исследованная БД — Percona/MySQL 8.0, `sql_mode` пустой, изоляция `READ-COMMITTED`, системный часовой пояс `MSK`.

### 1.2 Что остаётся неподтверждённым до вывода S0–S8

Нельзя считать проверенными по одному git-репозиторию:

- версию `main` 26.800.0, PHP 8.2 и фактические сигнатуры ядра;
- production `connections`, наличие read-реплики и путь выполнения `SELECT ... FOR UPDATE`;
- блок `routing` в боевом `.settings.php`;
- состояние и существующий дренаж всей очереди `b_event`, наличие `custom_mail`;
- фактический источник и расписание внешнего cron;
- наличие `window.Vue` версии 2 и файлов `ui.vue` на целевом ядре;
- боевые CI, Dockerfile, rsync-фильтры, правила opcache и очистки кешей.

На момент подготовки инструкции опубликованного результата stage-проверок в репозитории нет. Его нужно получить по `docs/agents/en-plus-stage-checks-task.md`, а не заполнять предположениями.

## 2. Предусловия: разбор S0–S8 и критерии остановки

Установку начинает администратор En+ на stage после получения результатов S0–S8. До этого делается полная резервная копия БД и проверяется возможность восстановления. Бэкап нужен перед установкой на любом контуре, включая production.

| Раздел | Что влияет на внедрение |
|---|---|
| S0 | Реальный контур, docroot, ветка и commit сайта; вывод должен относиться именно к stage |
| S1 | Версии `main`/PHP, сигнатуры `UserModel`, `Type\Date`, `EnumField`, `ActionFilter\Base`; поведение `Mail\Event::send()` и `EventManager` |
| S2 | Наличие `ajax.php`, `header.php`, `footer.php`, `routing_index.php`, `urlrewrite.php` и файлов `ui.vue` |
| S3 | Доступность штатного `ajax.php` и статических ресурсов через реальный nginx, отсутствие перехвата в чужой 404 |
| S4 | `routing.config`, `connections`, `BX_CRONTAB_SUPPORT`, механика `custom_mail`; секреты из вывода исключаются |
| S5 | Версия и режимы БД, `s1`/`ru`, реальные группы, текущие опции, очередь `b_event`, `b_agent`, отсутствие старых `b_enplus%` |
| S6 | Пользователь планировщика, явные пути или общий runner, часовой пояс и текущая частота почтового дренажа |
| S7 | `window.Vue`, его версия, `BX.loadExt`, фактическая загрузка ассетов шаблона `a-layout` |
| S8 | CI/Dockerfile/rsync: фильтры `.settings.php`, `.default`, `local/modules`, opcache и очистка кеша |

**СТОП:** при несовместимых сигнатурах `UserModel`, `Bitrix\Main\Type\Date`, `Bitrix\Main\ORM\Fields\EnumField` или `Bitrix\Main\Engine\ActionFilter\Base` установка прекращается до решения разработчика. Нельзя менять наследование, типы дат или фильтры прямо на stage. Аналогично останавливаются работы при read-only/replica-подключении для транзакций, неподдерживаемой версии PHP, отсутствии штатного AJAX или неподтверждённом пути доставки почты.

Если production `connections` отличается от stage, проверка выполняется отдельно на production перед его включением. Транзакции и блокировки должны использовать master/основное соединение, а не читающую реплику.

## 3. Копирование кода только добавлением

### 3.1 Разрешённый набор файлов

В репозиторий En+ добавляются:

1. Каталог `local/modules/enplus.booking/` целиком: `.settings.php`, `include.php`, `default_option.php`, `routes.php`, `install/`, `lib/`, `assets/`, `cron/` и остальные файлы модуля.
2. Ровно пять новых каталогов в существующем `local/components/enplus/`:
   - `booking.form`;
   - `booking.my`;
   - `admin.board`;
   - `nsi.panel`;
   - `eventlog`.

**Запрещено заменять весь `local/components/enplus/` каталогом из репозитория модуля.** Существующие компоненты En+ должны остаться нетронутыми. Не копируются `docker/`, `docker/kernel-stand/`, тесты, задачи и стендовые страницы.

Проверка списка изменений:

```bash
cd /path/to/enplus/repo
git status --short -- \
  local/modules/enplus.booking \
  local/components/enplus/booking.form \
  local/components/enplus/booking.my \
  local/components/enplus/admin.board \
  local/components/enplus/nsi.panel \
  local/components/enplus/eventlog
```

### 3.2 Проверка ignore-правил

Следующая команда не изменяет файлы:

```bash
printf '%s\n' \
  'local/modules/enplus.booking/.settings.php' \
  'local/modules/enplus.booking/include.php' \
  'local/components/enplus/booking.form/templates/.default/script.js' \
  'local/components/enplus/booking.my/templates/.default/script.js' \
  'local/components/enplus/admin.board/templates/.default/script.js' \
  'local/components/enplus/nsi.panel/templates/.default/script.js' \
  'local/components/enplus/eventlog/templates/.default/script.js' \
  | git check-ignore --stdin -v
```

`git check-ignore -v` печатает только игнорируемые пути. Ожидаемый результат здесь — пустой вывод и exit code 1: это означает, что ни один путь не игнорируется. Exit code 0 и строка с правилом означают проблему, которую нужно устранить в деплое, а не обходить принудительным `git add -f`.

По результату S8 отдельно проверяются `.dockerignore`, CI и rsync. В выходной образ и на сервер должны попадать модульный `.settings.php`, все `templates/.default/`, cron-скрипты и ассеты. В исследованном репозитории En+ `.dockerignore` не исключает `.settings.php`, а файлов боевого CI и `rsync-include-modules.txt` в git нет; это не заменяет проверку реального pipeline.

## 4. Подключение REST-маршрутов без потери маршрутов En+

### 4.1 Изменение существующего closure

**Файлы `local/routes/routes.php` и `local/routes/web.php` из репозитория модуля предназначены для его стенда. Их нельзя копировать поверх файлов En+.**

В существующем En+ `local/routes/routes.php` добавляется одна строка внутрь closure. Существующие include и NOTE сохраняются:

```php
<?php

use Bitrix\Main\Routing\RoutingConfigurator;

return function (RoutingConfigurator $routes) {
    include_once 'mobile_api.php';
    include_once 'mobile_api_v2.php';
    include_once __DIR__ . '/../modules/enplus.gmfy/routes.php';
    include_once __DIR__ . '/../modules/enplus.booking/routes.php';
    //NOTE: место добавления нового роутинга
};
```

Если на реальном контуре есть дополнительные include, они тоже сохраняются. Пример выше не является разрешением перезаписать более новый файл.

### 4.2 Активация `routing` и кеш

В боевом `.settings.php` проверяется блок `routing`. Для сайта без существующего списка конфигов нужная форма:

```php
'routing' => [
    'value' => [
        'config' => ['routes.php'],
    ],
],
```

Если `routing.value.config` уже существует, в массив только добавляется `'routes.php'`; чужие basename не удаляются. Ядро ищет перечисленные файлы как `local/routes/<basename>`. Изменение выполняет администратор En+ после бэкапа конфигурации, без вывода соседних секретов в отчёт.

После изменения маршрутов очищается только кеш маршрутов, без перезапуска MySQL:

```bash
rm -rf -- /var/www/html/bitrix/cache/routing
```

Команда выполняется на stage с разрешения администратора и только после проверки пути. Альтернативно используется штатная очистка managed/routing cache ядра. Затем read-only HTTP/маршрутная проверка подтверждает и старые маршруты En+, и `/booking/api/v1/...`.

## 5. Группа R2 и настройки модуля

### 5.1 Реальная группа R2

Администратор создаёт отдельную группу R2 штатно через админку Битрикса либо согласованный `GroupTable`/`CGroup`-сценарий. ID заранее не выдумывается: значения 6/7 с локального стенда и существующие ID 1–10 En+ не переносятся.

После создания администратор задаёт уникальные `NAME` и `STRING_ID`, а ID читает запросом:

```sql
SELECT ID, NAME, STRING_ID
FROM b_group
WHERE STRING_ID = '<STRING_ID_ЗАДАННЫЙ_АДМИНИСТРАТОРОМ>';
```

Этот реальный ID строкой записывается в `access_r2_group_ids`. Пользователей в группу добавляет администратор штатными средствами; прямой `INSERT` в `b_user_access` запрещён. Если код `G<ID>` не появился после назначения группы, используется штатный пересчёт прав Битрикса.

### 5.2 Все опции и значения по умолчанию

Значения ниже сверены с `local/modules/enplus.booking/default_option.php` после PR 1–3. Настройки хранятся в `b_option` под `MODULE_ID='enplus.booking'` и изменяются через `Option::get`/`Option::set` или НСИ-панель, а не правкой PHP.

| Опция | Дефолт в коде | Значение/действие на En+ |
|---|---|---|
| `limit_max_cards` | `6` | Максимум карт; подтверждается владельцем процесса |
| `limit_horizon_days` | `7` | Горизонт в днях |
| `limit_active_bookings` | `1` | Лимит активных броней в настройках НСИ |
| `limit_form_timeout` | `1800` | TTL формы в секундах, 30 минут |
| `limit_deadline_hour` | `16` | Час дедлайна текущего дня по МСК |
| `issue_window_start` | `'14:00'` | Начало регламентного окна выдачи |
| `issue_window_end` | `'18:00'` | Конец регламентного окна выдачи |
| `return_deadline_hour` | `12` | Час возврата по МСК |
| `contact_name` | `''` | Заполняет администратор до уведомлений |
| `contact_email` | `''` | Рабочий контакт ответственного |
| `backup_email` | `''` | Резервный админский email и получатель теста |
| `issue_location` | `''` | Место выдачи, OQ-4 |
| `return_location` | `''` | Место возврата; пустое значение заменяется местом выдачи в письме |
| `access_r2_group_ids` | `''` | Строка с реальным ID R2; допускается CSV/список через пробел или `;` |
| `vk_emails` | `'[]'` | JSON-массив получателей копий T-01/T-02/T-03 |
| `archive_days` | `7` | Дней после окончания `new`-брони до архивирования |
| `mail_site_id` | `'s1'` | Явно `'s1'`, до `InstallMailEvents` |
| `mail_language_id` | `'ru'` | Явно `'ru'`, до `InstallMailEvents` |
| `login_page_url` | `'/auth/'` | Подтверждённый локальный URL входа En+ |
| `login_redirect_param` | `'redirect'` | Подтверждённое имя GET-параметра возврата |
| `use_cagent_scheduler` | `'Y'` | На En+ обязательно `'N'`, до `DoInstall` |
| `mail_cron_max_batches` | `40` | Максимум вызовов `CEvent::ExecuteEvents()` за один CLI-запуск |
| `agent_dry_run` | `'N'` | Зарезервированная опция; текущий код не должен считаться реализующим dry-run |
| `agent_notif_last_run` | `''` | Служебное поле heartbeat; вручную не заполнять |
| `agent_overdue_last_run` | `''` | Служебное поле heartbeat; вручную не заполнять |

Для `login_page_url` нельзя автоматически подставлять `/sso/?target=`: этот адрес упоминался в старом аудите, но не подтверждён в git. Нужно сверить реальный код/документацию входа En+. Допускается только локальный путь, начинающийся с одного `/`; абсолютные и protocol-relative URL отклоняются. Имя параметра возврата должно соответствовать этой странице входа и регулярному выражению `[A-Za-z0-9_.-]+`.

### 5.3 Обязательные опции до установки

Следующий CLI-шаблон запускается на stage только после замены переменных окружения подтверждёнными несекретными значениями. Он намеренно выполняется **до `DoInstall`**: `InstallAgents()` прочитает `N`, а `InstallMailEvents()` получит правильные сайт и язык.

```bash
ENPLUS_R2_GROUP_ID='<реальный_ID>' \
ENPLUS_LOGIN_URL='<подтверждённый_локальный_URL>' \
ENPLUS_LOGIN_REDIRECT_PARAM='<подтверждённый_параметр>' \
php <<'PHP'
<?php
declare(strict_types=1);

$_SERVER['DOCUMENT_ROOT'] = '/var/www/html';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Config\Option;

try {
    $groupId = getenv('ENPLUS_R2_GROUP_ID');
    $loginUrl = getenv('ENPLUS_LOGIN_URL');
    $redirectParam = getenv('ENPLUS_LOGIN_REDIRECT_PARAM');
    if (!is_string($groupId) || !ctype_digit($groupId) || (int)$groupId < 1
        || !is_string($loginUrl) || !str_starts_with($loginUrl, '/') || str_starts_with($loginUrl, '//')
        || !is_string($redirectParam)
        || preg_match('/^[A-Za-z0-9_.-]+$/', $redirectParam) !== 1
    ) {
        throw new InvalidArgumentException('Check R2 group and local login settings');
    }

    $options = [
        'access_r2_group_ids' => $groupId,
        'use_cagent_scheduler' => 'N',
        'mail_site_id' => 's1',
        'mail_language_id' => 'ru',
        'mail_cron_max_batches' => 40,
        'login_page_url' => $loginUrl,
        'login_redirect_param' => $redirectParam,
    ];
    foreach ($options as $name => $value) {
        Option::set('enplus.booking', $name, $value);
    }
    foreach (array_keys($options) as $name) {
        Option::get('enplus.booking', $name);
    }
    echo "OPTIONS_OK\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
PHP
```

Лимиты, контакты, места и получатели копий после установки заполняются через НСИ-панель либо отдельным аналогичным `Option::set`-скриптом. Пароли, SMTP-учётные данные, токены и cookie в такой массив не добавляются.

## 6. Установка модуля

### 6.1 `DoInstall`

После бэкапа, S0–S8, копирования файлов и настройки обязательных опций администратор может установить модуль через штатный раздел модулей Битрикса. Эквивалентный CLI-вариант:

```bash
php <<'PHP'
<?php
declare(strict_types=1);

$_SERVER['DOCUMENT_ROOT'] = '/var/www/html';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
require $_SERVER['DOCUMENT_ROOT'] . '/local/modules/enplus.booking/install/index.php';

try {
    $installer = new enplus_booking();
    if (!$installer->DoInstall()) {
        throw new RuntimeException('DoInstall failed: ' . (string)$installer->LAST_ERROR);
    }
    echo "MODULE_INSTALL_OK\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
PHP
```

`DoInstall()` регистрирует модуль и последовательно вызывает `InstallDB()`, `InstallAgents()`, `InstallMailEvents()`. Создаются пять таблиц через `CREATE TABLE IF NOT EXISTS`:

- `b_enplus_booking`;
- `b_enplus_card_stock`;
- `b_enplus_closed_date`;
- `b_enplus_access_log`;
- `b_enplus_event_log`.

Почтовый установщик создаёт/обновляет типы и четыре шаблона `ENPLUS_T01`, `ENPLUS_T02`, `ENPLUS_T03`, `ENPLUS_TEST` для выбранных `mail_site_id`/`mail_language_id`. Два ежедневных агента регистрируются только при `use_cagent_scheduler='Y'`; при предустановленном `'N'` новых строк модуля в `b_agent` быть не должно. Разовый TTL-агент при создании брони в режиме `'N'` также не регистрируется.

`InstallPublicPages()` в `DoInstall()` не вызывается и выполняется отдельно, как описано ниже.

### 6.2 Проверка DI без записи в БД

Модульные `controllers` и `services` находятся в `local/modules/enplus.booking/.settings.php` и подхватываются при `Loader::includeModule`. После установки выполняется read-only проверка ServiceLocator:

```bash
php -r '
$_SERVER["DOCUMENT_ROOT"] = "/var/www/html";
require $_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php";
\Bitrix\Main\Loader::includeModule("enplus.booking");
$service = \Bitrix\Main\DI\ServiceLocator::getInstance()
    ->get(\Beta\Enplus\Booking\Access\BookingAccessPolicy::class);
if (!$service instanceof \Beta\Enplus\Booking\Access\BookingAccessPolicy) {
    fwrite(STDERR, "BOOKING_ACCESS_POLICY_NOT_REGISTERED\n");
    exit(1);
}
echo "DI_OK\n";
'
```

Одновременно проверяется, что `BX.ajax.runAction('enplus:booking.BookingController.myList')` и остальные контроллеры разрешаются на целевом ядре. Это не повод менять общий `.settings.php` сайта: DI модуля находится в его собственном файле.

### 6.3 Базовые справочники без стендового seed

Модуль не заполняет production-остатки автоматически. Администратор вводит даты и количество карт через НСИ-панель, затем добавляет закрытые даты и настройки. Проверяется инвариант:

```sql
SELECT COUNT(*) AS BAD_STOCK
FROM b_enplus_card_stock
WHERE AVAILABLE <> TOTAL - RESERVED;
```

Ожидается `BAD_STOCK=0`.

**`docker/kernel-stand/` и `docker/kernel-stand/scripts/seed.php` предназначены только для локального стенда. На En+ их не копируют и не запускают:** seed создаёт тестовых пользователей/данные и меняет стендовые настройки входа.

## 7. Публичные страницы и Vue 2

### 7.1 Безопасный установщик страниц

После `DoInstall()` запускается отдельный метод. Он копирует только два эталонных `index.php`, создаёт каталоги с `0755` и никогда не перезаписывает существующий файл.

```bash
php <<'PHP'
<?php
declare(strict_types=1);

$_SERVER['DOCUMENT_ROOT'] = '/var/www/html';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
require $_SERVER['DOCUMENT_ROOT'] . '/local/modules/enplus.booking/install/index.php';

try {
    $installer = new enplus_booking();
    $result = $installer->InstallPublicPages();
    echo json_encode(
        $result,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ), "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
PHP
```

Ожидаемый результат при первой установке: `/var/www/html/booking/index.php` и `/var/www/html/booking/admin/index.php` перечислены в `installed`, а `skipped_existing` пуст. При повторном запуске оба пути должны попасть в `skipped_existing`; содержимое существующих файлов сохраняется. Если файл существовал до внедрения, его содержимое проверяет администратор, а не заменяет автоматически.

`/booking/` подключает `booking.form` и `booking.my`. `/booking/admin/` подключает `admin.board`, а `?tab=nsi` и `?tab=log` выбирают `nsi.panel` и `eventlog`; это внутренние вкладки админской страницы, не старый `?view=`.

### 7.2 HTTP и браузерная проверка

Проверки выполняются на stage без включения следования за редиректами. Сессионные cookie не выводятся в логи и не сохраняются в репозитории.

| Сессия и URL | Ожидание |
|---|---|
| Аноним `GET /booking/` | 302 на настроенный локальный `login_page_url` с return URI |
| Аноним `GET /booking/admin/` | 302 на настроенный локальный `login_page_url` |
| R1 `GET /booking/` | 200, маркеры формы и списка |
| R1 `GET /booking/admin/` | 403, страница отказа без фатала и stack trace |
| R2 `GET /booking/admin/` | 200, `data-admin-board` |
| R2 `GET /booking/admin/?tab=nsi` | 200, `data-nsi-panel` |
| R2 `GET /booking/admin/?tab=log` | 200, `data-eventlog` |

Пример только для анонимного запроса:

```bash
curl -sS --max-redirs 0 -o /dev/null \
  -w 'HTTP=%{http_code} LOCATION=%{redirect_url}\n' \
  'https://<stage-host>/booking/'
```

В браузере дополнительно проверяются: либо `window.Vue.version` начинается с `2.`, либо доступны `BX.VueVendorV2`/`BX.VueVendor` и загрузка `ui.vue` через `BX.loadExt`. Vue 3 не должен выбираться. Матрица, список, доска, НСИ и журнал реально монтируются без ошибок консоли; в отображаемом DOM-тексте не остаются нераскрытые `{{...}}`. Проверять нужно rendered DOM, а не исходники JS-шаблонов, где такие строки присутствуют законно.

## 8. Внешний cron и доставка почты без `b_agent`

### 8.1 Канонический способ запуска

На En+ используются прямые CLI-пути внутри модуля. При обновлении модуля они остаются актуальными, дополнительное копирование в `local/cron` не требуется:

- `local/modules/enplus.booking/cron/drain_mail.php`;
- `local/modules/enplus.booking/cron/run_notifications.php`;
- `local/modules/enplus.booking/cron/run_overdue.php`.

Скрипты разрешены только под CLI, сами находят docroot по наличию `prolog_before.php`, подключают модуль и получают `CronRunner` через ServiceLocator. Они не задают `BX_CRONTAB`/`BX_CRONTAB_SUPPORT`, печатают JSON только после работы и возвращают ненулевой exit code при исключении. Пустой `catch` из чужих шаблонов En+ не используется.

`run_notifications` вызывает `NotificationAgent::run()` и дренаж почты. `run_overdue` вызывает `OverdueAgent::run()` (внутри также архивирование) и дренаж почты. `drain_mail` выполняет только дренаж. До 12:00:00 МСК `OverdueAgent` намеренно завершается без проверки просрочки.

### 8.2 Общая очередь `b_event`

`CronRunner` проверяет всю `b_event` с `SUCCESS_EXEC='N'` и вызывает `\CEvent::ExecuteEvents()`, а не только письма `ENPLUS_%`. Это осознанный разбор общей очереди Битрикса. Перед включением нужно по S5/S6:

1. Зафиксировать `pending_count`, `oldest_pending`, существующий механизм и периодичность дренажа.
2. Согласовать один владельческий процесс очереди с администратором, чтобы два планировщика не работали неконтролируемо одновременно.
3. Не удалять чужие записи, не менять их статусы SQL и не считать всю старую очередь письмами модуля.
4. После ручного запуска проверить как `ENPLUS_%`, так и общую динамику `SUCCESS_EXEC`, без чтения `C_FIELDS` и адресов.

Максимальная ёмкость одного запуска при непрерывно непустой очереди и штатной работе ядра:

```text
mail_cron_max_batches × main.mail_event_bulk писем
```

При дефолтах `40 × текущий mail_event_bulk`. Если остаток больше, нужны следующие тики либо согласованное увеличение лимита. `run_notifications` и `run_overdue` тоже имеют такой лимит на свой запуск. Если `mail_cron_max_batches <= 0`, код применяет fallback 40.

### 8.3 Расписание

Сначала уточняются `command -v php`, `command -v flock`, пользователь и поддержка `CRON_TZ` по S6. Каноническое расписание для cron с `CRON_TZ`:

```cron
CRON_TZ=Europe/Moscow
* * * * * cd /var/www/html && flock -n /tmp/enplus-booking-mail.lock php /var/www/html/local/modules/enplus.booking/cron/drain_mail.php
30 0 * * * cd /var/www/html && flock -n /tmp/enplus-booking-notifications.lock php /var/www/html/local/modules/enplus.booking/cron/run_notifications.php
5 12 * * * cd /var/www/html && flock -n /tmp/enplus-booking-overdue.lock php /var/www/html/local/modules/enplus.booking/cron/run_overdue.php
```

- `drain_mail` — каждую минуту, чтобы тестовые и бизнес-письма не ждали суточного запуска.
- `run_notifications` — ежедневно в 00:30 МСК.
- `run_overdue` — ежедневно в 12:05 МСК, строго после порога 12:00.

`flock -n` рекомендован для защиты от наложения запусков при наличии утилиты. Если планировщик не поддерживает `CRON_TZ`, его часовой пояс и время запусков должен подтвердить администратор; нельзя молча переносить расписание на UTC. До включения расписания каждая команда вручную запускается из-под пользователя планировщика на stage с разрешения администратора и должна завершиться с exit 0.

### 8.4 Наблюдаемость

Проверяются stdout/stderr и exit codes, отсутствие роста `b_agent`, уменьшение очереди в пределах ёмкости и фактическое получение тестового письма на `backup_email`. Полезные read-only запросы:

```sql
SELECT COUNT(*) AS pending_count, MIN(DATE_INSERT) AS oldest_pending
FROM b_event
WHERE SUCCESS_EXEC = 'N';

SELECT COUNT(*) AS booking_agents
FROM b_agent
WHERE MODULE_ID = 'enplus.booking';
```

При `use_cagent_scheduler='N'` второй запрос не должен показывать рост после создания/отмены брони и повторного `InstallAgents()`. Секреты и персональные адреса в cron-логи не добавляются.

## 9. Приёмка, откат и безопасность

### 9.1 Ручной QA на stage

- Войти через SSO под R1 и R2, повторно войти под R2 и убедиться, что группа и код `G<ID>` не сброшены.
- Вызвать R2-действие под R1: ожидаются HTTP 403 и новая строка `b_enplus_access_log` с соответствующим `ENDPOINT`.
- Создать и отменить бронь R1; выдать и закрыть бронь R2; проверить переходы, журнал и остатки.
- После операций выполнить SQL с `BAD_STOCK`; ожидается 0.
- Заполнить `backup_email`, поставить тестовое письмо через НСИ, выполнить `drain_mail`, проверить доставку и `SUCCESS_EXEC` без выгрузки `C_FIELDS`.
- Проверить публичные HTTP-статусы, Vue 2, AJAX и REST, старые маршруты и компоненты En+.
- Убедиться, что cron отрабатывает по МСК и не создаёт записи `b_agent` при `'N'`.

Статусы задач `126`, `127`, `129`, `139`, `145` и другие QA/Blocked-статусы снимаются только QA или пользователем после проверки на целевом контуре. Разработчик и агент не меняют их в `tasks/*` по этой инструкции.

### 9.2 Откат

1. Первым удалить/отключить три строки cron, чтобы остановить периодику и новые отправки.
2. Закрыть доступ к новым страницам и деактивировать модуль штатным способом, если на контуре есть деактивация без удаления данных.
3. Не запускать `DoUninstall()` для простого отключения: текущий `DoUninstall()` вызывает `UnInstallDB()` и удаляет таблицы.
4. Удаление таблиц через `uninstall.sql`/`UnInstallDB()` — отдельная необратимая операция с потерей броней, остатков и журналов. Она допускается только после свежего бэкапа и явного подтверждения администратора.
5. Изменение общего `local/routes/routes.php` откатывается точечным удалением только include модуля с последующей очисткой routing cache; чужие include и конфиги сохраняются.

SMTP, токены, пароли, cookie и лицензионные ключи не хранятся в коде или этой инструкции. Права всегда проверяются серверно, лимиты — через `Option`, а любые данные сотрудников и содержимое писем не включаются в отчёты внедрения.
