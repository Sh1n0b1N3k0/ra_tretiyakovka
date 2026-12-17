# [113] T-BRN-07: API отмены брони сотрудником (только статус «Новая»)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Реализовать endpoint отмены бронирования: проверка статуса «Новая» и принадлежности текущему пользователю, перевод в статус «Отменена», освобождение зарезервированных карт по всем датам диапазона.

## Технические детали
- Контроллер: `lib/controller/booking.php`, action `cancel`
- Проверка: `BookingTable::getById($id)` → `STATUS == 'new'` и `USER_ID == $userId`
- Освобождение: `ReservationService::release($bookingId)` — UPDATE AVAILABLE += qty, RESERVED -= qty
- Запись в журнал (Phase 2): `EventLogService::log('cancel', $bookingId, $userId)`
- CAgent: удаление агента TTL при отмене `CAgent::RemoveAgent(...)`

## Критерии готовности (Definition of Done)
- [ ] POST /booking/{id}/cancel меняет STATUS на 'cancelled'
- [ ] Отмена доступна только владельцу брони (403 для других пользователей)
- [ ] Отмена в статусе 'issued' возвращает ошибку WRONG_STATUS
- [ ] AVAILABLE возрастает на qty для каждой даты диапазона (проверка CardStock до и после)

## Зависимости
- Зависит от: task-111
- Блокирует: task-114

## Связанные US
US-0107
