# [111] T-BRN-05: API создания брони (горизонт T+7, одна активная, сброс 30 мин)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать endpoint создания заявки на бронирование: проверка ограничений (одна активная бронь, горизонт T+7), вызов валидации и атомарного резервирования. CAgent для автосброса незавершённой формы через 30 минут.

## Технические детали
- Контроллер: `lib/controller/booking.php`, action `create`
- Проверка L-03: `BookingTable::getCount(['USER_ID' => $userId, '!STATUS' => ['cancelled','closed']]) === 0`
- CAgent: `CAgent::AddAgent('\\Beta\\Enplus\\Booking\\Agent::resetExpired', MODULE_ID, 'N', 1800)`
- Создание: `BookingTable::add([...])` внутри `DB::startTransaction()` → recalcStock → commit
- Ответ: `{bookingId, status, returnDate, reservedDates[]}`

## Критерии готовности (Definition of Done)
- [x] POST /booking создаёт запись со статусом 'new' в BookingTable
- [x] При наличии активной брони возвращает ошибку с кодом BOOKING_LIMIT_EXCEEDED
- [x] Дата > T+7 возвращает ошибку DATE_OUT_OF_HORIZON
- [x] CAgent регистрируется при создании и удаляется при подтверждении или отмене

## Проверка
- `php tests/run.php` с MySQL 8.0: 56 групп, включая booking create unit и 2 реальные HTTP-группы.
- HTTP contract: bookingId/status=new/returnDate/reservedDates; active only new/issued, DATE_OUT_OF_HORIZON, validation/race JSON errors.
- 100 одновременных HTTP POST от разных пользователей: 25 успехов, 55 VALIDATION_V03, 20 INSUFFICIENT_CARDS; 25 записей, AVAILABLE=0, negative=0, invariant_errors=0.
- Agent: интервал из limit_form_timeout (тест 900 сек), удаление при issue/cancel, resetExpired отменяет new и освобождает остаток.
- Регрессии: NSI 16, AccessPolicy 8, NsiPanel 3, BookingForm 4, JS 37; прежние MySQL/performance наборы пройдены.
- Ограничение: реальные HTTP/MySQL и production controller/services, но PHP built-in server + test doubles отсутствующего ядра; это не QA на Bitrix 26.800.0, реальные CAgent/CSRF/D7 middleware не запускались.

## Зависимости
- Зависит от: task-112
- Блокирует: task-113, task-115, task-117, task-118, task-126

## Связанные US
US-0101
