# [107] T-BRN-01: Расчёт матрицы доступности по датам и количеству

**Фича:** Бронирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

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
- [ ] Матрица корректно возвращает остатки по всем датам T+7
- [ ] При qty=6 и AVAILABLE=5 статус = 'insufficient'
- [ ] Закрытые даты возвращают status='closed', available=0
- [ ] Время ответа < 100 мс (индексы на DATE)
- [ ] Пересчёт при изменении qty происходит в < 200 мс (нагрузочный тест)

## Зависимости
- Зависит от: task-102
- Блокирует: task-108, task-110

## Связанные US
US-0102, US-0103
