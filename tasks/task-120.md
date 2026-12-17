# [120] T-ADM-04: API приёмки возврата: переход «Выдано» → «Закрыта»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать endpoint закрытия брони: проверка статуса «Выдано», смена на «Закрыта», запись `RETURNED_AT` = МСК, освобождение зарезервированных карт по всем датам диапазона, обновление `AVAILABLE` в CardStock.

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `close`
- Транзакция: `startTransaction()` → `UPDATE booking SET STATUS='closed', RETURNED_AT=now()` → `ReservationService::release()` → commit
- ReservationService::release: UPDATE CardStockTable SET AVAILABLE += qty, RESERVED -= qty для каждой даты
- Права: только R2
- Запись в event_log (Phase 2)

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/close меняет STATUS на 'closed', RETURNED_AT заполнен
- [x] AVAILABLE в CardStock увеличивается на qty для каждой даты диапазона
- [x] RESERVED уменьшается соответственно (проверка: AVAILABLE + RESERVED = TOTAL)
- [x] Доступно только для статуса 'issued' (ошибка WRONG_STATUS для других)

## Проверка
- `php tests/run.php` с MySQL 8.0: 80 групп, включая 3 close unit-группы и 2 реальные HTTP close-группы.
- TC-1201: обе даты (включая ClosedDate) (10,4,6) → (10,0,10), RETURNED_AT МСК; повтор WRONG_STATUS без изменения RETURNED_AT/остатков.
- R1 получает HTTP 403 и AccessLog admin.close без изменений booking/stock.
- SQLite/MySQL trigger на второй дате: первый release UPDATE откачен, бронь остаётся issued, RETURNED_AT NULL, snapshots совпадают.
- D7 обновления и post-update invariant в ReservationService; FOR UPDATE остаётся только там. AdminController делегирует BookingService::close().
- Ограничение: реальные HTTP/MySQL и production controller/services через PHP built-in harness; это не QA ядра Bitrix 26.800.0, реальные D7 ORM/CAgent/CSRF/middleware не запускались.

## Зависимости
- Зависит от: task-118
- Блокирует: task-117, task-124, task-132

## Связанные US
US-0112
