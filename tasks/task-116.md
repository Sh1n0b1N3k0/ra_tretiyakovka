# [116] T-BRN-10: Изменение параметров брони: атомарный пересвоп резерва

**Фича:** Бронирование  
**Тип:** BE+FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
BE: endpoint изменения параметров брони в статусе «Новая» с атомарным пересвопом резерва: отмена текущего резерва и создание нового в одной транзакции с повторной валидацией. FE: форма редактирования с отображением текущих и новых значений.

## Технические детали
- BE — `lib/controller/booking.php`, action `update`
- Атомарный пересвоп: `startTransaction()` → `ReservationService::release($old)` → `validate($new)` → `ReservationService::reserve($new)` → commit
- Откат при частичной недоступности нового диапазона: `rollbackTransaction()`
- FE — форма редактирования: те же компоненты матрицы и qty, но prepopulated текущими значениями
- Примечание: детали BP-117 «в проработке» (OQ-1) — реализовывать после уточнения ТЗ

## Критерии готовности (Definition of Done)
- [x] Пересвоп выполняется в одной транзакции (нет промежуточного состояния)
- [x] При частичной недоступности нового диапазона — откат; старая бронь сохраняется
- [x] После успешного изменения AVAILABLE корректен для старых и новых дат
- [x] FE форма показывает старые и новые параметры до подтверждения

## Проверка

- OQ-1 закрыт в `docs/requirements/bp17.md`: владелец и R2 (любая new), только даты/qty, USER_ID/OWNER_ID неизменны, returnDate пересчитывается, old/new видны до сохранения.
- После интеграции task-134 (`c323981`): `php tests/run.php` на MySQL 8.0 — 135 групп passed, включая 7 update unit, 3 update MySQL и 2 реальных HTTP update.
- Атомарность: BookingService держит одну транзакцию; ReservationService блокирует отсортированный union старых/новых дат через FOR UPDATE. Валидация выполняется после временного release внутри транзакции, поэтому собственный старый резерв и active limit не мешают self-update.
- Rollback: partial VALIDATION_V03 и принудительный сбой D7 booking update полностью восстанавливают даты/qty/returnDate/USER_ID/OWNER_ID и все stock tuples. Новая бронь не создаётся.
- 100 конкурентных update одной брони с чередованием старой/новой даты: bookings=1, суммарный RESERVED=1, invariant_errors=0, deadlocks/oversell нет.
- HTTP: owner и R2 success, чужой R1 403+AccessLog `booking.update`, same bookingId, неизменные identity, returnDate > dateTo, частичная нехватка откатывает старое состояние.
- Реальный Chromium `edit-ui.html`: prepopulated текущие значения, выбор новых, old/new до save, payload без USER_ID/OWNER_ID, same-id success; прежний desktop DOM прошёл.
- Регрессии после task-134: объединённый JS 61, BookingForm/NsiPanel/AdminBoard PHP 5/3/3, NsiController 20, AccessPolicy 8; archive и прежние MySQL/performance/concurrency наборы пройдены.
- HTTP использует PHP built-in server и production controllers/services на MySQL; browser AJAX использует управляемый mock. Реальное ядро Битрикса 26.800.0, D7 ORM/ServiceLocator/CSRF/middleware не запускались; test doubles не являются QA ядра.

## Зависимости
- Зависит от: task-112, task-115
- Блокирует: —

## Связанные US
US-0101
