# API эндпоинты — модуль `enplus.booking`

**Транспорт:** `BX.ajax.runAction()` (Bitrix D7 AJAX)  
**Формат запроса:** POST, `Content-Type: application/x-www-form-urlencoded` или JSON  
**Формат ответа:** `{"status":"success"|"error", "data":{...}, "errors":[...]}`  
**Аутентификация:** OpenID-сессия Rusal SSO (модуль `bx.rusal.openid`). Сессия поддерживается через `PHPSESSID` + куку `{COOKIE_PREFIX}external_auth`. Токены доступа: `OLR_API_AT` (access), `OLR_API_RT` (refresh), `OLR_API_AT_EXP_ID`. API-контроллеры бронирования опираются на уже установленную OpenID-сессию — своей JWT-проверки не реализуют. `sessid` Битрикс передаётся в каждом BX.ajax-запросе для защиты от CSRF.  
**Базовый URL:** `/bitrix/services/main/ajax.php?action=enplus:{controller}.{action}`

**Серверная сторона (PHP 8.2):** контроллеры используют строгую типизацию — явные `return type` у action-методов, `readonly` для DTO-свойств, именованные аргументы при вызове сервисов. Стиль кода — PSR-12/PSR-1.  
**Клиентская сторона (Vue 2.6):** компоненты `booking.form`, `booking.my`, `admin.board`, `nsi.panel` вызывают эти эндпоинты через `BX.ajax.runAction()` или `axios`. Логика запросов инкапсулирована в методах компонента / Vuex-экшенах (если используется store).

---

## 1. Контроллер `booking` — Бронирование (R1)

### 1.1 Создание брони

```
POST /bitrix/services/main/ajax.php?action=enplus:booking.create
Права: R1, R2
```

**Параметры запроса:**

| Поле | Тип | Обязательно | Описание |
|------|-----|-------------|---------|
| `date_from` | string (Y-m-d) | да | Дата начала |
| `date_to` | string (Y-m-d) | да | Дата окончания |
| `card_qty` | int | да | Количество карт (1–6) |
| `owner_id` | int | нет | ID владельца (только R2; default = текущий user) |

**Ответ (success):**
```json
{
  "status": "success",
  "data": {
    "id": 42,
    "status": "new",
    "date_from": "2026-12-20",
    "date_to": "2026-12-21",
    "return_date": "2026-12-22",
    "card_qty": 4,
    "created_at": "2026-12-16T14:30:00+03:00"
  }
}
```

**Ошибки:**

| Код | Описание |
|-----|---------|
| `VALIDATION_V01` | Дедлайн 16:00 МСК для текущего дня |
| `VALIDATION_V02` | Первый/последний день — выходной |
| `VALIDATION_V03` | Недостаточно карт на одну из дат |
| `BOOKING_LIMIT_EXCEEDED` | Уже есть активная бронь |
| `DATE_OUT_OF_HORIZON` | Дата > T+7 |
| `INSUFFICIENT_CARDS` | Гонка при резервировании |

---

### 1.2 Список броней сотрудника

```
POST /bitrix/services/main/ajax.php?action=enplus:booking.myList
Права: R1, R2
```

**Ответ:**
```json
{
  "status": "success",
  "data": {
    "items": [
      {
        "id": 42,
        "status": "new",
        "status_title": "Новая",
        "date_from": "2026-12-20",
        "date_to": "2026-12-21",
        "return_date": "2026-12-22",
        "card_qty": 4,
        "can_cancel": true,
        "created_at": "2026-12-16T14:30:00+03:00"
      }
    ]
  }
}
```

---

### 1.3 Отмена брони сотрудником

```
POST /bitrix/services/main/ajax.php?action=enplus:booking.cancel
Права: R1 (только свои), R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `id` | int | ID брони |

**Ошибки:**

| Код | Описание |
|-----|---------|
| `WRONG_STATUS` | Статус ≠ 'new' |
| `ACCESS_DENIED` | Бронь принадлежит другому пользователю (R1) |

---

### 1.4 Расчёт срока возврата

```
POST /bitrix/services/main/ajax.php?action=enplus:booking.calcDeadline
Права: R1, R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `date_from` | string (Y-m-d) | Дата начала |
| `date_to` | string (Y-m-d) | Дата окончания |

**Ответ:**
```json
{"status": "success", "data": {"return_date": "2026-12-22"}}
```

---

### 1.5 Изменение параметров брони (Phase 2)

```
POST /bitrix/services/main/ajax.php?action=enplus:booking.update
Права: R1 (только свои), R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `id` | int | ID брони |
| `date_from` | string | Новая дата начала |
| `date_to` | string | Новая дата окончания |
| `card_qty` | int | Новое количество |

**Ошибки:** те же что у `booking.create` + `WRONG_STATUS` (только 'new')

---

## 2. Контроллер `availability` — Матрица доступности

### 2.1 Получение матрицы

```
POST /bitrix/services/main/ajax.php?action=enplus:availability.get
Права: R1, R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `qty` | int | Запрашиваемое количество карт |
| `date_from` | string (Y-m-d) | Начало диапазона (default: today) |

**Ответ:**
```json
{
  "status": "success",
  "data": {
    "dates": [
      {
        "date": "2026-12-17",
        "available": 8,
        "status": "available",
        "weekday": "Чт"
      },
      {
        "date": "2026-12-20",
        "available": 2,
        "status": "insufficient",
        "reason": "V03"
      },
      {
        "date": "2026-12-21",
        "available": 0,
        "status": "closed",
        "reason": "V04"
      }
    ],
    "return_date_preview": "2026-12-18"
  }
}
```

**Статусы дат:**

| Статус | Описание |
|--------|---------|
| `available` | Доступна, `available >= qty` |
| `insufficient` | Недостаточно карт (`available < qty`) |
| `closed` | Нерабочая дата (ClosedDate или выходной) |
| `blocked_v01` | Блокировка 16:00 МСК (только сегодня) |

---

## 3. Контроллер `admin` — Администрирование (R2)

### 3.1 Список заявок для рабочего места

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.list
Права: R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `status[]` | string[] | Фильтр по статусу (default: all) |

**Ответ:**
```json
{
  "status": "success",
  "data": {
    "new": [
      {
        "id": 42,
        "owner_name": "Тест Иванов",
        "owner_email": "testuser01@example.com",
        "initiator_name": "Тест Иванов",
        "date_from": "2026-12-20",
        "date_to": "2026-12-21",
        "return_date": "2026-12-22",
        "card_qty": 4,
        "is_sla_overdue": false,
        "created_at": "2026-12-16T14:30:00+03:00"
      }
    ],
    "issued": [...],
    "done": [...]
  }
}
```

---

### 3.2 Выдача карт

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.issue
Права: R2
```

| Поле | Тип | Описание |
|------|-----|---------|
| `id` | int | ID брони |

**Ошибки:** `WRONG_STATUS` (ожидается 'new'), `ACCESS_DENIED`

---

### 3.3 Приёмка возврата

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.close
Права: R2
```

| Поле | Тип | Описание |
|------|-----|---------|
| `id` | int | ID брони |

**Ошибки:** `WRONG_STATUS` (ожидается 'issued')

---

### 3.4 Отмена выдачи (Phase 2)

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.unissue
Права: R2
```

---

### 3.5 Отмена закрытия (Phase 3)

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.unclose
Права: R2
```

**Ошибки:** `WRONG_STATUS` (ожидается 'closed'), `OPERATION_NOT_ALLOWED` (для 'cancelled')

---

### 3.6 Восстановление из архива (Phase 2)

```
POST /bitrix/services/main/ajax.php?action=enplus:admin.restore
Права: R2
```

---

## 4. Контроллер `nsi` — Нормативно-справочная информация (R2)

### 4.1 Список остатков

```
POST /bitrix/services/main/ajax.php?action=enplus:nsi.stock.list
Права: R2
```

**Параметры:** `date_from`, `date_to` (Y-m-d)

---

### 4.2 Обновление остатка по дате

```
POST /bitrix/services/main/ajax.php?action=enplus:nsi.stock.update
Права: R2
```

| Поле | Тип | Описание |
|------|-----|---------|
| `date` | string (Y-m-d) | Дата |
| `total` | int | Новое значение «Всего» |

---

### 4.3 Добавление/удаление закрытой даты

```
POST /bitrix/services/main/ajax.php?action=enplus:nsi.closeddate.add
POST /bitrix/services/main/ajax.php?action=enplus:nsi.closeddate.delete
Права: R2
```

---

### 4.4 Настройки модуля

```
POST /bitrix/services/main/ajax.php?action=enplus:nsi.settings.get
POST /bitrix/services/main/ajax.php?action=enplus:nsi.settings.update
Права: R2
```

---

### 4.5 Импорт производственного календаря (Phase 2)

```
POST /bitrix/services/main/ajax.php?action=enplus:nsi.calendar.upload
Права: R2
Content-Type: multipart/form-data
```

| Поле | Тип | Описание |
|------|-----|---------|
| `file` | file | XML / JSON / iCal |
| `apply` | bool | `true` — применить; `false` — только превью |

---

## 5. Контроллер `auth` — Инициализация

### 5.1 Получение роли текущего пользователя

```
POST /bitrix/services/main/ajax.php?action=enplus:auth.role
Права: R1, R2
```

**Ответ:**
```json
{"status": "success", "data": {"role": "R2", "user_id": 123}}
```

---

## 6. Контроллер `eventlog` — Журнал событий (Phase 2)

```
GET /booking/api/v1/events
POST /bitrix/services/main/ajax.php?action=enplus:eventlog.list
Права: R2
```

**Параметры:**

| Поле | Тип | Описание |
|------|-----|---------|
| `operation` | string | `create`, `update`, `cancel`, `issue`, `close`, `unissue`, `unclose`, `archive`, `restore`, `stock_edit` |
| `entity_type` | string | `booking` / `stock` |
| `entity_id` | int | ID объекта, положительное число |
| `actor_id` | int | ID инициатора; `0` выбирает system |
| `date_from` | string | Дата `Y-m-d`, включительно с `00:00:00` МСК |
| `date_to` | string | Дата `Y-m-d`, включительно по `23:59:59` МСК |
| `page` | int | Страница, начиная с 1 (default: 1) |
| `limit` | int | Записей на страницу, 1–100 (default: 50) |

Сортировка: `TIMESTAMP DESC, ID DESC`. Ответ содержит `items`, `total`, `page`, `limit`. В каждом элементе возвращаются `id`, `timestamp` в ISO 8601 с `+03:00`, `operation`, `entity_type`, `entity_id`, `actor_id`, `actor_role` и декодированные JSON `old_data`, `new_data`; маскирование `[redacted]` сохраняется.

Некорректные фильтры, страница или лимит отклоняются. R1 получает HTTP 403 и запись AccessLog с `ENDPOINT=eventlog.list`.

OQ-3 (экспорт CSV/XLS) остаётся отдельным отложенным вопросом и не блокирует list; endpoint экспорта не реализован.

---

## 7. Маппинг ролей на группы Битрикс

| Роль | Группы Битрикс (ID) | Описание |
|------|---------------------|---------|
| R1 | 3, 4 | Основные сотрудники (доступ к бронированию) |
| R2 | 1 | Администраторы |
| — | 6, 9, 10 | Доступ к разделу `/meeting` (ближайший аналог бронирования) |
| — | 8 | Редакторы контента |

**Проверка прав:** `CSite::InGroup([...])` или `$USER->GetGroups()` / `\Bitrix\Main\Engine\CurrentUser`.

---

## 8. Регистрация роутов в `install/index.php`

```php
// Контроллеры регистрируются автоматически через namespace
// Bitrix находит контроллеры по паттерну:
// action="enplus:booking.create"
// → namespace \Beta\Enplus\Booking\Controller\BookingController
// → метод createAction()

// Пример настройки CSRF и прав (PHP 8.2):
class BookingController extends \Bitrix\Main\Engine\Controller
{
    public function configureActions(): array
    {
        return [
            'create' => [
                'prefilters' => [
                    new \Bitrix\Main\Engine\ActionFilter\Authentication(),
                    new \Bitrix\Main\Engine\ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    // PHP 8.2: явный return type, именованные аргументы
    public function createAction(
        string $date_from,
        string $date_to,
        int $card_qty,
        int $owner_id = 0,
    ): array {
        // ...
        return $this->bookingService->create(
            dateFrom: $date_from,
            dateTo: $date_to,
            cardQty: $card_qty,
            ownerId: $owner_id ?: $this->getCurrentUser()->getId(),
        );
    }
}
```

---

## 9. Варианты JSON-эндпоинтов

В проекте используются два подхода к реализации JSON API (оба подтверждены реальным кодом репозитория):

### Вариант А — `prolog_before.php` + ручной заголовок

Используется, например, в `ajax/firebase.php`:

```php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
// OpenID-сессия к этому моменту уже восстановлена

$APPLICATION->restartBuffer();
header('Content-Type: application/json');
echo json_encode($data);
die();
```

Подходит для простых обособленных скриптов.

### Вариант Б — `bx.router` + контроллер (предпочтительно)

Маршрут регистрируется через модуль `bx.router` (используется в проекте). Контроллер наследует `\Bitrix\Main\Engine\Controller` и работает через `BX.ajax.runAction`. Автозагрузка классов — через Composer (`/local/vendor/autoload.php`).

> **Рекомендация:** для новых эндпоинтов модуля `enplus.booking` использовать Вариант Б (`bx.router` + контроллер). Вариант А допустим для разовых вспомогательных скриптов.

---

## 10. Сводная таблица эндпоинтов

| Action | Права | Фаза |
|--------|-------|------|
| `booking.create` | R1, R2 | 1 |
| `booking.myList` | R1, R2 | 1 |
| `booking.cancel` | R1 (свои), R2 | 1 |
| `booking.calcDeadline` | R1, R2 | 1 |
| `booking.update` | R1 (свои), R2 | 2 |
| `availability.get` | R1, R2 | 1 |
| `admin.list` | R2 | 1 |
| `admin.issue` | R2 | 1 |
| `admin.close` | R2 | 1 |
| `admin.unissue` | R2 | 2 |
| `admin.unclose` | R2 | 3 |
| `admin.restore` | R2 | 2 |
| `nsi.stock.list` | R2 | 1 |
| `nsi.stock.update` | R2 | 1 |
| `nsi.closeddate.add` | R2 | 1 |
| `nsi.closeddate.delete` | R2 | 1 |
| `nsi.settings.update` | R2 | 1 |
| `nsi.calendar.upload` | R2 | 2 |
| `auth.role` | R1, R2 | 1 |
| `eventlog.list` | R2 | 2 |
