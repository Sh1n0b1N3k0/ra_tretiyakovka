# [111] T-BRN-05: API создания брони (горизонт T+7, одна активная, сброс 30 мин)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Реализовать endpoint создания заявки на бронирование: проверка ограничений (одна активная бронь, горизонт T+7), вызов валидации и атомарного резервирования. CAgent для автосброса незавершённой формы через 30 минут.

## Технические детали
- Контроллер: `lib/controller/booking.php`, action `create`
- Проверка L-03: `BookingTable::getCount(['USER_ID' => $userId, '!STATUS' => ['cancelled','closed']]) === 0`
- CAgent: `CAgent::AddAgent('\\Beta\\Enplus\\Booking\\Agent::resetExpired', MODULE_ID, 'N', 1800)`
- Создание: `BookingTable::add([...])` внутри `DB::startTransaction()` → recalcStock → commit
- Ответ: `{bookingId, status, returnDate, reservedDates[]}`

## Критерии готовности (Definition of Done)
- [ ] POST /booking создаёт запись со статусом 'new' в BookingTable
- [ ] При наличии активной брони возвращает ошибку с кодом BOOKING_LIMIT_EXCEEDED
- [ ] Дата > T+7 возвращает ошибку DATE_OUT_OF_HORIZON
- [ ] CAgent регистрируется при создании и удаляется при подтверждении или отмене

## Зависимости
- Зависит от: task-112
- Блокирует: task-113, task-115, task-117, task-118, task-126

## Связанные US
US-0101
