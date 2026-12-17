# [112] T-BRN-06: Атомарное резервирование карт (Race Condition protection)

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Реализовать транзакционное резервирование с `SELECT FOR UPDATE` на строки остатков по каждой дате диапазона. При достаточном остатке — уменьшить `AVAILABLE` и зафиксировать транзакцию. При недостатке на любую дату — откат без изменений. Нагрузочный тест: 100 конкурентных запросов, отрицательный остаток = 0.

## Технические детали
- Сервис: `lib/service/reservationservice.php`, метод `reserve(int $bookingId, array $dates, int $qty)`
- Транзакция: `$con = Application::getConnection(); $con->startTransaction()`
- Блокировка: `$con->query('SELECT * FROM b_enplus_card_stock WHERE DATE IN(?) FOR UPDATE', $dates)`
- Проверка: `if ($row['AVAILABLE'] < $qty) { $con->rollbackTransaction(); throw new InsufficientCardsException; }`
- Обновление: `UPDATE b_enplus_card_stock SET AVAILABLE = AVAILABLE - {$qty}, RESERVED = RESERVED + {$qty} WHERE DATE = ?`

## Критерии готовности (Definition of Done)
- [x] SELECT FOR UPDATE предотвращает параллельное изменение одних строк
- [ ] Нагрузочный тест: 100 одновременных POST /booking на одну дату → ровно N успешных (N = floor(AVAILABLE/qty)); HTTP-слой относится к task-111 и отсутствует
- [x] Отрицательный остаток невозможен (AVAILABLE >= 0 всегда после теста)
- [x] Откат при недостатке оставляет CardStock без изменений (проверка до и после)

## Проверка
- `php tests/run.php` с MySQL 8.0: 41 группа, включая 5 reservation unit-групп и 2 MySQL-группы.
- 100 одновременных процессов вызывают production `ReservationService::reserve()` на отдельных соединениях: 25 успешных, 75 `InsufficientCardsException`; AVAILABLE=0, отрицательных значений и нарушений инварианта нет.
- TC-0802: состояние всех колонок CardStock до/после недостатка совпадает; успешный диапазон меняет AVAILABLE и RESERVED через D7.
- Регрессии: task-101/104 — 13 PHP, NsiPanel — 3 PHP, task-108 — 4 PHP; объединённый JS — 27 тестов.
- Ограничение DoD: task-111 имеет статус To Do, POST /booking отсутствует. Проверен транспорт service, а не HTTP; пункт POST /booking не отмечен выполненным, поэтому задача Blocked.
- Реальное ядро Битрикса 26.800.0, его ORM и ServiceLocator не запускались; используются PDO/MySQL и тестовые замены классов ядра.

## Зависимости
- Зависит от: task-110
- Блокирует: task-111, task-116

## Связанные US
US-0108
