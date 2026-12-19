# Дозапрос по окружению сайта En+ (уточнение после аудита №1)

**Назначение документа:** готовая самодостаточная задача (промпт) для агента, у которого есть доступ к репозиторию целевого сайта En+ и, при наличии штатного доступа, к read-only проверкам на его stage-контуре. Для передачи агенту можно отправить файл целиком или начиная с раздела `1. Зачем этот дозапрос и жёсткие правила`.

**Статус в очереди модуля:** не задача очереди `tasks/` модуля `enplus.booking`, а инструкция для внешнего read-only дозапроса по окружению En+; статусы `tasks/*.md` и `tasks/README.md` документ не меняет.

**Связь с предыдущими документами:** уточняет задачу `docs/agents/en-plus-audit-task.md` после анализа отчёта `docs/research/ENPLUS_BOOKING_AUDIT.md` (PR #77). В отчёте №1 часть пунктов относилась к чужому тексту ТЗ (`PromoCard`, `DomainMonitor`, `?view=` и др.), поэтому этот дозапрос строго ограничен окружением сайта En+ и требует verbatim-цитат источников.

## 1. Зачем этот дозапрос и жёсткие правила

Предыдущий аудит (`docs/research/ENPLUS_BOOKING_AUDIT.md` в `Sh1n0b1N3k0/ra_tretiyakovka`) дал полезные факты об En+ (SSO, группы, БД, отсутствие `b_agent`, роутер `bx.router`, `.dockerignore`), но содержал пункты, относящиеся к другому тексту ТЗ или несуществующим сущностям (`PromoCard`, `DomainMonitor`, `createExpiryAgent`, `expire.php`, `?view=`, `booking-admin.app.js`, `install_step` К1/К5, таблицы `b_mail_transport`, `b_mail_event`, `b_soc_messages`, `b_panel_menu`).

Теперь задача строго сужена:

1. **В сайте En+ НЕТ и не будет существующего модуля бронирования.** Модуль `enplus.booking` — новый, разрабатывается отдельно в репо `Sh1n0b1N3k0/ra_tretiyakovka` и будет установлен на En+ с нуля (5 собственных таблиц `b_enplus_*`, 5 компонентов `enplus:*`, собственный `ServiceLocator` в `local/modules/enplus.booking/.settings.php`). Не ищи модуль бронирования внутри En+ и не придумывай для него классы, методы, бандлы или таблицы. Все вопросы ниже — только про окружение и точки входа самого сайта En+.
2. **Только факты с verbatim-доказательствами.** Для каждого ответа давай: (а) короткий ответ фактом, (б) источник (`путь:строки` или выполненная read-only команда/SQL), (в) точную копию фрагмента кода/конфига/вывода (5–40 строк) с вырезанными секретами. Если нужного файла или доступа нет — пиши «нет доступа / файл не в репо» и давай готовую команду/SQL для человека, НЕ выдумывай содержимое и не пересказывай по памяти. Перед любым SQL к таблице с нестандартным именем проверяй её реальное существование через `SHOW TABLES LIKE ...` или `information_schema.TABLES`.
3. **Строго read-only:**
   - файлы в репо En+ не редактировать, ничего не создавать внутри рабочего дерева git (временные файлы — только в `/tmp` с последующим удалением);
   - НЕ делать коммиты, ветки, push и PR (даже черновые/на слияние). Итог верни прямо текстом в финальном ответе в Markdown. Не выкладывай чужие файлы «как есть» без ответов на вопросы ниже;
   - никаких изменений БД (`INSERT`, `UPDATE`, `DELETE`, `ALTER`, `DROP`, `CREATE`, `TRUNCATE`), установок модулей, миграций, запуска агентов и тестовой отправки почты;
   - не перезапускать и не останавливать контейнеры, PHP-FPM, nginx, MySQL, cron. Чтение логов и конфигов разрешено, перезапуск — нет.
4. **Секреты и персональные данные в отчёт не включать:**
   - пароли, хеши (`b_user.PASSWORD`, `CHECKWORD`), токены (`OLR_API_AT`/`OLR_API_RT`, OAuth `client_secret`), приватные ключи, `CRYPTO_KEY`, лицензионный ключ Битрикса, содержимое `.env` и `dbconn.php` в части паролей/DSN с паролем;
   - из `.settings.php`/`dbconn.php` при цитировании вырезай значения ключей, где в имени есть `pass`, `token`, `secret`, `key`, `auth` (ставь `"***"`);
   - из `b_option` не выгружай таблицу целиком — только точный белый список имён (дан ниже) либо `SELECT NAME` с последующим чтением `VALUE` только у явно не-секретных настроек;
   - не выгружай строки `b_user` с ФИО/email/логинами, `C_FIELDS` из `b_event` и построчные данные людей — только схему колонок и `COUNT` агрегаты.

Если в окружении разрешён исходящий HTTPS к GitHub — репозиторий модуля публичный (`https://github.com/Sh1n0b1N3k0/ra_tretiyakovka`, ветка `develop`, файл `local/modules/enplus.booking/routes.php`), но задача специально сформулирована так, чтобы **обойтись без него** (нужные параметры интерфейса модуля даны ниже текстом).

## 2. Минимальный контекст о нашем модуле (для чего нужны проверки ниже)

Наш модуль `enplus.booking` (namespace `Beta\Enplus\Booking\`):

- Ставится в `/local/modules/enplus.booking/`. Корневой класс установщика — стандартный `CModule` в `install/index.php` (не `install.php`). В `include.php` регистрирует карту классов через `\Bitrix\Main\Loader::registerAutoLoadClasses('enplus.booking', [...])` (пути к файлам lowercase: `'Beta\Enplus\Booking\Service\BookingService' => 'lib/service/bookingservice.php'` и т.д.). В `.settings.php` модуля есть секции `controllers.defaultNamespace = 'Beta\\Enplus\\Booking\\Controller'` и `services` (регистрация сервисов в `ServiceLocator` по FQCN-ключам).
- Фронт работает через стандартный Битрикс AJAX: `BX.ajax.runAction('enplus:booking.<ClassNameController>.<method>')` → URL `/bitrix/services/main/ajax.php?action=...` с сессией Битрикса и `sessid`.
- Опционально есть HTTP REST `local/modules/enplus.booking/routes.php`, написанный под ядровый `Bitrix\Main\Routing\RoutingConfigurator` в формате: начало файла — `use Bitrix\Main\Routing\RoutingConfigurator;` затем `$routes->prefix('booking/api/v1')->group(static function (RoutingConfigurator $routes): void { ... });`; внутри используются `$routes->get('booking/my', $closure)->name('enplus.booking.booking.my')`, `$routes->post(...)`, `$routes->put('booking/{id}', ...)` и т.п. (маршруты подключаются через штатный `routing.config` в `.settings.php` сайта или через `include_once` из `local/routes/`, где переменная `$routes` — `RoutingConfigurator`).
- Компоненты — 5 обычных `CBitrixComponent` в `local/components/enplus/<имя>/` (`booking.form`, `booking.my`, `admin.board`, `nsi.panel`, `eventlog`) с шаблоном `templates/.default`. На странице подключаются через стандартный `$APPLICATION->IncludeComponent('enplus:<имя>', '', [])`.
- Фронт компонентов написан на Vue 2.6. В `script.js` выбор конструктора: сначала `window.Vue`, иначе `BX.VueVendorV2` / `BX.VueVendor`, при отсутствии конструктора — `BX.loadExt('ui.vue')`. CSS подключается через `Asset::addCss`: `/local/templates/a-layout/style.css`, `/local/modules/enplus.booking/assets/domain-status.css`, `layout.css` компонента.
- Периодические задачи сейчас делаются через `CAgent` (`b_agent`): `NotificationAgent` (00:30 МСК, вызов `\Beta\Enplus\Booking\Agent\NotificationAgent::run()`) и `OverdueAgent` (12:00 МСК, вызов `\Beta\Enplus\Booking\Agent\OverdueAgent::run()`; внутри `OverdueAgent::run()` также вызывается `ArchiveAgent::run()`). Мы планируем добавить модульный CLI-скрипт, который в обход `b_agent` просто поднимает ядро и вызывает эти статические методы напрямую — под него нужен точный формат cron и бутстрапа En+.
- Почта отправляется через `\Bitrix\Main\Mail\Event::send([...])` с именами событий `ENPLUS_T01`, `ENPLUS_T02`, `ENPLUS_T03`, `ENPLUS_TEST` и `LID` (по умолчанию сайт `s1`, язык `ru`).

## 3. Вопросы к окружению En+ (Q1–Q11)

### Q1. Версия ядра и PHP, сигнатуры ядра под наши классы

Нужно точно узнать версию `main` и PHP на целевом контуре (stage — достаточно; целевое по ТЗ `26.800.0`), а также сигнатуры методов в этом ядре:

- `SM_VERSION` из `bitrix/modules/main/classes/general/version.php` (или `SM_VERSION_DATE` там же) и версию PHP.
- Если исходники ядра этой версии доступны в контейнере или на FS — приведи verbatim сигнатуры (строки объявлений методов с типами параметров и возвращаемых значений + `abstract`):
  - класс `Bitrix\Main\Access\User\UserModel` (`bitrix/modules/main/lib/access/user/usermodel.php` или найди путь через `find` по `bitrix/modules/main/lib/access`): абстрактные методы и все публичные методы с их сигнатурами, особенно `isAdmin()`, `getRoles()`, `getPermission()`;
  - конструктор `Bitrix\Main\Type\Date` (`bitrix/modules/main/lib/type/date.php`) — параметры `__construct`;
  - класс `Bitrix\Main\ORM\Fields\EnumField` — существует ли файл `bitrix/modules/main/lib/orm/fields/enumfield.php`, сигнатура `__construct` и какие поля/`values` ожидает;
  - `Bitrix\Main\Engine\ActionFilter\Base` (`bitrix/modules/main/lib/engine/actionfilter/base.php`) — объявление свойства `$action`, конструктор `__construct`.

Если исходников ядра в git нет, приложи в отчёт готовые команды для человека, которые можно выполнить в контейнере stage без побочных эффектов (через `grep`/`sed`/`ls` по файлам ядра и `php -v` — без запуска ядра и БД).

### Q2. Docroot, путь `/bitrix/` и доступность стандартного `ajax.php` и CSS по HTTP

В отчёте №1 сказано, что точка входа — `public/index.php` с `bx_router_start()`, но неясно, какой корень документов у nginx и доступен ли классический путь Битрикса `/bitrix/...`:

- Приведи `server { ... }` или активные `location` блоки из `packages/stage-docker/nginx.conf` и боевого nginx-шаблона, если он есть в репо (без SSL-сертификатов и внутренних секретов): директивы `root`, `alias`, `try_files`, именованные `location` (`@...`), все `location` с `\.` (dotfiles), `/local/`, `/bitrix/`, `.php`, а также симлинки в каталоге `public/` (вывод `ls -la public/` — только имена и цели симлинков).
- Ответь явно: указывает ли `root` в `public/`? Есть ли внутри этого `root` путь `bitrix/` (файл/папка или симлинк) и физически существует ли `<root>/bitrix/services/main/ajax.php`? Есть ли `<root>/bitrix/header.php`?
- Где в nginx запрос к URL `/bitrix/services/main/ajax.php?action=...` в конечном итоге попадает: напрямую в `location ~ \.php$` (PHP-FPM исполнит `ajax.php`) или перехватывается фронт-контроллером `public/index.php` / `bx_router_start()`? Приведи точные строки конфига, доказывающие маршрут этого URL.
- Если есть read-only сетевой доступ к HTTP stage (без авторизации и без токенов, только анонимные `GET`/`HEAD` — не отправляй POST): проверь `curl -sS -I` или `curl -sS -o /dev/null -w '%{http_code} %{content_type}\n'` для (a) `/bitrix/services/main/ajax.php` (без параметров — просто статус и тип контента, убедиться, что не 404 и не HTML-страница ошибки роутера; если вернулся JSON/PHP-ответ `ajax.php` — процитируй первые 300 символов), (b) любого реального CSS-файла в `/local/templates/a-layout/` (какой именно файл существует — возьми имя из репо). Если HTTP-доступа нет — дай готовые безопасные команды `curl` для человека (только `GET`/`HEAD` по URL, без кук и паролей).

### Q3. Тип роутера и точный механизм `local/routes/routes.php` (для REST модуля)

Нам нужно понять, куда и как подключать маршруты `/booking/api/v1/...` без поломки чужих маршрутов En+:

1. Приведи **verbatim** содержимое `local/routes/routes.php` целиком (если файл длиннее 80 строк — первые 60 строк, где список `include_once`, и конец файла).
2. Покажи, в какой функции/замыкании/файле этот `routes.php` исполняется и что представляет собой переменная, доступная внутри `include_once` чужого `routes.php`. Приведи определение функции `bx_router_start()` и место её вызова в `public/index.php` (verbatim `путь:строки`).
3. В пакете `bx.router` (найди путь `local/modules/bx.router` или vendor-путь через `composer.json`/`vendor` — укажи точный путь) приведи **класс роутера и его публичные методы для регистрации маршрутов**: точную сигнатуру метода `add` (или `get`/`post`/`put`/`any`), как передаются HTTP-методы, путь с параметрами (`{id}`), обработчик (closure, `[Class::class, 'method']` или строка класса) и как обработчик получает параметры пути и текущий `HttpRequest`. Приведи verbatim метод `add`/`map`/`dispatch` или тот метод, который формирует маршруты (15–40 строк с `путь:строки`).
4. Приведи verbatim один реальный пример `local/modules/<mod>/routes.php` из En+ (например `gmfy` или `dcm` — первые 40 строк, только объявление маршрутов) и скажи, какую переменную он использует (`$router`, `$routes`, другую) и откуда она взялась (импорт через `use`? глобальная переменная `$GLOBALS`? локальная переменная из скоупа `include`? сервис через контейнер?).
5. Проверь `.settings.php` сайта (в `local/.settings.php` или в конфиге окружения — не выводи секреты, только ключи верхнего уровня и блок `routing`): есть ли на En+ вообще активирован штатный механизм маршрутов Битрикса (`'routing' => ['value' => ['config' => [...]]]` и `/bitrix/routing_index.php`), или все маршруты идут только через `bx.router` (`bx_router_start()`) и `public/index.php`? Ответь прямо, какой механизм реально обрабатывает HTTP-запросы сайта.

### Q4. Автолоад `bx_include_autoload`, `Loader` Битрикса и пересечение namespace `Beta\Enplus`

В аудите №1 встречались модуль `local/modules/beta.enplus`, `local/composer.json` и вызов `bx_include_autoload(...)` в `public/index.php`. Наш модуль использует namespace `Beta\Enplus\Booking\...` (файлы lowercase в `lib/`, карта в `include.php` через `Loader::registerAutoLoadClasses`). Проверь, как реально загружаются классы на En+:

1. Найди определение функции `bx_include_autoload` (grep по `function bx_include_autoload`) и приведи её тело **verbatim** с `путь:строки`.
2. Приведи блок `autoload` из `local/composer.json` (verbatim) и есть ли в корне `composer.json` с другим `autoload`.
3. Посмотри `local/modules/beta.enplus/` (это существующий модуль En+): есть ли там `include.php`, `install/index.php` (или `install.php`), какой namespace у классов в его `lib/` (приведи 2–3 примера строк `namespace ...;` и путей файлов) и какой `namespace`/PSR-4 префикс зарегистрирован для него. Совпадает ли первый сегмент его namespace (`Beta\...`) с началом нашего `Beta\Enplus\Booking\...`? Если у `beta.enplus` namespace начинается с `Beta\Enplus\` — покажи, как его автолоадер превращает имя класса `Beta\Enplus\...` в путь файла и не перехватит ли он наши классы `Beta\Enplus\Booking\...` раньше карты Битрикса.
4. Проверь в ядре (если исходники ядра доступны в `bitrix/modules/main/lib/loader.php`) порядок поиска класса в `Loader::autoLoad`: сначала ли проверяется карта `registerAutoLoadClasses` (внутренняя карта `$classMap`/зарегистрированных классов — приведи verbatim метод `autoLoad` или нужные 15–25 строк его начала), и подключается ли `include.php` модуля внутри `includeModule` до завершения загрузки (приведи нужные строки из `includeModule`).

### Q5. Vue и CSS `a-layout` — проверка файлов на FS, а не только `b_module`

В аудите №1 было сказано, что в `b_module` нет `ui.vue`, и сделан вывод «`ui.vue` недоступен». В Битриксе `ui.vue` — это JS-расширение внутри модуля `ui` (`install/js/ui/vue/`), а модуль `ui` на En+ установлен. Нужна проверка по факту файлов и шаблона:

1. На FS (или готовой командой `ls` для человека в контейнере stage) проверь наличие путей в ядре: `<путь_ядра>/modules/ui/install/js/ui/vue/` — существует ли каталог, какие внутри файлы/подпапки (`ls` этого каталога и его подпапки `prod`/`dev` или `vue2`, первые 20 строк листинга). Существует ли там `vue.min.js` или bundle-файл `ui.vue*.min.js`?
2. Приведи verbatim строки 1–100 из `local/templates/a-layout/header.php` (или фрагмент, где подключаются стили и скрипты — с `путь:строки`), а также список CSS/JS ассетов, которые реально отдаются страницей. Существует ли физически файл `local/templates/a-layout/style.css` в репо (или собирается ли CI под другим именем — проверь скрипты сборки `package.json` в корне и в `local/templates/a-layout/`, секцию `scripts` verbatim)?
3. Проверь бандл `vue-components/vendors.js` (или исходники `vue-components`, из которых он собран — где лежит исходник настроек webpack для `a-layout`): выставляет ли он глобальный `window.Vue` (поиск `window.Vue`, `globalThis.Vue`, `global.Vue`, `exports.Vue` в `vendors.js` или в webpack-конфиге секции `output` / `externals` / `library` — приведи найденные строки verbatim с `путь:строки`), и какая версия Vue вшита в бандл (поиск строки вида `version:"2.` / `version:"3.` / `2.6.` в файле бандла — приведи найденные подстроки, не более 5 штук, без вывода всего минифицированного файла!). Ответь прямо: будет ли на странице шаблона `a-layout` определён `window.Vue` и какой версии, до того как выполнится наш `script.js`.

### Q6. Почта: как реально уходят письма на En+ и обрабатывается ли очередь `b_event`

Поскольку на En+ не используется `b_agent` (`0` агентов), критично понять, кто и как отправляет письма (в нашем модуле вызов `\Bitrix\Main\Mail\Event::send(...)` — проверь в ядре метод `Mail\Event::send` — приведи его 20–30 строк с `путь:строки`, чтобы мы знали точно: отправляет ли он сразу через `Transport` или ставит запись в `b_event`!):

1. Проверь реальные таблицы через `SHOW TABLES LIKE 'b_event%'` (или `information_schema.TABLES` — не придумывай имена `b_mail_*`). При наличии доступа к stage-БД выполни только безопасные запросы:
   - `SELECT * FROM b_event_type WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' LIMIT 50;`
   - Сначала `SHOW COLUMNS FROM b_event_message` — приведи реальный список колонок и выполни `SELECT` только существующих небольших полей (например `ID`, `ACTIVE`, `EVENT_NAME`, `EMAIL_FROM`, `SUBJECT` — если такие колонки есть по `SHOW COLUMNS`; тело `MESSAGE` целиком не выбирай) с условием `WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' LIMIT 50`;
   - `SELECT EVENT_NAME, COUNT(*) AS cnt FROM b_event WHERE EVENT_NAME LIKE 'ENPLUS_%' OR EVENT_NAME LIKE 'TRETYAKOVKA_%' GROUP BY EVENT_NAME;` (никакого `SELECT *` или `C_FIELDS` по `b_event`!). Если хочешь показать состояние очереди по статусам — сначала посмотри реальные колонки через `SHOW COLUMNS FROM b_event`, затем сделай `COUNT(*)` с `GROUP BY` по существующей неперсональной колонке статуса с `LIMIT 20`. Это покажет, стоит ли очередь `b_event` на En+ необработанной или она пустая/уходит.
2. Поищи по `local/cron/`, `local/php_interface/`, `local/modules/` (только кастомные модули En+, не ядро `bitrix/modules`) вызовы `CEvent::CheckEvents`, `CEvent::Send`, `Mail\Event::send`, `bxmail`, обработку таблицы `b_event` — есть ли свой скрипт в `local/cron/`, который разбирает почтовую очередь Битрикса?
3. Определи `custom_mail`: grep по всему репо `function custom_mail` (и `custom_mail(` в `dbconn.php`/`init.php`) — если функция найдена, приведи её тело verbatim с `путь:строки` (удали строки с паролями/токенами, если вдруг есть). Если не найдена — так и напиши «`custom_mail` в репо не определён». Приведи подтверждение `email_from` (`no-reply@enplusgroup.com`) и только безопасные опции `main` белым списком: `SELECT MODULE_ID, NAME, VALUE FROM b_option WHERE MODULE_ID = 'main' AND NAME IN ('email_from', 'server_name', 'site_name', 'agents_use_crontab');` (эти 4 имени безопасны, других опций `main` не выбирай).

### Q7. Соединения с БД (`connections` в `.settings.php`) — master/slave для `FOR UPDATE`

Наше резервирование выполняет транзакции и `SELECT ... FOR UPDATE` через `\Bitrix\Main\Application::getConnection()`. Нужно знать конфигурацию соединений:

- Найди фактические `.settings.php` сайта, доступные в репо или в контейнере stage (`local/.settings.php`, `.settings.php`, `bitrix/.settings.php` — проверь пути, не выводи `dbconn.php` с паролем). Приведи блок `connections` (и соседние ключи верхнего уровня массива `return [...]` — только список их имён) verbatim, заменив значения любых ключей, где есть `pass`, `password`, `token`, `secret`, `key`, на `"***"`.
- Если `.settings.php` читается из переменных окружения (env) в контейнере — не печатай все env (там пароли). Вместо этого дай и, если разрешено, выполни безопасный PHP-однострочник чтения только массива `connections` с маскированием паролей: `php -r '$f="<путь>/.settings.php"; if(!is_file($f)){echo "NO_FILE\n"; exit;} $s=include $f; $c=$s["connections"]["value"] ?? []; foreach($c as $k=>$v){ if(is_array($v)) unset($v["password"]); echo $k, ": ", json_encode(array_diff_key($v, ["password"=>1])), "\n"; }'` (подставь реальный путь к `.settings.php` и перед выполнением проверь, что из кода точно исключены `password`, `login` и другие секреты — выводи только `host` без логина, `database` и `className`, флаги master/slave). Отдельно проверь наличие отдельных `slave`-ключей или классов `MysqliSlave`/мастер-слейв конфигурации.
- Проверь в исходниках ядра (`bitrix/modules/main/lib/db/`), если они доступны: как используемый в En+ класс соединения обрабатывает `query`/`queryExecute` и методы `startTransaction()` при `SELECT ... FOR UPDATE` — есть ли отдельное соединение для чтения, которое может обслужить `query()` при активной транзакции? Приведи короткий ответ с `файл:строки` (или готовую команду для человека, если ядра в FS нет).

### Q8. Внешний cron En+ и шаблон CLI-скрипта `local/cron/**Cron.php`

Нам нужно написать cron-скрипт для `NotificationAgent::run()` и `OverdueAgent::run()` ровно по механизму En+:

1. Приведи verbatim первые 35 строк `local/cron/gmfy/SendEventCron.php` (или другого одного короткого `*Cron.php` из `local/cron/` — выбери простой скрипт без секретов, если внутри есть токены/ключи, замени их на `"***"`) с `путь:строки`.
2. Приведи 2–3 других примера заголовков/бутстрапа скриптов в `local/cron/` (только строки `define`, `require`, `require_once`, инициализации — без бизнес-логики), чтобы было видно единый ли шаблон подключения ядра в `local/cron/**Cron.php` (`B_PROLOG_INCLUDED`, `NOT_CHECK_PERMISSIONS`, `STOP_STATISTICS`, `require $_SERVER['DOCUMENT_ROOT']...` или относительный путь к `dbconnect.php`, вызов `requireLocalModules()` или `bx_include_autoload` — как именно они находят `DOCUMENT_ROOT` в CLI, где `$_SERVER['DOCUMENT_ROOT']` обычно пустой!).
3. **Как планировщик хоста вызывает эти скрипты:** найди в репо (и в `packages/`, `deploy/`, k8s/docker manifests, `.gitlab-ci.yml`, ansible-ролях, файлах crontab) строки crontab или конфиги планировщика, в которых упоминается `local/cron` или `Cron.php` (поиск grep по `local/cron`, `Cron.php`, `crontab`, `cron.d`). Приведи найденные строки расписания verbatim (без паролей/токенов в аргументах — замени на `"***"`). Ключевой вопрос: внешний cron перечисляет конкретные скрипты явно по списку путей (тогда мы добавим свои явные строки) или запускает их пачкой по маске/каталогу (тогда достаточно положить файл в нужный каталог)? И от какого пользователя и с каким `cd`/`DOCUMENT_ROOT` выполняются команды.

### Q9. Деплой rsync/Docker и `opcache` — проверка реальных команд, а не только `.dockerignore`

В аудите №1 упоминались `.dockerignore` и `rsync-include-modules.txt`, но не приведены сами команды `rsync` из CI. Нам надо точно знать, попадут ли файлы в stage/prod сборку:

1. Приведи verbatim содержимое `packages/stage-docker/rsync-include-modules.txt` (список имён модулей — секретов там нет) и есть ли рядом `rsync-exclude*` / `*.txt` списки исключений (названия и строки для `local/`).
2. Найди в `.gitlab-ci.yml` (и включённых `include:` yml-файлах в `.gitlab/`, `ci/`, `packages/`) и в скриптах `packages/` реальные команды `rsync` и/или `tar` и `docker build` для stage и prod. Приведи эти блоки verbatim с `файл:строки` (вырежи пароли/токены ssh/registry — замени на `"***"`): все флаги `--include`, `--exclude`, `--include-from`, `--exclude-from`, `--filter` и `COPY`/`ADD` из Dockerfile в `packages/`. Поясни: передаются ли модули через `git`/rsync на хост или через `docker build` контекст (тогда `.dockerignore` важен для Docker, а для rsync важны его собственные флаги `--exclude`/`--include`, а не `.dockerignore`).
3. Приведи verbatim строки из Dockerfile в `packages/` и конфигов PHP в `packages/`, относящиеся к `opcache` (`opcache.validate_timestamps`, `opcache.revalidate_freq`), `PHP_INI_SCAN_DIR`/`php.ini` (`date.timezone`, `session.name`, `sendmail_path`) и командам перезагрузки PHP-FPM/очистки `/bitrix/cache` при деплое (поиск `opcache`, `php-fpm`, `cache`, `clear` в CI и `Makefile` En+).

### Q10. Как на En+ реально открываются страницы с `enplus:*` компонентами

Чтобы понять, куда подключать наши 5 компонентов (нужны ли физические `.php` файлы с `header.php`/`footer.php` или страницы выводятся через `BX\Router` + шаблоны):

- В репо En+ уже есть компоненты в `local/components/enplus/` (упоминались `bank-card`, `buy-tariff`). Найди 2–3 реальных места в коде сайта, где эти компоненты (`enplus:bank-card`, `enplus:buy-tariff` или другие `enplus:*`) реально выводятся (`grep -rn "IncludeComponent"` по `local/`, `local/templates/`, `public/` с фильтром `enplus:`). Приведи verbatim по 15–25 строк вокруг каждого найденного `IncludeComponent('enplus:...')` с `путь:строки` (шапка страницы/шаблон, параметры вызова, какой шаблон компонента передан аргументами `IncludeComponent`).
- Покажи, какой URL приводит пользователя к этому коду: физический `.php` файл, правило `urlrewrite.php` или маршрут в `local/routes` / `BX\Router` (приведи строку маршрута/правила с `путь:строки`). Как при этом подключаются `bitrix/header.php` и `bitrix/footer.php` — напрямую в файле страницы или изнутри шаблона/обработчика роутера? Приведи фрагмент, показывающий обёртку страницы.

### Q11. Точная выгрузка несекретных частей конфигов для проверки на нашей стороне

Собери в одно приложение отчёта (с маскированием всех `pass`/`token`/`secret`/`key` значений на `"***"`) verbatim блоки, на которые ссылаются ответы выше, если они ещё не приведены полностью:

- `local/routes/routes.php` (полный список подключений модулей);
- блок `routing` из `.settings.php` сайта (если ключ есть);
- `autoload` из `local/composer.json` и `composer.json` модуля `beta.enplus` (если есть `composer.json` у модуля);
- `.dockerignore` целиком и `.gitignore` (или все строки, содержащие `local`, `settings`, `default`, `modules`, `components`, `bitrix`);
- `rsync-include-modules.txt` и строки `rsync`/`tar`/`docker build` из CI с `файл:строки`.

## 4. Формат финального ответа

Верни ответ **прямо в чате одним Markdown-документом** (ничего не коммить, ветки и PR не создавать, файлы в репо не изменять):

1. **Краткая сводка (до 12 строк):** фактическая версия `main` и PHP (или «не удалось получить — вот команда для человека»), какой роутер реально обрабатывает запросы (`Bitrix\Main\Routing` против `BX\Router`/`bx.router`), доступен ли `/bitrix/services/main/ajax.php`, как отправляется почта (сразу `Mail\Event::send` или очередь `b_event` и кто её обрабатывает), подтверждён ли внешний cron без `b_agent` и как в него встраиваются скрипты.
2. **Ответы Q1–Q11 по порядку.** По каждому пункту строго структура:
   - **Ответ (факты):** короткие пункты-факты, без общих рекомендаций по архитектуре модуля;
   - **Источник:** `путь:строки` или точная SQL/команда + где выполнено (`репо commit <hash>` / `FS или контейнер stage` / `БД stage`);
   - **Фрагмент (verbatim):** короткая точная цитата кода/конфига/вывода в блоке кода (5–40 строк; для бинарных/минифицированных файлов — только точные совпадающие подстроки, не весь файл). Если получено от человека — пометить «прислан вывод человека от ...» с датой;
   - **Если не получено:** что именно недоступно и готовая безопасная read-only команда/SQL в блоке кода, которую человек может выполнить и прислать вывод.
3. **Приложение:** все блоки конфигов из Q11 и готовый единый `.sql`/shell блок всех невыполненных проверок для человека (только read-only `SELECT` с `LIMIT`/агрегатами и проверкой существования таблиц через `SHOW TABLES`/`information_schema` перед запросом к ним, `SHOW COLUMNS`/`SHOW CREATE TABLE`, маскирование паролей — без паролей в строках подключения и без `SELECT *` по `b_user`, `b_event`, `b_option`).

Если какой-то вопрос не покрыт фактами — оставь его явно незакрытым с пометкой «НЕ ПОДТВЕРЖДЕНО» и готовой командой для проверки человеком, а не заполняй предположением.
