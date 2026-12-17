# [112] T-BRN-06: Атомарное резервирование карт (Race Condition protection)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** To Do

## Описание
Реализовать транзакционное резервирование с `SELECT FOR UPDATE` на строки остатков по каждой дате диапазона. При достаточном остатке — уменьшить `AVAILABLE` и зафиксировать транзакцию. При недостатке на любую дату — откат без изменений. Нагрузочный тест: 100 конкурентных запросов, отрицательный остаток = 0.

## Технические детали
- Сервис: `lib/service/reservationservice.php`, метод `reserve(int $bookingId, array $dates, int $qty)`
- Транзакция: `$con = Application::getConnection(); $con->startTransaction()`
- Блокировка: `$con->query('SELECT * FROM b_tretyakovka_card_stock WHERE DATE IN(?) FOR UPDATE', $dates)`
- Проверка: `if ($row['AVAILABLE'] < $qty) { $con->rollbackTransaction(); throw new InsufficientCardsException; }`
- Обновление: `UPDATE b_tretyakovka_card_stock SET AVAILABLE = AVAILABLE - {$qty}, RESERVED = RESERVED + {$qty} WHERE DATE = ?`

## Критерии готовности (Definition of Done)
- [ ] SELECT FOR UPDATE предотвращает параллельное изменение одних строк
- [ ] Нагрузочный тест: 100 одновременных POST /booking на одну дату → ровно N успешных (N = floor(AVAILABLE/qty))
- [ ] Отрицательный остаток невозможен (AVAILABLE >= 0 всегда после теста)
- [ ] Откат при недостатке оставляет CardStock без изменений (проверка до и после)

## Зависимости
- Зависит от: task-110
- Блокирует: task-111, task-116

## Связанные US
US-0108
