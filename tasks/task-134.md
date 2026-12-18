# [134] T-OVD-03: Автоархивирование невостребованных заявок через 7 дней

**Фича:** Контроль просрочки  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Расширить ежедневный агент: поиск заявок «Новая» с `DATE_FROM` < сегодня − 7 дней, освобождение зарезервированных карт и перевод в статус «Архив». Параметр порога (7 дней) вынести в настройки НСИ. Детали уточнить по BP-118 (OQ-2) до реализации.

## Технические детали
- Агент: добавить в `lib/agent/overdueagent.php` или отдельный агент архивирования
- Порог: `Option::get(MODULE_ID, 'archive_days', 7)` из настроек модуля
- Выборка: `BookingTable::getList(['filter' => ['STATUS' => 'new', '<DATE_FROM' => $archiveDate]])`
- Транзакция: startTransaction → ReservationService::release → BookingTable::update STATUS='archived' → commit
- Примечание: OQ-2 — уточнить что считать «истёкшей датой» при многодневной брони

## Критерии готовности (Definition of Done)
- [x] Агент переводит «Новые» заявки старше 7 дней в статус 'archived'
- [x] CardStock.AVAILABLE увеличивается при архивировании (резерв освобождён)
- [x] Параметр порога (7 дней) изменяем из настроек НСИ без правки кода
- [x] OQ-2 закрыт и AC уточнены до начала реализации

## Проверка
- BP-118 v1.1: DATE_TO < today − archive_days, DATE_FROM не используется; отдельного email нет; restore scope task-135 не изменён.
- `php tests/run.php` с MySQL 8.0: 123 группы, включая 3 archive unit и 3 MySQL-группы.
- Граница DATE_TO=today−N не архивируется; старый DATE_FROM при неистёкшем DATE_TO не архивируется. Только new за порогом освобождается по каждой дате.
- issued/cancelled/closed/archived не архивируются; повторный запуск сохраняет booking/stock snapshots.
- Option archive_days=3 меняет eligibility; NSI R2 get/update/validation, R1 403; UI number input и JS validation.
- SQLite/MySQL trigger второй даты откатывает первый release и статус; FOR UPDATE остаётся в ReservationService, выборка ORDER BY ID.
- BookingService::archive содержит protected onArchived hook; email/EventLog/restore не реализованы.
- Ограничение: реальные b_agent/CAgent и ядро Bitrix 26.800.0 не запускались; D7/Option/ServiceLocator проверены test doubles на PHP/MySQL.

## Зависимости
- Зависит от: task-132
- Блокирует: task-135

## Связанные US
— (BP в проработке)
