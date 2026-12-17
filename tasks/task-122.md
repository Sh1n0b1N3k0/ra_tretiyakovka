# [122] T-ADM-06: API отмены ошибочной выдачи: «Выдано» → «Новые»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Реализовать endpoint возврата заявки из «Выдано» в «Новые»: проверка статуса «Выдано», смена на «Новая», очистка `ISSUED_AT`. Резерв карт остаётся без изменений (карты не возвращаются в остаток).

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `unissue`
- Обновление: `BookingTable::update($id, ['STATUS' => 'new', 'ISSUED_AT' => null])`
- Резерв: CardStock НЕ изменяется (только статус заявки)
- Права: только R2
- Запись в event_log

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/unissue меняет STATUS на 'new', ISSUED_AT = null
- [x] CardStock.AVAILABLE не изменяется (резерв сохранён)
- [x] Доступно только для статуса 'issued'
- [x] Доступно только R2

## Проверка

- `php tests/run.php` на MySQL 8.0: 83 группы passed, включая 5 unissue unit, 2 unissue MySQL и реальный TCP HTTP unissue.
- TC-1101: issued → new, ISSUED_AT=null; USER_ID/OWNER_ID, даты, RETURN_DATE, CARD_QTY и RESERVED_DATES сохранены; все строки CardStock до/после совпадают полностью, `(TOTAL,RESERVED,AVAILABLE)=(10,4,6)`.
- TC-1102: new возвращает WRONG_STATUS без побочных изменений; cancelled и closed также отклонены. Повторный HTTP unissue возвращает WRONG_STATUS.
- R1: HTTP 403, AccessLog `admin.unissue`, бронь и остатки неизменны. R2 получает отдельное право `booking_unissue`; EventLogTable/task-136 не добавлялись.
- Ошибка D7-обновления откатывает STATUS/ISSUED_AT; CardStock остаётся неизменным. `release()` и `recalcStock()` при unissue не вызываются.
- Регрессии: NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4, JS 37; прежние MySQL/performance/concurrency и cancel/issue/notification наборы пройдены.
- HTTP проверен настоящими TCP-запросами к production controllers/services на MySQL через PHP built-in server. Реальное ядро Битрикса 26.800.0, D7 ORM/ServiceLocator/CSRF/middleware не запускались; test doubles не являются QA ядра. UI относится к task-123 и не проверялся.

## Зависимости
- Зависит от: task-118
- Блокирует: task-123

## Связанные US
US-0111
