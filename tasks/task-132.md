# [132] T-OVD-01: Ежедневная проверка просрочки ≥ 12:00 МСК (планировщик BP-112)

**Фича:** Контроль просрочки  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать агент Битрикс24 для выявления просроченных возвратов: запуск не ранее 12:00 МСК, поиск «Выдано» с `RETURN_DATE` < сегодня, установка `IS_OVERDUE = true`. T-03 отправляется на следующий рабочий день после обнаружения просрочки.

## Технические детали
- Агент: `lib/agent/overdueagent.php`, запуск с `start_time='12:00:00'` в CAgent::AddAgent
- Выборка: `BookingTable::getList(['filter' => ['STATUS' => 'issued', '<RETURN_DATE' => new Date()]])`
- Обновление: `BookingTable::update($id, ['IS_OVERDUE' => 'Y'])`
- T-03: устанавливать `NOTIF_T03_DATE = завтра` → агент уведомлений отправит завтра
- Карты НЕ возвращаются в остаток автоматически: CardStock не меняется

## Критерии готовности (Definition of Done)
- [x] Агент запускается не ранее 12:00 МСК (CAgent start_time)
- [x] После запуска IS_OVERDUE='Y' для всех просроченных 'issued' заявок
- [x] T-03 планируется на следующий рабочий день (проверка NOTIF_T03_DATE)
- [x] CardStock.AVAILABLE не изменяется при проставлении IS_OVERDUE

## Проверка
- `php tests/run.php` с MySQL 8.0: 94 группы, включая 4 overdue unit-группы и 2 MySQL-группы.
- TC-1502: 11:59:59 без обхода; 12:00 обрабатывает RETURN_DATE<today, но не today; повторный запуск не меняет booking snapshots.
- TC-1501: IS_OVERDUE=Y и следующий рабочий день с выходными/ClosedDate; полные TOTAL/RESERVED/AVAILABLE tuples неизменны.
- Непустые planned/sent NOTIF_T03_DATE сохраняются; T-03 не отправляется и CardStock не затрагивается.
- Registration: CAgent periodic=Y, interval=86400, start_time/next_exec=12:00:00; installer вызывает OverdueAgent::register().
- Ограничение: реальная таблица b_agent и планировщик ядра Bitrix 26.800.0 не запускались; CAgent/D7/ServiceLocator проверены test doubles на настоящих PHP/MySQL.

## Зависимости
- Зависит от: task-120
- Блокирует: task-133, task-134

## Связанные US
US-0115
