# [113] T-BRN-07: API отмены брони сотрудником (только статус «Новая»)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать endpoint отмены бронирования: проверка статуса «Новая» и принадлежности текущему пользователю, перевод в статус «Отменена», освобождение зарезервированных карт по всем датам диапазона.

## Технические детали
- Контроллер: `lib/controller/booking.php`, action `cancel`
- Проверка: `BookingTable::getById($id)` → `STATUS == 'new'` и `USER_ID == $userId`
- Освобождение: `ReservationService::release($bookingId)` — UPDATE AVAILABLE += qty, RESERVED -= qty
- Запись в журнал (Phase 2): `EventLogService::log('cancel', $bookingId, $userId)`
- CAgent: удаление агента TTL при отмене `CAgent::RemoveAgent(...)`

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/cancel меняет STATUS на 'cancelled'
- [x] Отмена доступна владельцу; чужая бронь R1 возвращает 403, R2 использует действующее право booking_cancel
- [x] Отмена в статусе 'issued' и повторная отмена возвращают ошибку WRONG_STATUS
- [x] AVAILABLE возрастает на qty для каждой даты диапазона (проверка CardStock до и после)

## Проверка

- После интеграции `origin/develop` `4f98514` с task-118 и task-126: `php tests/run.php` на MySQL 8.0 — 75 групп passed, включая 6 cancel unit, 2 cancel MySQL и 5 booking HTTP-группы (2 новых cancel).
- TC-0701/TC-0703: владелец отменяет все даты, закрытая внутренняя дата сохраняется, `(TOTAL,RESERVED,AVAILABLE)` переходит из `(10,6,4)` в `(10,0,10)`, повторный запрос возвращает WRONG_STATUS и не меняет строки; TTL CAgent удаляется после commit.
- TC-0702: issued возвращает WRONG_STATUS по HTTP 409; статус и все колонки остатков не меняются.
- Чужая бронь R1: HTTP 403, AccessLog `booking.cancel`, статус/остатки/TTL не меняются. R2 с `booking_cancel` может отменить чужую new-бронь согласно действующей access policy.
- SQLite и MySQL rollback: принудительная ошибка D7-обновления статуса после освобождения первых дат откатывает все stock UPDATE, сохраняет `new` и TTL agent.
- Регрессии: NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4, объединённый JS 37; 100 concurrent reserve и 100 HTTP create сохраняют инвариант без отрицательных остатков.
- HTTP проверен настоящими TCP-запросами к production controllers/services на MySQL 8.0 через PHP built-in server. Ядро Битрикса 26.800.0, реальные D7 ORM/ServiceLocator/CAgent/CSRF/middleware не запускались; тестовые замены ядра не являются QA Битрикса.

## Зависимости
- Зависит от: task-111
- Блокирует: task-114

## Связанные US
US-0107
