# Схема базы данных — модуль `enplus.booking`

**СУБД:** MySQL 8.0+ (InnoDB)  
**Charset:** utf8mb4  
**Платформа:** 1С-Битрикс 26.800.0, D7/ORM

> **MySQL-специфика DDL:** все таблицы используют `ENGINE=InnoDB`, идентификаторы в обратных кавычках (`` ` ``), типы столбцов MySQL (`TINYINT UNSIGNED`, `BIGINT UNSIGNED`, `ENUM`, `JSON`). `SELECT ... FOR UPDATE` — стандартный MySQL-синтаксис блокировки строк внутри `startTransaction()` / `commitTransaction()`; `NOWAIT`/`SKIP LOCKED` не используются.

---

## 1. Таблица `b_enplus_booking` — Брони

### DDL

```sql
CREATE TABLE b_enplus_booking (
    ID            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    USER_ID       INT UNSIGNED NOT NULL COMMENT 'Инициатор (кто создал)',
    OWNER_ID      INT UNSIGNED NOT NULL COMMENT 'Владелец (кому выдаётся); = USER_ID для самостоятельной брони',
    DATE_FROM     DATE         NOT NULL COMMENT 'Дата начала бронирования',
    DATE_TO       DATE         NOT NULL COMMENT 'Дата окончания бронирования',
    RETURN_DATE   DATE         NOT NULL COMMENT 'Расчётный срок возврата (C-01..C-03)',
    CARD_QTY      TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Количество карт (1..6)',
    STATUS        ENUM('new','issued','closed','cancelled','overdue','archived') NOT NULL DEFAULT 'new',
    ISSUED_AT     DATETIME     NULL     COMMENT 'Дата/время выдачи (МСК)',
    RETURNED_AT   DATETIME     NULL     COMMENT 'Дата/время возврата (МСК)',
    IS_OVERDUE    CHAR(1)      NOT NULL DEFAULT 'N' COMMENT 'Y — просрочена (BP-112)',
    NOTIF_T01_DATE DATE        NULL     COMMENT 'Дата последней отправки T-01',
    NOTIF_T02_DATE DATE        NULL     COMMENT 'Дата последней отправки T-02',
    NOTIF_T03_DATE DATE        NULL     COMMENT 'Дата последней отправки T-03',
    NOTIF_T03_SCHEDULED_DATE DATE NULL  COMMENT 'Назначенная дата уведомления T-03',
    CREATED_AT    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UPDATED_AT    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    INDEX idx_user     (USER_ID),
    INDEX idx_owner    (OWNER_ID),
    INDEX idx_status   (STATUS),
    INDEX idx_dates    (DATE_FROM, DATE_TO),
    INDEX idx_return   (RETURN_DATE, STATUS),
    INDEX idx_overdue  (IS_OVERDUE, STATUS),
    CONSTRAINT fk_booking_user  FOREIGN KEY (USER_ID)  REFERENCES b_user(ID) ON DELETE RESTRICT,
    CONSTRAINT fk_booking_owner FOREIGN KEY (OWNER_ID) REFERENCES b_user(ID) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Брони промо-карт (enplus.booking)';
```

### ORM-класс D7

```php
namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\{IntegerField, StringField, DateField, DatetimeField, EnumerationField, BooleanField};

class BookingTable extends DataManager
{
    public static function getTableName(): string { return 'b_enplus_booking'; }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new IntegerField('USER_ID',  ['required' => true]),
            new IntegerField('OWNER_ID', ['required' => true]),
            new DateField('DATE_FROM',   ['required' => true]),
            new DateField('DATE_TO',     ['required' => true]),
            new DateField('RETURN_DATE', ['required' => true]),
            new IntegerField('CARD_QTY', ['default_value' => 1]),
            new EnumerationField('STATUS', [
                'values' => [
                    ['ID' => 'new',       'VALUE' => 'Новая'],
                    ['ID' => 'issued',    'VALUE' => 'Выдано'],
                    ['ID' => 'closed',    'VALUE' => 'Закрыта'],
                    ['ID' => 'cancelled', 'VALUE' => 'Отменена'],
                    ['ID' => 'overdue',   'VALUE' => 'Просрочена'],
                    ['ID' => 'archived',  'VALUE' => 'Архив'],
                ],
                'default_value' => 'new',
            ]),
            new DatetimeField('ISSUED_AT'),
            new DatetimeField('RETURNED_AT'),
            new BooleanField('IS_OVERDUE', ['values' => ['N', 'Y'], 'default_value' => 'N']),
            new DateField('NOTIF_T01_DATE'),
            new DateField('NOTIF_T02_DATE'),
            new DateField('NOTIF_T03_DATE'),
            new DateField('NOTIF_T03_SCHEDULED_DATE'),
            new DatetimeField('CREATED_AT'),
            new DatetimeField('UPDATED_AT'),
        ];
    }
}
```

---

## 2. Таблица `b_enplus_card_stock` — Остатки карт

### DDL

```sql
CREATE TABLE b_enplus_card_stock (
    ID         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    STOCK_DATE DATE         NOT NULL COMMENT 'Дата (каждая дата = отдельная строка)',
    TOTAL      TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Всего карт',
    RESERVED   TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Зарезервировано активными бронями',
    AVAILABLE  TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Доступно = TOTAL − RESERVED',
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_date (STOCK_DATE),
    INDEX idx_avail (STOCK_DATE, AVAILABLE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Остатки промо-карт по датам (enplus.booking)';
```

**Инвариант (всегда верно):** `AVAILABLE = TOTAL − RESERVED`  
**Контроль:** метод `BookingService::recalcStock()` вызывается в каждой транзакции.

### ORM-класс D7

```php
class CardStockTable extends DataManager
{
    public static function getTableName(): string { return 'b_enplus_card_stock'; }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID',        ['primary' => true, 'autocomplete' => true]),
            new DateField('STOCK_DATE',   ['required' => true]),
            new IntegerField('TOTAL',     ['default_value' => 0]),
            new IntegerField('RESERVED',  ['default_value' => 0]),
            new IntegerField('AVAILABLE', ['default_value' => 0]),
            new DatetimeField('UPDATED_AT'),
        ];
    }
}
```

---

## 3. Таблица `b_enplus_closed_date` — Нерабочие/закрытые даты

### DDL

```sql
CREATE TABLE b_enplus_closed_date (
    ID          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    CLOSED_DATE DATE         NOT NULL COMMENT 'Нерабочая дата (праздник, санитарный день)',
    SOURCE      ENUM('manual','import') NOT NULL DEFAULT 'manual' COMMENT 'Источник: вручную или импорт',
    NOTE        VARCHAR(255) NULL COMMENT 'Комментарий администратора',
    CREATED_AT  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_closed_date (CLOSED_DATE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Закрытые даты (enplus.booking)';
```

### ORM-класс D7

```php
class ClosedDateTable extends DataManager
{
    public static function getTableName(): string { return 'b_enplus_closed_date'; }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new DateField('CLOSED_DATE', ['required' => true]),
            new EnumerationField('SOURCE', [
                'values' => [['ID' => 'manual', 'VALUE' => 'Вручную'], ['ID' => 'import', 'VALUE' => 'Импорт']],
                'default_value' => 'manual',
            ]),
            new StringField('NOTE', ['size' => 255]),
            new DatetimeField('CREATED_AT'),
        ];
    }
}
```

---

## 4. Таблица `b_enplus_event_log` — Журнал событий (Phase 2)

### DDL

```sql
CREATE TABLE b_enplus_event_log (
    ID          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    TIMESTAMP   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Время МСК',
    ACTOR_ID    INT UNSIGNED    NOT NULL COMMENT 'ID инициатора; 0 для system',
    ACTOR_ROLE  ENUM('R1','R2','system') NOT NULL,
    ENTITY_TYPE ENUM('booking','stock') NOT NULL,
    ENTITY_ID   INT UNSIGNED    NOT NULL,
    OPERATION   VARCHAR(32)     NOT NULL COMMENT 'create|update|cancel|issue|close|unissue|unclose|archive|restore|stock_edit',
    OLD_DATA    JSON            NULL COMMENT 'Состояние до операции',
    NEW_DATA    JSON            NULL COMMENT 'Состояние после операции',
    PRIMARY KEY (ID),
    INDEX idx_entity  (ENTITY_TYPE, ENTITY_ID),
    INDEX idx_actor   (ACTOR_ID),
    INDEX idx_time    (TIMESTAMP),
    INDEX idx_op      (OPERATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Журнал аудита операций insert-only (enplus.booking)';
```

**Ограничение:** INSERT ONLY — методы `update()` и `delete()` переопределены и бросают `Exception('Read-only table')`.

### ORM-класс D7

```php
class EventLogTable extends DataManager
{
    public static function getTableName(): string { return 'b_enplus_event_log'; }

    public static function update(mixed $primary, array $fields): \Bitrix\Main\ORM\Data\UpdateResult
    {
        throw new \Exception('Read-only table');
    }

    public static function delete(mixed $primary): \Bitrix\Main\ORM\Data\DeleteResult
    {
        throw new \Exception('Read-only table');
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID',          ['primary' => true, 'autocomplete' => true]),
            new DatetimeField('TIMESTAMP',  ['required' => true]),
            new IntegerField('ACTOR_ID',    ['required' => true]),
            new EnumerationField('ACTOR_ROLE', ['values' => ['R1', 'R2', 'system'], 'required' => true]),
            new EnumerationField('ENTITY_TYPE', ['values' => ['booking', 'stock'], 'required' => true]),
            new IntegerField('ENTITY_ID',   ['required' => true]),
            new StringField('OPERATION',    ['required' => true, 'size' => 32]),
            new TextField('OLD_DATA'),
            new TextField('NEW_DATA'),
        ];
    }
}
```

`EventLogService` получается через ServiceLocator и вызывается внутри транзакции операции. Секретные поля JSON рекурсивно маскируются. Чтение журнала будет использовать существующее R2-only право `eventlog_view`; viewer и фильтры реализуются в tasks 137/138.

---

## 5. Настройки модуля (не таблица — `b_option`)

Параметры хранятся через `\Bitrix\Main\Config\Option` (MODULE_ID = `enplus.booking`):

| Ключ | Тип | Значение по умолчанию | Описание |
|------|-----|-----------------------|---------|
| `limit_max_cards` | int | 6 | L-01: максимум карт в брони |
| `limit_horizon_days` | int | 7 | L-02: горизонт T+N |
| `limit_active_bookings` | int | 1 | L-03: одна активная бронь |
| `limit_form_timeout` | int | 1800 | L-04: таймаут формы (сек) |
| `limit_deadline_hour` | int | 16 | L-05: дедлайн бронирования сегодня |
| `issue_window_start` | string | `14:00` | L-06: начало окна выдачи |
| `issue_window_end` | string | `18:00` | L-06: конец окна выдачи |
| `return_deadline_hour` | int | 12 | L-07: дедлайн возврата |
| `backup_email` | string | — | Резервный email администратора |
| `vk_emails` | JSON | `[]` | Email-адреса группы ВК |
| `archive_days` | int | 7 | Дней до архивирования невостребованной брони (Phase 2) |

---

## 6. Диаграмма связей (ER)

```
b_user (Bitrix)
  │ 1
  │ ──── USER_ID ──────────────┐
  │ ──── OWNER_ID ─────────────┤
                               ▼
                    b_enplus_booking
                         │
                         │ (DATE_FROM..DATE_TO ↔ STOCK_DATE)
                         ▼
                 b_enplus_card_stock
                         │
                         │ (STOCK_DATE ↔ CLOSED_DATE)
                         ▼
                 b_enplus_closed_date

b_enplus_event_log
  ← ENTITY_ID → b_enplus_booking (ENTITY_TYPE='booking')
  ← ENTITY_ID → b_enplus_card_stock (ENTITY_TYPE='stock')
  ← ACTOR_ID  → b_user
```
