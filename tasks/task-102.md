# [102] T-NSI-03: Логика автопересчёта остатков при транзакциях

**Фича:** НСИ  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать сервис, поддерживающий поле `AVAILABLE` актуальным после каждой операции. Метод `BookingService::recalcStock($date)` вызывается атомарно в той же транзакции, что и операция с бронью. Расхождение между учётным и фактическим остатком должно быть равно нулю после любой операции.

## Технические детали
- Сервис: `lib/service/bookingservice.php`, метод `recalcStock($dateFrom, $dateTo)`
- Транзакция: `Application::getConnection()->startTransaction()` / `commitTransaction()` / `rollbackTransaction()`
- Обновление: `CardStockTable::update($id, ['AVAILABLE' => $total - $reserved])`
- Вызов: из BookingService::create(), cancel(), issue(), close() — в рамках одного `startTransaction`
- Контроль: SELECT после UPDATE; если AVAILABLE < 0 — rollback и исключение

## Критерии готовности (Definition of Done)
- [x] AVAILABLE = TOTAL − RESERVED после каждой операции (автотест)
- [x] При параллельных транзакциях расхождение = 0 (нагрузочный тест)
- [x] Rollback при ошибке не оставляет «висящих» изменений в CardStock
- [x] Логируется каждое обновление остатка (подготовка к event_log в Phase 2)

## Проверка
- `php tests/run.php`: 5 групп тестов пересчёта, жизненного цикла, откатов и логирования на SQLite.
- `php tests/run.php` с `TEST_MYSQL_DSN`: дополнительно 3 группы на MySQL 8.0, включая 100 конкурентных созданий брони; итоговое расхождение = 0.
- Ограничение: тесты используют замены классов ядра Битрикса и PDO; интеграция с ядром Битрикса 26.800.0 и его ServiceLocator/ORM не запускалась.

## Зависимости
- Зависит от: task-100
- Блокирует: task-107

## Связанные US
US-0114
