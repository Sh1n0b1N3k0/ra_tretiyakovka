# Бизнес-логика — модуль `enplus.booking`

**Источник требований:** BP-101..BP-119, US-0101..US-0122 (ТЗ v2.3)  
**Платформа:** 1С-Битрикс 26.800.0, D7/ORM  
**PHP:** 8.2 — использовать `enum`, `readonly`, именованные аргументы; стиль — PSR-12/PSR-1

---

## 0. PHP 8.2 enum для статусов брони

Вместо строковых констант статусы описываются backed enum:

```php
// lib/enum/bookingstatus.php
namespace Beta\Enplus\Booking\Enum;

enum BookingStatus: string
{
    case New       = 'new';
    case Issued    = 'issued';
    case Closed    = 'closed';
    case Cancelled = 'cancelled';
    case Overdue   = 'overdue';
    case Archived  = 'archived';

    public function label(): string
    {
        return match($this) {
            self::New       => 'Новая',
            self::Issued    => 'Выдано',
            self::Closed    => 'Закрыта',
            self::Cancelled => 'Отменена',
            self::Overdue   => 'Просрочена',
            self::Archived  => 'Архив',
        };
    }

    /** Статусы, при которых бронь считается «активной» (занимает карты) */
    public function isActive(): bool
    {
        return match($this) {
            self::New, self::Issued => true,
            default                 => false,
        };
    }
}
```

Использование в сервисах и контроллерах:

```php
// вместо: if ($booking['STATUS'] === 'new')
if (BookingStatus::from($booking['STATUS']) === BookingStatus::New) { ... }

// переход статуса
BookingTable::update($id, ['STATUS' => BookingStatus::Issued->value]);
```

> `EnumerationField` ORM-модели остаётся как есть (строковые значения в БД); enum используется только в PHP-слое.

---

## 1. Жизненный цикл брони (State Machine)

```
                 ┌───────────────┐
     Создание    │               │
  ──────────────►│     НОВАЯ     │
  R1/R2 (BP-103) │   (new)       │
                 └──┬──────┬─────┘
                    │      │
         Отмена R1  │      │ Выдача R2 (BP-108)
         BP-107     │      │ 14:00–18:00
                    ▼      ▼
            ┌──────────┐  ┌──────────────┐
            │ОТМЕНЕНА  │  │   ВЫДАНО     │
            │(cancelled│  │  (issued)    │
            └──────────┘  └──┬────┬──────┘
                             │    │
        Отмена выдачи R2 (Phase2) │ Приёмка
        BP-109 ──────────────┘    │ возврата R2
        (back to new)             │ BP-110
                                  ▼
                          ┌──────────────┐
                          │   ЗАКРЫТА    │
                          │  (closed)    │
                          └──────────────┘
                              ▲
              Отмена закрытия R2 (Phase 3, BP-111)
              (back to issued)

ВЫДАНО ──► ПРОСРОЧЕНА (is_overdue=Y, агент BP-112, ≥12:00 МСК)
НОВАЯ  ──► АРХИВ (агент BP-118, Phase 2, через 7 дней после истечения DATE_FROM)
```

### Разрешённые переходы

| Из | В | Кто | BP |
|----|---|-----|----|
| new | issued | R2 | BP-108 |
| new | cancelled | R1, R2 | BP-107 |
| issued | closed | R2 | BP-110 |
| issued | new | R2 (Phase 2) | BP-109 |
| closed | issued | R2 (Phase 3) | BP-111 |
| new | archived | Система (Phase 2) | BP-118 |
| archived | new | R2 (Phase 2) | BP-118 |

---

## 2. Алгоритм атомарного захвата карт (BP-106, C-08)

**Задача:** предотвратить одновременное резервирование одних и тех же карт несколькими пользователями.

### Псевдокод

```php
// ReservationService::reserve(int $bookingId, array $dates, int $qty): void
public function reserve(int $bookingId, array $dates, int $qty): void
{
    $con = \Bitrix\Main\Application::getConnection();
    $con->startTransaction();

    try {
        // 1. Блокируем строки на всё время транзакции
        $placeholders = implode(',', array_fill(0, count($dates), '?'));
        $rows = $con->query(
            "SELECT ID, STOCK_DATE, AVAILABLE, RESERVED, TOTAL
             FROM b_enplus_card_stock
             WHERE STOCK_DATE IN ({$placeholders})
             FOR UPDATE",
            $dates
        );

        // 2. Проверяем достаточность для каждой даты
        while ($row = $rows->fetch()) {
            if ((int)$row['AVAILABLE'] < $qty) {
                $con->rollbackTransaction();
                throw new InsufficientCardsException(
                    "Not enough cards on {$row['STOCK_DATE']}: available={$row['AVAILABLE']}, requested={$qty}"
                );
            }
        }

        // 3. Атомарно уменьшаем AVAILABLE и увеличиваем RESERVED
        foreach ($dates as $date) {
            $con->query(
                "UPDATE b_enplus_card_stock
                 SET AVAILABLE = AVAILABLE - ?,
                     RESERVED  = RESERVED  + ?
                 WHERE STOCK_DATE = ?",
                [$qty, $qty, $date]
            );
        }

        // 4. Привязываем резерв к брони (денормализованный список дат)
        // Booking.RESERVED_DATES = json_encode($dates)

        $con->commitTransaction();

    } catch (\Exception $e) {
        $con->rollbackTransaction();
        throw $e;
    }
}
```

### Освобождение резерва

```php
// ReservationService::release(int $bookingId): void
// Вызывается при: cancel(), close(), unissue() (только qty, не close)
public function release(int $bookingId): void
{
    $booking = BookingTable::getById($bookingId)->fetch();
    $dates = json_decode($booking['RESERVED_DATES'], true);
    $qty   = (int)$booking['CARD_QTY'];

    $con = \Bitrix\Main\Application::getConnection();
    $con->startTransaction();
    foreach ($dates as $date) {
        $con->query(
            "UPDATE b_enplus_card_stock
             SET AVAILABLE = AVAILABLE + ?,
                 RESERVED  = RESERVED  - ?
             WHERE STOCK_DATE = ?",
            [$qty, $qty, $date]
        );
    }
    $con->commitTransaction();
}
```

---

## 3. Расчёт матрицы доступности дат (BP-102, C-06, C-07)

### Алгоритм

```php
// AvailabilityService::getMatrix(int $qty, ?DateTime $dateFrom = null): array
public function getMatrix(int $qty, ?\DateTime $dateFrom = null): array
{
    date_default_timezone_set('Europe/Moscow');
    $today    = new \DateTime('today');
    $dateFrom = $dateFrom ?? $today;
    $horizon  = (int)\Bitrix\Main\Config\Option::get('enplus.booking', 'limit_horizon_days', 7);
    $dateTo   = (clone $dateFrom)->modify("+{$horizon} days");

    // Загружаем остатки и закрытые даты
    $stocks      = CardStockTable::getByDateRange($dateFrom, $dateTo);     // indexed by date string
    $closedDates = ClosedDateTable::getByDateRange($dateFrom, $dateTo);    // Set<date string>

    $result = [];
    $current = clone $dateFrom;

    while ($current <= $dateTo) {
        $dateStr = $current->format('Y-m-d');
        $entry   = ['date' => $dateStr, 'weekday' => $this->weekday($current)];

        // V-02: выходной день на границе
        if ($this->isWeekend($current)) {
            $entry['status'] = 'closed';
            $entry['reason'] = 'V02';

        // V-04: закрытая дата (нерабочий день музея)
        } elseif (isset($closedDates[$dateStr])) {
            $entry['status'] = 'closed';
            $entry['reason'] = 'V04';

        // V-01: дедлайн 16:00 для сегодня
        } elseif ($current == $today && (int)date('H') >= 16) {
            $entry['status'] = 'blocked_v01';
            $entry['reason'] = 'V01';

        } else {
            $available = $stocks[$dateStr]['AVAILABLE'] ?? 0;
            $entry['available'] = $available;

            // V-03: недостаточно карт
            if ($available < $qty) {
                $entry['status'] = 'insufficient';
                $entry['reason'] = 'V03';
            } else {
                $entry['status'] = 'available';
            }
        }

        $result[] = $entry;
        $current->modify('+1 day');
    }

    return $result;
}
```

### Отображение в форме бронирования (task-146)

Сервер отдаёт только даты горизонта `date_from … date_from + limit_horizon_days` (8 дат при `limit_horizon_days=7`). Форма `booking.form` раскладывает их в месячную сетку (прототип v2.18, `monthGrid`):

- сетка 7 колонок `Пн…Вс`, пустые ячейки до первого числа и до конца последней недели;
- даты месяца вне матрицы — клиентские заглушки: `past` (раньше сегодня МСК) и `horizon` (позже `maxDate`); они не выбираются и в API не передаются;
- навигация `‹ ›` только по месяцам, которые содержат даты горизонта;
- подпись ячейки: `available`/`insufficient` — «Осталось карт: N», `closed` — «закрыто», `blocked_v01` — «недоступно», `horizon` — «горизонт»;
- понедельник отмечен значком `!`, а перед кнопкой «Забронировать» — надпись «Обратите внимание! Третьяковская галерея не работает по понедельникам.» (ответ заказчика №2 от 04.12.2026);
- поля дат справа от календаря принимают ручной ввод `ДД.ММ.ГГГГ`; ввод позже `maxDate` даёт «Дата окончания превышает горизонт. Бронирование не далее N календарных дней от сегодня (до дд.мм.гггг)» и блокирует кнопку (US-0101 AC-4). Это ранняя клиентская подсказка: серверная валидация §5 остаётся источником истины.

---

## 4. Расчёт срока возврата (BP-105, C-01..C-03)

**Правило (ответ заказчика №3):** срок возврата = ближайший рабочий день музея, следующий за последним днём бронирования.

```php
// ValidationService::calcReturnDate(DateTime $dateTo): DateTime
public function calcReturnDate(\DateTime $dateTo): \DateTime
{
    $closedDates = ClosedDateTable::getAllAsList(); // Set<string Y-m-d>

    $returnDate = (clone $dateTo)->modify('+1 day');

    // Сдвигаем вперёд пока день нерабочий
    while (true) {
        $dateStr  = $returnDate->format('Y-m-d');
        $dayOfWk  = (int)$returnDate->format('N'); // 1=Пн, 7=Вс

        $isWeekend = ($dayOfWk >= 6);
        $isClosed  = isset($closedDates[$dateStr]);

        if (!$isWeekend && !$isClosed) {
            break; // нашли рабочий день
        }

        $returnDate->modify('+1 day');
    }

    return $returnDate;
}
```

**Примеры:**

| DATE_FROM | DATE_TO | Результат RETURN_DATE | Правило |
|-----------|---------|----------------------|---------|
| 17.12 Чт | 17.12 Чт | 18.12 Пт | C-01 (+1 день) |
| 18.12 Пт | 18.12 Пт | 21.12 Пн | C-03 (Пт→Пн) |
| 23.12 Ср | 24.12 Чт | 25.12 Пт | C-01 |
| 24.12 Чт | 25.12 Пт | 28.12 Пн (26–27.12 — выходные) | Общее правило |

Даты — 2026 год, закрытых дат в примерах нет; закрытая дата сдвигает срок так же, как выходной.

---

## 5. Алгоритм полной валидации брони (BP-105, V-01..V-04)

```php
// ValidationService::validate(BookingDto $dto): void  throws ValidationException
public function validate(BookingDto $dto): void
{
    date_default_timezone_set('Europe/Moscow');
    $today    = new \DateTime('today');
    $now      = new \DateTime();
    $deadline = (int)Option::get('enplus.booking', 'limit_deadline_hour', 16);
    $maxQty   = (int)Option::get('enplus.booking', 'limit_max_cards', 6);
    $horizon  = (int)Option::get('enplus.booking', 'limit_horizon_days', 7);

    // Лимит количества
    if ($dto->cardQty > $maxQty || $dto->cardQty < 1) {
        throw new ValidationException('INVALID_QTY', "Количество карт: 1–{$maxQty}");
    }

    // Горизонт T+N
    $maxDate = (clone $today)->modify("+{$horizon} days");
    if ($dto->dateTo > $maxDate) {
        throw new ValidationException('DATE_OUT_OF_HORIZON', "Дата > T+{$horizon}");
    }

    // V-01: дедлайн 16:00 МСК для текущего дня
    if ($dto->dateFrom == $today && (int)$now->format('H') >= $deadline) {
        throw new ValidationException('VALIDATION_V01', "Бронирование до {$deadline}:00 МСК");
    }

    // V-02: выходные на границах диапазона
    foreach ([$dto->dateFrom, $dto->dateTo] as $boundary) {
        if ((int)$boundary->format('N') >= 6) {
            throw new ValidationException('VALIDATION_V02', 'Граница диапазона — выходной день');
        }
    }

    // V-04: закрытая дата внутри диапазона (предупреждение, не блокировка)
    $closedInRange = ClosedDateTable::getByDateRange($dto->dateFrom, $dto->dateTo);
    if (!empty($closedInRange)) {
        // Предупреждение возвращается в ответе, бронирование не блокируется
        $dto->warnings[] = 'V04_CLOSED_DATE_IN_RANGE';
    }

    // V-03: проверяется в ReservationService::reserve() (SELECT FOR UPDATE)
}
```

---

## 6. Агенты CAgent

### 6.1 Таймаут незавершённой формы (L-04 = 30 мин)

```php
// Регистрация при создании брони
\CAgent::AddAgent(
    '\\Beta\\Enplus\\Booking\\Agent\\BookingAgent::resetExpired(' . $bookingId . ');',
    'enplus.booking',
    'N',      // не переодический
    1800,     // 30 минут
    '',
    'Y',
    // next_exec = now + 30 min
);

// Метод агента
public static function resetExpired(int $bookingId): string
{
    $booking = BookingTable::getById($bookingId)->fetch();
    if ($booking && $booking['STATUS'] === 'new') {
        // Если пользователь не подтвердил — автоотмена
        BookingService::cancel($bookingId, true /* system cancel */);
    }
    return ''; // пустая строка = не перерегистрировать
}
```

**Удаление агента** при подтверждении или ручной отмене:
```php
\CAgent::RemoveAgent(
    '\\Beta\\Enplus\\Booking\\Agent\\BookingAgent::resetExpired(' . $bookingId . ');',
    'enplus.booking'
);
```

---

### 6.2 Агент уведомлений (T-01, T-02)

```php
// Регистрация при установке модуля
\CAgent::AddAgent(
    '\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();',
    'enplus.booking',
    'Y',       // периодический
    86400,     // 1 раз в сутки
    '',
    'Y',
    '00:30:00' // время первого запуска (МСК)
);

public static function run(): string
{
    date_default_timezone_set('Europe/Moscow');
    $today = date('Y-m-d');

    $bookings = BookingTable::getList([
        'filter' => ['=STATUS' => ['new', 'issued']],
        'select' => ['ID', 'OWNER_ID', 'DATE_FROM', 'RETURN_DATE',
                     'NOTIF_T01_DATE', 'NOTIF_T02_DATE', 'CARD_QTY'],
    ]);

    while ($booking = $bookings->fetch()) {
        // T-01: день начала брони
        if ($booking['DATE_FROM'] === $today
            && (!$booking['NOTIF_T01_DATE'] || $booking['NOTIF_T01_DATE']->format('Y-m-d') !== $today)
        ) {
            try {
                NotificationService::sendT01($booking);
                BookingTable::update($booking['ID'], ['NOTIF_T01_DATE' => new DateTime()]);
            } catch (\Exception $e) {
                \Bitrix\Main\Diag\Debug::log($e->getMessage(), 'enplus_booking_errors');
            }
        }

        // T-02: день возврата
        if ($booking['RETURN_DATE'] instanceof DateTime
            && $booking['RETURN_DATE']->format('Y-m-d') === $today
            && (!$booking['NOTIF_T02_DATE'] || $booking['NOTIF_T02_DATE']->format('Y-m-d') !== $today)
        ) {
            try {
                NotificationService::sendT02($booking);
                BookingTable::update($booking['ID'], ['NOTIF_T02_DATE' => new DateTime()]);
            } catch (\Exception $e) {
                \Bitrix\Main\Diag\Debug::log($e->getMessage(), 'enplus_booking_errors');
            }
        }
    }

    return '\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();'; // перерегистрация
}
```

---

### 6.3 Агент контроля просрочки (BP-112, C-09)

```php
// Запуск не ранее 12:00 МСК
\CAgent::AddAgent(
    '\\Beta\\Enplus\\Booking\\Agent\\OverdueAgent::run();',
    'enplus.booking',
    'Y',
    86400,
    '',
    'Y',
    '12:00:00'
);

public static function run(): string
{
    date_default_timezone_set('Europe/Moscow');

    // Не запускать если текущее время < 12:00 МСК
    if ((int)date('H') < 12) {
        return '\\Beta\\Enplus\\Booking\\Agent\\OverdueAgent::run();';
    }

    $today = new \DateTime('today');

    $bookings = BookingTable::getList([
        'filter' => [
            '=STATUS'    => 'issued',
            '=IS_OVERDUE'=> 'N',
            '<RETURN_DATE' => $today,
        ],
    ]);

    $validationService = ServiceLocator::getInstance()->get(ValidationService::class);

    while ($booking = $bookings->fetch()) {
        $fields = ['IS_OVERDUE' => 'Y'];

        // T-03 планируется на следующий рабочий день после сегодняшнего.
        // Расписание и факт отправки хранятся в разных полях:
        //   NOTIF_T03_SCHEDULED_DATE — когда отправить (пишет OverdueAgent),
        //   NOTIF_T03_DATE           — когда отправлено (пишет NotificationAgent, дедупликация).
        if (empty($booking['NOTIF_T03_SCHEDULED_DATE']) && empty($booking['NOTIF_T03_DATE'])) {
            $fields['NOTIF_T03_SCHEDULED_DATE'] = $validationService->calcReturnDate($today);
        }
        BookingTable::update($booking['ID'], $fields);
    }

    return '\\Beta\\Enplus\\Booking\\Agent\\OverdueAgent::run();';
}
```

**Важно:** карты НЕ возвращаются в остаток автоматически при простановке IS_OVERDUE.  
CardStock изменяется только при вызове `close()` администратором.

---

## 7. Контроль прав доступа (BP-116)

> **Соглашения по коду (PHP 8.2, PSR-12/PSR-1):** все сервисы и контроллеры оформляются по PSR-12 (отступы 4 пробела, открывающая `{` на новой строке у классов и методов, пустая строка между методами). Используйте `readonly` для инъецируемых зависимостей, строгую типизацию (`declare(strict_types=1)`), именованные аргументы для вызовов с 3+ параметрами.

```php
// Базовый контроллер lib/controller/base.php
abstract class BaseController extends \Bitrix\Main\Engine\Controller
{
    // Роль текущего пользователя
    protected function getUserRole(): string
    {
        $userId = $this->getCurrentUser()->getId();
        $policy = \Bitrix\Main\Access\AccessController::getInstance($userId);

        if ($policy->check(new \Beta\Enplus\Booking\Access\Rule\CanIssueRule())) {
            return 'R2';
        }

        return 'R1';
    }

    // Проверка: только R2
    protected function requireR2(): void
    {
        if ($this->getUserRole() !== 'R2') {
            // Лог несанкционированного запроса
            AccessLogTable::add([
                'USER_ID'   => $this->getCurrentUser()->getId(),
                'ENDPOINT'  => $this->getAction()->getName(),
                'LOG_TIME'  => new \Bitrix\Main\Type\DateTime(),
                'IP'        => $_SERVER['REMOTE_ADDR'] ?? '',
            ]);

            throw new \Bitrix\Main\Access\Exception\UnAuthorizedException('Access denied');
        }
    }
}
```
