# [102] T-NSI-03: Логика автопересчёта остатков при транзакциях

**Фича:** НСИ  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Реализовать сервис, поддерживающий поле `AVAILABLE` актуальным после каждой операции. Метод `BookingService::recalcStock($date)` вызывается атомарно в той же транзакции, что и операция с бронью. Расхождение между учётным и фактическим остатком должно быть равно нулю после любой операции.

## Технические детали
- Сервис: `lib/service/bookingservice.php`, метод `recalcStock($dateFrom, $dateTo)`
- Транзакция: `Application::getConnection()->startTransaction()` / `commitTransaction()` / `rollbackTransaction()`
- Обновление: `CardStockTable::update($id, ['AVAILABLE' => $total - $reserved])`
- Вызов: из BookingService::create(), cancel(), issue(), close() — в рамках одного `startTransaction`
- Контроль: SELECT после UPDATE; если AVAILABLE < 0 — rollback и исключение

## Критерии готовности (Definition of Done)
- [ ] AVAILABLE = TOTAL − RESERVED после каждой операции (автотест)
- [ ] При параллельных транзакциях расхождение = 0 (нагрузочный тест)
- [ ] Rollback при ошибке не оставляет «висящих» изменений в CardStock
- [ ] Логируется каждое обновление остатка (подготовка к event_log в Phase 2)

## Зависимости
- Зависит от: task-100
- Блокирует: task-107

## Связанные US
US-0114
