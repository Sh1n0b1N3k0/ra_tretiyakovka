# API модуля `enplus.booking`

Документ описывает API, реализованное в текущем коде модуля. Источники истины: контроллеры в `local/modules/enplus.booking/lib/controller/`, сервисы в `lib/service/`, маршруты `local/modules/enplus.booking/routes.php` и вызовы в `script.js` пяти компонентов.

## 1. Транспорт, аутентификация и права

### 1.1 Bitrix AJAX

Канонический URL всех действий контроллеров:

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.<ClassNameController>.<method>
```

Например, создание брони:

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.create
```

Рабочие Vue 2-компоненты используют `BX.ajax.runAction()`:

```javascript
BX.ajax.runAction('enplus:booking.BookingController.create', {
    data: {
        date_from: '2026-12-22',
        date_to: '2026-12-23',
        card_qty: 2
    }
});
```

Параметры передаются в `data` как form-urlencoded или JSON. Для загрузки календаря используется `multipart/form-data`. `BX.ajax` добавляет Bitrix `sessid`; при прямом `XMLHttpRequest` его нужно добавить в форму явно.

Успешный ответ имеет конверт:

```json
{
  "status": "success",
  "data": {}
}
```

Ошибка имеет конверт `status=error` и массив `errors`. Подробно — в §1.4. Пример:

```json
{
  "status": "error",
  "data": null,
  "errors": [
    {
      "message": "WRONG_STATUS",
      "code": "WRONG_STATUS",
      "customData": null
    }
  ]
}
```

### 1.2 Сессия и CSRF

Модуль использует уже установленную сессию Битрикса. На En+ её создаёт инфраструктура Rusal SSO `bx.rusal.openid` через `$USER->Authorize`; модуль сам не выполняет вход и не проверяет JWT. В инфраструктуре En+ используются `PHPSESSID`, `{COOKIE_PREFIX}external_auth` и служебные cookie `OLR_API_AT`, `OLR_API_RT`, `OLR_API_AT_EXP_ID`; эти cookie не являются отдельным API модуля.

Для действий с фильтром `Csrf` валидный `sessid` обязателен. Канонический транспорт компонентов — POST через `BX.ajax`, поэтому `sessid` передаётся в каждом таком запросе. Для REST применяется та же сессия; для изменяющих REST-запросов `sessid` обязателен, для читающих маршрутов фильтр `Csrf` не установлен.

`X-API-Key: Bearer ...`, `BX\Router\Middlewares\AuthJWT` и получение пользователя из JWT в модуле не реализованы. Если потребуется машинный доступ через `bx.jwt` En+, это отдельная интеграционная задача, а не существующий способ вызова перечисленных действий.

### 1.3 Роли и фильтры

- `BaseController::configureActions()` ставит собственный фильтр `Access` первым через `array_unshift`, затем идут объявленные `Authentication`, `HttpMethod` и, где требуется, `Csrf`.
- Права проверяются через `BookingAccessController::can()` и `BookingAccessPolicy`. Все авторизованные пользователи имеют R1; R2 получают администраторы Битрикса и члены групп из опции `access_r2_group_ids`.
- Владельческие действия дополнительно проверяют `OWNER_ID`/`USER_ID`; для операции над чужой бронью требуется соответствующее R2-право.
- Анонимный пользователь или R1 без нужного права получает HTTP 403 с `Access denied`. До выброса исключения создаётся запись в `b_enplus_access_log` с пользователем, endpoint, временем МСК, IP и User-Agent. Поэтому отказ `Access` не превращается в 401.
- Скрытие кнопок не заменяет серверную проверку. Роль для UI не запрашивается отдельным API: `UiAccessService::forUser()` формирует `{role, userId, permissions}`, а серверный код компонентов передаёт это в `$arResult['UI_ACCESS']`.

Действия `auth.role` и `AuthController` не существуют. Внутренний метод `BaseController::authorizeAction()` также не является HTTP-действием. Ниже перечислены все 25 публичных API-действий.

### 1.4 Ошибки

Исключения действий преобразует `BaseController::runProcessingException()` через `Controller\ErrorMapper`. Каждый элемент `errors[]`:

| Поле | Содержимое |
|------|-----------|
| `code` | Строковый машинный код, по нему клиент принимает решения |
| `message` | Текст для пользователя или технический текст исключения |
| `customData` | Детали ошибки или `null` |

Правила:

- **Валидация брони** (`create`, `update`): по одному элементу на **каждую** причину в порядке проверки — `INVALID_QTY`, `DATE_OUT_OF_HORIZON`, `VALIDATION_V01`, `VALIDATION_V02`, `VALIDATION_V03`. Детали причины в `customData`: `max_date` у `DATE_OUT_OF_HORIZON`, `dates` у V-02, `dates` и `shortages[] = {date, available, requested}` у V-03.
- **Гонка за остаток**: `INSUFFICIENT_CARDS`, `customData = {date, available, requested}`.
- **Отказ в доступе**: `ACCESS_DENIED`, HTTP 403, запись в `b_enplus_access_log`.
- **Неверный файл календаря**: `UNSUPPORTED_CALENDAR_FORMAT`, `message` — текст для пользователя.
- **Остальные исключения модуля** несут код в начале сообщения (`WRONG_STATUS`, `OPERATION_NOT_ALLOWED`, `BOOKING_LIMIT_EXCEEDED`, `BOOKING_NOT_FOUND: 15`): `code` — часть до двоеточия, `message` — полное сообщение, хвост после двоеточия — `customData.detail`.
- Исключения, не относящиеся к модулю, обрабатывает ядро штатно: `message` из исключения, числовой `code`.

HTTP-статус бизнес-ошибок — **200** с `status=error`, как принято в `BX.ajax`; 403 — только при отказе в доступе. REST-маршруты `booking/api/v1` возвращают тот же формат `errors[]`.

## 2. Сводная карта AJAX-действий

`POST+CSRF` означает канонический POST и обязательный `sessid`. Для чтения контроллер может дополнительно принимать GET; компоненты всё равно вызывают его через `BX.ajax.runAction()`.

| Контроллер и метод | Права | Разрешённые методы и CSRF |
|---|---|---|
| `BookingController.create` | R1; для другого владельца R2 | POST+CSRF |
| `BookingController.adminList` | R2 | GET, POST |
| `BookingController.cancel` | своя/созданная пользователем бронь R1, чужая R2 | POST+CSRF |
| `BookingController.update` | своя бронь R1, чужая R2 | POST, PUT+CSRF |
| `BookingController.myList` | R1, R2 | GET, POST+CSRF |
| `BookingController.calcDeadline` | R1, R2 | POST+CSRF |
| `BookingController.reset` | R1, R2 | POST+CSRF |
| `AvailabilityController.get` | R1, R2 | GET, POST |
| `AdminController.issue` | R2 | POST+CSRF |
| `AdminController.close` | R2 | POST+CSRF |
| `AdminController.unclose` | R2 | POST+CSRF |
| `AdminController.unissue` | R2 | POST+CSRF |
| `AdminController.restore` | R2 | POST+CSRF |
| `NsiController.stockList` | R2 | GET, POST |
| `NsiController.stockGet` | R2 | GET, POST |
| `NsiController.stockUpdate` | R2 | POST, PUT, DELETE+CSRF |
| `NsiController.closeddateAdd` | R2 | POST, PUT, DELETE+CSRF |
| `NsiController.closeddateDelete` | R2 | POST, PUT, DELETE+CSRF |
| `NsiController.settingsGet` | R2 | GET, POST |
| `NsiController.settingsUpdate` | R2 | POST, PUT, DELETE+CSRF |
| `NsiController.vkemailUpdate` | R2 | POST, PUT, DELETE+CSRF |
| `NsiController.testEmail` | R2 | POST+CSRF |
| `NsiController.calendarUpload` | R2 | POST+CSRF, multipart |
| `UserController.search` | R2 (`booking_create_for_other`) | GET, POST |
| `EventLogController.list` | R2 | GET, POST |

Во всех примерах ниже показан канонический POST. Несуществующие сокращения вида `enplus:booking.create`, `enplus:admin.list`, `enplus:nsi.stock.list` использовать нельзя.

## 3. `BookingController`

### 3.1 `create` — создание брони

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.create
```

| Параметр | Тип | Обязательность | Описание |
|---|---|---|---|
| `date_from` | string `Y-m-d` | да | Первый день диапазона |
| `date_to` | string `Y-m-d` | да | Последний день диапазона |
| `card_qty` | int | да | Количество карт, от 1 до `limit_max_cards` |
| `owner_id` | int | нет, default `0` | Владелец; `0` означает текущего пользователя. Другой владелец требует `booking_create_for_other` |

Успешный `data`:

```json
{
  "bookingId": 42,
  "status": "new",
  "returnDate": "2026-12-24",
  "reservedDates": ["2026-12-22", "2026-12-23"],
  "ownerId": 123,
  "initiatorId": 123,
  "warnings": []
}
```

`warnings` может содержать `V04_CLOSED_DATE_IN_RANGE` с `message` и `dates`; закрытая дата внутри диапазона предупреждает, но сама по себе не отклоняет создание. Основные ошибки: `INVALID_DATE_FROM`, `INVALID_DATE_TO`, `INVALID_DATE_RANGE`, `INVALID_QTY`, `DATE_OUT_OF_HORIZON`, `VALIDATION_V01`, `VALIDATION_V02`, `VALIDATION_V03`, `BOOKING_LIMIT_EXCEEDED`, `INSUFFICIENT_CARDS`, `VALID_USER_AND_OWNER_REQUIRED`.

### 3.2 `adminList` — доска администратора

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.adminList
```

Параметров и фильтра `status[]` нет. `data` содержит четыре ключа:

```json
{
  "new": [],
  "issued": [],
  "done": [],
  "server_time": "2026-12-21T12:00:00+03:00"
}
```

`new`, `issued` и `done` — массивы; в `done` входят статусы `closed` и `cancelled`. Каждый элемент содержит:

| Поле | Тип |
|---|---|
| `id`, `owner_id`, `initiator_id`, `card_qty` | int |
| `status` | string |
| `owner_name`, `owner_email`, `initiator_name`, `initiator_email` | string |
| `date_from`, `date_to`, `return_date` | string `Y-m-d` |
| `created_at`, `createdAt`, `updated_at`, `issued_at`, `returned_at` | ISO 8601 или null |
| `is_sla_overdue`, `is_overdue`, `isOverdue` | bool |

### 3.3 `cancel` — отмена брони

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.cancel
```

Обязательный `id` — положительный int. R1 может отменить бронь, если является её владельцем или инициатором; для чужой брони нужно R2-право `booking_cancel`. Допустим только статус `new`.

```json
{
  "bookingId": 42,
  "status": "cancelled"
}
```

Ошибки: `BOOKING_ID_REQUIRED`, `BOOKING_NOT_FOUND`, `WRONG_STATUS`, отказ доступа HTTP 403.

### 3.4 `update` — изменение брони

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.update
```

| Параметр | Тип | Обязательность |
|---|---|---|
| `id` | int | да |
| `date_from` | string `Y-m-d` | да |
| `date_to` | string `Y-m-d` | да |
| `card_qty` | int | да |

R1 изменяет только бронь, где является владельцем; иначе требуется `booking_update`. Допустим статус `new`. Успешный `data`:

```json
{
  "bookingId": 42,
  "status": "new",
  "dateFrom": "2026-12-22",
  "dateTo": "2026-12-23",
  "cardQty": 2,
  "returnDate": "2026-12-24",
  "reservedDates": ["2026-12-22", "2026-12-23"],
  "old": {
    "dateFrom": "2026-12-21",
    "dateTo": "2026-12-21",
    "cardQty": 1,
    "returnDate": "2026-12-22"
  },
  "warnings": []
}
```

Применяются ошибки создания, а также `BOOKING_ID_REQUIRED`, `BOOKING_NOT_FOUND`, `WRONG_STATUS` и ошибки конкурентного резервирования.

### 3.5 `myList` — активные брони текущего владельца

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.myList
```

Параметров нет. Возвращаются только собственные брони в статусах `new` и `issued`, отсортированные по `DATE_FROM ASC, ID ASC`:

```json
{
  "items": [
    {
      "id": 42,
      "status": "new",
      "status_title": "Новая",
      "date_from": "2026-12-22",
      "date_to": "2026-12-23",
      "return_date": "2026-12-24",
      "card_qty": 2,
      "can_cancel": true,
      "is_overdue": false,
      "created_at": "2026-12-21T12:00:00+03:00",
      "initiator_id": 123,
      "owner_id": 123
    }
  ],
  "server_time": "2026-12-21T12:00:00+03:00"
}
```

### 3.6 `calcDeadline` — расчёт даты возврата

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.calcDeadline
```

Оба параметра обязательны по сигнатуре: `date_from` и `date_to`, строки `Y-m-d`. Расчёт выполняется от `date_to`: выбирается следующий день, затем пропускаются выходные и закрытые даты.

```json
{
  "return_date": "2026-12-24"
}
```

Некорректная дата расчёта возвращает `INVALID_DATE_TO`.

### 3.7 `reset` — сброс серверного черновика формы

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.BookingController.reset
```

Необязательный `form_key` — string, default `''`. Удаляется элемент `$_SESSION['enplus.booking.draft'][userId][form_key]`.

```json
{
  "reset": true
}
```

## 4. `AvailabilityController`

### 4.1 `get` — матрица доступности

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.AvailabilityController.get
```

| Параметр | Тип | Обязательность | Описание |
|---|---|---|---|
| `qty` | int | да | От 1 до `limit_max_cards`; иначе `INVALID_QTY` |
| `date_from` | string `Y-m-d` или null | нет | Начало матрицы; пустое значение означает сегодня МСК. Ошибка — `INVALID_DATE_FROM` |

Матрица включает даты от `date_from` до `date_from + limit_horizon_days` включительно. `return_date_preview` рассчитывается от `date_from` либо от текущей даты.

```json
{
  "dates": [
    {
      "date": "2026-12-22",
      "available": 8,
      "weekday": "Вт",
      "status": "available"
    },
    {
      "date": "2026-12-26",
      "available": 0,
      "weekday": "Сб",
      "status": "closed",
      "reason": "V02"
    }
  ],
  "return_date_preview": "2026-12-23"
}
```

| `status` | Условие | `reason` |
|---|---|---|
| `available` | Остатка достаточно для `qty` | отсутствует |
| `insufficient` | `available < qty` | `V03` |
| `closed` | Выходной (`V02`) или закрытая дата (`V04`) | `V02`/`V04` |
| `blocked_v01` | Сегодня после настроенного часа дедлайна | `V01` |

## 5. `AdminController`

Все действия требуют R2, канонический POST, `sessid` и положительный int `id`. Каждое возвращает `bookingId` и новый `status`.

| Метод | AJAX action | Исходный статус | Ответ `status` |
|---|---|---|---|
| `issue` | `enplus:booking.AdminController.issue` | `new` | `issued` |
| `close` | `enplus:booking.AdminController.close` | `issued` | `closed` |
| `unclose` | `enplus:booking.AdminController.unclose` | `closed` | `issued` |
| `unissue` | `enplus:booking.AdminController.unissue` | `issued` | `new` |
| `restore` | `enplus:booking.AdminController.restore` | `archived` | `new` |

Пример URL выдачи:

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.AdminController.issue
```

Пример ответа:

```json
{
  "bookingId": 42,
  "status": "issued"
}
```

При неподходящем статусе возвращается `WRONG_STATUS`; `unclose` для `cancelled` возвращает `OPERATION_NOT_ALLOWED`. При гонке за остатки возможны `INSUFFICIENT_CARDS` и связанные ошибки транзакции.

## 6. `NsiController`

Все действия требуют R2: чтение — `nsi_view`, изменение и тестовое письмо — `nsi_edit`.

### 6.1 `stockList` и `stockGet`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.stockList
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.stockGet
```

`stockList` принимает необязательные `date_from`, `date_to` (`Y-m-d`) и возвращает `{items: [...]}` в порядке возрастания даты. Некорректный диапазон — `INVALID_DATE_RANGE`, некорректная дата — `INVALID_DATE`.

`stockGet` принимает обязательную `date` и возвращает один объект; отсутствие записи — `STOCK_NOT_FOUND`.

Объект остатка:

```json
{
  "id": 10,
  "date": "2026-12-22",
  "total": 10,
  "reserved": 2,
  "available": 8,
  "updated_at": "2026-12-21T12:00:00+03:00"
}
```

### 6.2 `stockUpdate`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.stockUpdate
```

Обязательные `date` (`Y-m-d`) и `total` (int 0–255). Создаёт отсутствующую запись либо обновляет существующую и возвращает объект остатка из п. 6.1. `AVAILABLE` пересчитывается как `TOTAL - RESERVED`.

Ошибки: `INVALID_DATE`, `INVALID_TOTAL`, `TOTAL_BELOW_RESERVED`, `STOCK_NOT_FOUND_AFTER_UPDATE`.

### 6.3 `closeddateAdd` и `closeddateDelete`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.closeddateAdd
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.closeddateDelete
```

Оба принимают обязательную `date` (`Y-m-d`). Добавление идемпотентно и возвращает:

```json
{
  "id": 7,
  "date": "2026-12-31",
  "source": "manual",
  "note": null
}
```

Удаление идемпотентно и возвращает только `{"date":"2026-12-31"}`. Ошибка формата — `INVALID_DATE`.

### 6.4 `settingsGet` и `settingsUpdate`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.settingsGet
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.settingsUpdate
```

`settingsGet` не принимает параметров. `settingsUpdate` принимает обязательный объект `settings` с одним или несколькими разрешёнными ключами. Ответ обоих действий — полный объект текущих настроек:

| Ключ | Тип |
|---|---|
| `limit_max_cards`, `limit_horizon_days`, `limit_active_bookings` | int |
| `limit_form_timeout`, `limit_deadline_hour`, `return_deadline_hour` | int |
| `issue_window_start`, `issue_window_end` | string `HH:MM` |
| `contact_name`, `contact_email`, `backup_email` | string |
| `issue_location`, `return_location` | string |
| `vk_emails` | JSON-строка с массивом email |
| `archive_days` | int |

Обновление сначала валидирует полный итоговый набор, затем записывает только переданные ключи через `Option::set`. Ошибки включают `EMPTY_LIMITS`, `UNKNOWN_LIMIT`, `LIMIT_NOT_CONFIGURED`, `INVALID_LIMIT`, `INVALID_ISSUE_WINDOW`, `INVALID_CONTACT_EMAIL`, `INVALID_BACKUP_EMAIL`, `INVALID_VK_EMAILS`.

### 6.5 `vkemailUpdate`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.vkemailUpdate
```

`emails` необязателен: принимается массив email, JSON-строка с массивом либо null/пустая строка для очистки. Адреса нормализуются в нижний регистр и дедуплицируются.

```json
{
  "emails": ["communications@example.com"],
  "vk_emails": "[\"communications@example.com\"]"
}
```

Некорректное значение — `INVALID_VK_EMAILS`.

### 6.6 `testEmail`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.testEmail
```

Параметров нет. Письмо `ENPLUS_TEST` ставится в очередь на сохранённый `backup_email`.

```json
{
  "email": "admin@example.com",
  "status": "queued",
  "message": "Тестовое письмо поставлено в очередь на admin@example.com"
}
```

Ошибки: `BACKUP_EMAIL_NOT_CONFIGURED`, `TEST_EMAIL_TRANSPORT_FAILED`.

### 6.7 `calendarUpload`

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.NsiController.calendarUpload
Content-Type: multipart/form-data
```

| Параметр | Тип | Обязательность | Описание |
|---|---|---|---|
| `file` | file | да | XML, JSON или iCal (`.ics`) |
| `apply` | bool | нет, default `false` | `false` — предпросмотр; `true` — добавить новые закрытые даты |

Ответ предпросмотра и применения:

```json
{
  "dates": ["2026-12-31"],
  "new_dates": ["2026-12-31"],
  "existing_dates": [],
  "found": 1,
  "total": 1,
  "new": 1,
  "existing": 0,
  "added": 0,
  "applied": false
}
```

При `apply=true` поле `added` содержит число добавленных записей, `applied=true`; уже существующие даты повторно не добавляются. Пустой, отсутствующий или неподдерживаемый файл отклоняется `UnsupportedCalendarFormatException`.

## 7. `UserController`

### 7.1 `search` — поиск сотрудника для брони

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.UserController.search
```

Требуется R2-право `booking_create_for_other`. Необязательный `q` — string, default `''`. Запрос короче двух символов возвращает пустой список. Поиск идёт по активным пользователям, их ФИО, email, login, компании и должности; возвращается не более 10 совпадений.

```json
{
  "items": [
    {
      "id": 123,
      "name": "Иван Иванов",
      "email": "ivan@example.com",
      "department": "Компания · Должность",
      "label": "Иван Иванов (ivan@example.com)"
    }
  ]
}
```

## 8. `EventLogController`

### 8.1 `list` — журнал событий

```text
POST /bitrix/services/main/ajax.php?action=enplus:booking.EventLogController.list
```

Требуется R2-право `eventlog_view`. Фильтры можно передать напрямую или в объекте `filters`; значения из `filters` имеют приоритет.

| Параметр | Тип | Описание |
|---|---|---|
| `operation` | string | `create`, `update`, `cancel`, `issue`, `close`, `unissue`, `unclose`, `archive`, `restore`, `stock_edit` |
| `entity_type` | string | `booking` или `stock` |
| `entity_id` | int | Положительный ID объекта |
| `actor_id` | int | Неотрицательный ID инициатора; `0` — system |
| `date_from` | string `Y-m-d` | С `00:00:00` МСК включительно |
| `date_to` | string `Y-m-d` | По `23:59:59` МСК включительно |
| `page` | int | Страница с 1, default 1 |
| `limit` | int | 1–100, default 50 |

Сортировка: `TIMESTAMP DESC, ID DESC`. Ответ:

```json
{
  "items": [
    {
      "id": 100,
      "timestamp": "2026-12-21T12:00:00+03:00",
      "operation": "create",
      "entity_type": "booking",
      "entity_id": 42,
      "actor_id": 123,
      "actor_role": "R1",
      "old_data": null,
      "new_data": {"STATUS": "new"}
    }
  ],
  "total": 1,
  "page": 1,
  "limit": 50
}
```

`old_data` и `new_data` — декодированные JSON-значения либо null. Чувствительные поля сохраняются с маской `[redacted]`. Ошибки фильтров: `INVALID_OPERATION`, `INVALID_ENTITY_TYPE`, `INVALID_ENTITY_ID`, `INVALID_ACTOR_ID`, `INVALID_DATE_FILTER`, `INVALID_DATE_RANGE`, `INVALID_PAGE`, `INVALID_LIMIT`. Экспорт CSV/XLS не реализован.

## 9. REST-маршруты `booking/api/v1`

Маршруты из `local/modules/enplus.booking/routes.php` вызывают те же контроллеры и возвращают тот же AJAX JSON-конверт. Path-параметры добавляются к параметрам запроса; JSON-тело декодируется. Транспорт требует сессию Битрикса; для POST/PUT с фильтром `Csrf` нужен `sessid`. JWT и `X-API-Key` не используются.

| Метод и путь | Действие | Имя маршрута |
|---|---|---|
| `GET /booking/api/v1/users/search` | `UserController.search` | `enplus.booking.user.search` |
| `POST /booking/api/v1/booking` | `BookingController.create` | `enplus.booking.booking.create` |
| `POST /booking/api/v1/booking/calc-deadline` | `BookingController.calcDeadline` | `enplus.booking.booking.calc-deadline` |
| `POST /booking/api/v1/booking/reset` | `BookingController.reset` | `enplus.booking.booking.reset` |
| `GET /booking/api/v1/booking/my` | `BookingController.myList` | `enplus.booking.booking.my` |
| `PUT /booking/api/v1/booking/{id}` | `BookingController.update` | `enplus.booking.booking.update` |
| `POST /booking/api/v1/booking/{id}/cancel` | `BookingController.cancel` | `enplus.booking.booking.cancel` |
| `POST /booking/api/v1/booking/{id}/issue` | `AdminController.issue` | `enplus.booking.booking.issue` |
| `POST /booking/api/v1/booking/{id}/close` | `AdminController.close` | `enplus.booking.booking.close` |
| `POST /booking/api/v1/booking/{id}/unclose` | `AdminController.unclose` | `enplus.booking.booking.unclose` |
| `POST /booking/api/v1/booking/{id}/unissue` | `AdminController.unissue` | `enplus.booking.booking.unissue` |
| `POST /booking/api/v1/booking/{id}/restore` | `AdminController.restore` | `enplus.booking.booking.restore` |
| `GET /booking/api/v1/availability` | `AvailabilityController.get` | `enplus.booking.availability.get` |
| `GET /booking/api/v1/events` | `EventLogController.list` | `enplus.booking.eventlog.list` |
| `GET /booking/api/v1/nsi/stock` | `NsiController.stockList` | `enplus.booking.nsi.stock.list` |
| `GET /booking/api/v1/nsi/stock/{date}` | `NsiController.stockGet` | `enplus.booking.nsi.stock.get` |
| `PUT /booking/api/v1/nsi/stock/{date}` | `NsiController.stockUpdate` | `enplus.booking.nsi.stock.update` |
| `GET /booking/api/v1/nsi/settings` | `NsiController.settingsGet` | `enplus.booking.nsi.settings.get` |
| `PUT /booking/api/v1/nsi/settings` | `NsiController.settingsUpdate` | `enplus.booking.nsi.settings.update` |

`{id}` должен соответствовать `\d+`, `{date}` — `\d{4}-\d{2}-\d{2}`. Для REST отсутствуют отдельные маршруты закрытых дат, списка email, тестового письма, импорта календаря и `adminList`: эти операции доступны через Bitrix AJAX.

## 10. Даты, статусы и целостность остатков

Даты без времени передаются как `Y-m-d`; дата и время — ISO 8601 со смещением МСК. Бизнес-статусы: `new`, `issued`, `closed`, `cancelled`, `overdue`, `archived`. В выдаче `AdminBoardService` просроченная выданная бронь сохраняет `status=issued`, а признак просрочки передаётся отдельно в `is_overdue`/`isOverdue`.

Операции создания, изменения, отмены, выдачи, возврата и обратных переходов выполняются транзакционно. После операций с резервированием должен сохраняться инвариант `AVAILABLE = TOTAL - RESERVED`; при конфликте остатков запрос завершается ошибкой, а не частичным успехом.
