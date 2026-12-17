# [120] T-ADM-04: API приёмки возврата: переход «Выдано» → «Закрыта»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Реализовать endpoint закрытия брони: проверка статуса «Выдано», смена на «Закрыта», запись `RETURNED_AT` = МСК, освобождение зарезервированных карт по всем датам диапазона, обновление `AVAILABLE` в CardStock.

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `close`
- Транзакция: `startTransaction()` → `UPDATE booking SET STATUS='closed', RETURNED_AT=now()` → `ReservationService::release()` → commit
- ReservationService::release: UPDATE CardStockTable SET AVAILABLE += qty, RESERVED -= qty для каждой даты
- Права: только R2
- Запись в event_log (Phase 2)

## Критерии готовности (Definition of Done)
- [ ] POST /booking/{id}/close меняет STATUS на 'closed', RETURNED_AT заполнен
- [ ] AVAILABLE в CardStock увеличивается на qty для каждой даты диапазона
- [ ] RESERVED уменьшается соответственно (проверка: AVAILABLE + RESERVED = TOTAL)
- [ ] Доступно только для статуса 'issued' (ошибка WRONG_STATUS для других)

## Зависимости
- Зависит от: task-118
- Блокирует: task-117, task-124, task-132

## Связанные US
US-0112
