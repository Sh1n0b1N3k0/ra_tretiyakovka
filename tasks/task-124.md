# [124] T-ADM-08: API отмены закрытия: «Закрыта» → «Выдано»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** In Progress

## Описание
Реализовать endpoint отмены ошибочного закрытия: проверка статуса «Закрыта», возврат в «Выдано», очистка `RETURNED_AT`, восстановление резерва карт по датам диапазона. Не применяется к заявкам «Отменена сотрудником» (ограничение US-07 AC-4).

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `unclose`
- Проверка: STATUS == 'closed' (не 'cancelled' — иначе ошибка OPERATION_NOT_ALLOWED)
- Транзакция: `startTransaction()` → BookingTable::update STATUS='issued', RETURNED_AT=null → CardStockTable AVAILABLE -= qty, RESERVED += qty → commit
- Права: только R2
- Запись в event_log

## Критерии готовности (Definition of Done)
- [ ] POST /booking/{id}/unclose меняет STATUS на 'issued', RETURNED_AT = null
- [ ] CardStock.AVAILABLE уменьшается (резерв восстановлен)
- [ ] Для STATUS='cancelled' возвращает ошибку OPERATION_NOT_ALLOWED
- [ ] Доступно только R2

## Зависимости
- Зависит от: task-120
- Блокирует: task-125

## Связанные US
US-0113
