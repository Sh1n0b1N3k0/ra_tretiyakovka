# [124] T-ADM-08: API отмены закрытия: «Закрыта» → «Выдано»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** Done

## Описание
Реализовать endpoint отмены ошибочного закрытия: проверка статуса «Закрыта», возврат в «Выдано», очистка `RETURNED_AT`, восстановление резерва карт по датам диапазона. Не применяется к заявкам «Отменена сотрудником» (ограничение US-07 AC-4).

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `unclose`
- Проверка: STATUS == 'closed' (не 'cancelled' — иначе ошибка OPERATION_NOT_ALLOWED)
- Транзакция: `startTransaction()` → BookingTable::update STATUS='issued', RETURNED_AT=null → CardStockTable AVAILABLE -= qty, RESERVED += qty → commit
- Права: только R2
- Запись в event_log

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/unclose меняет STATUS на 'issued', RETURNED_AT = null
- [x] CardStock.AVAILABLE уменьшается (резерв восстановлен)
- [x] Для STATUS='cancelled' возвращает ошибку OPERATION_NOT_ALLOWED
- [x] Доступно только R2

## Проверка

- `php tests/run.php` на MySQL 8.0: 110 групп passed, включая 6 unclose unit, 4 unclose MySQL и 3 новых реальных TCP HTTP-сценария.
- TC-1301: closed → issued, RETURNED_AT=null; каждая дата `(TOTAL,RESERVED,AVAILABLE)` меняется `(10,0,10)` → `(10,4,6)`. Повторный unclose возвращает WRONG_STATUS и не удваивает резерв.
- TC-1302: cancelled возвращает OPERATION_NOT_ALLOWED без изменений; new и повторный issued возвращают WRONG_STATUS.
- R1: HTTP 403 и AccessLog `admin.unclose`; бронь и остатки неизменны. R2 использует отдельное право `booking_unclose`; EventLogTable/task-136 не добавлялись.
- Нехватка AVAILABLE на второй дате: InsufficientCardsException, ни одна дата и статус не изменены, отрицательных остатков нет. Принудительный сбой D7-обновления статуса после stock UPDATE откатывает все даты и RETURNED_AT в SQLite/MySQL.
- Все FOR UPDATE находятся в ReservationService; восстановление использует D7 updates, предварительную проверку всего диапазона, внешнюю транзакцию BookingService и recalcStock с полным инвариантом.
- Регрессии: NsiController 16, AccessPolicy 8, NsiPanel/BookingForm/AdminBoard PHP 3/4/3, JS 45; прежние MySQL/performance/concurrency и cancel/issue/close/unissue/notification наборы пройдены.
- HTTP проверен настоящими TCP-запросами к production controllers/services на MySQL через PHP built-in server. Реальное ядро Битрикса 26.800.0, D7 ORM/ServiceLocator/CSRF/middleware не запускались; test doubles не являются QA ядра. UI относится к task-125 и не проверялся.

## Зависимости
- Зависит от: task-120
- Блокирует: task-125

## Связанные US
US-0113
