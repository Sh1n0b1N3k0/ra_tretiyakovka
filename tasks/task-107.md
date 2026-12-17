# [107] T-BRN-01: Расчёт матрицы доступности по датам и количеству

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать API-эндпоинт, принимающий запрашиваемое количество карт и возвращающий для каждой даты горизонта T+7: статус (доступна / недоступна / закрыта), доступный остаток, причину недоступности (V-01..V-04). Алгоритм учитывает активные резервы, закрытые даты и все лимиты L-01..L-07.

## Технические детали
- Сервис: `lib/service/availabilityservice.php`, метод `getMatrix($qty, $dateFrom = null)`
- Запрос: JOIN CardStock LEFT JOIN ClosedDate WHERE DATE BETWEEN $today AND $today+7
- Правила C-06: `AVAILABLE >= $qty` для доступности; C-07: пересчёт при изменении qty
- Статусы: const AVAILABLE='available', INSUFFICIENT='insufficient', CLOSED='closed', BLOCKED='blocked'
- Эндпоинт: `GET /enplus.booking/availability?qty=N` → JSON {date: status, available}
- Часовая зона: `new \Bitrix\Main\Type\DateTime()` с конвертацией в МСК (UTC+3)

## Критерии готовности (Definition of Done)
- [x] Матрица корректно возвращает остатки по всем датам T+7
- [x] При qty=6 и AVAILABLE=5 статус = 'insufficient'
- [x] Закрытые даты возвращают status='closed', available=0
- [x] Время ответа < 100 мс (индексы на DATE)
- [x] Пересчёт при изменении qty происходит в < 200 мс (нагрузочный тест)

## Проверка
- `php tests/run.php` с MySQL 8.0: 19 групп, включая 14 функциональных групп и 2 availability-интеграционные проверки.
- `EXPLAIN`: диапазоны `STOCK_DATE` и `CLOSED_DATE` используют индексы `uq_date`/`idx_avail` и `uq_closed_date`.
- 100 AJAX-вызовов с чередованием qty=2/6: average=3.329 мс, p95=4.004 мс, max=4.473 мс; пороги 100/200 мс соблюдены.
- `php tests/Unit/NsiControllerTest.php`: 11 регрессионных тестов task-101 пройдены.
- Ограничение: используются PDO и тестовые замены классов ядра Битрикса; реальное ядро 26.800.0, его ORM, ServiceLocator и HTTP middleware не запускались.

## Зависимости
- Зависит от: task-102
- Блокирует: task-108, task-110

## Связанные US
US-0102, US-0103
