# [136] T-LOG-01: Модель и запись событий журнала (insert-only, МСК)

**Фича:** Журнал событий  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Создать insert-only таблицу `event_log` для аудита всех операций с бронями и остатками. Добавить INSERT в каждый операционный метод. Таблица не допускает UPDATE и DELETE. Доступ только R2.

## Технические детали
- ORM-сущность: `lib/model/eventlog.php` — EventLogTable (insert-only, нет Update/Delete методов)
- Поля: ID, TIMESTAMP (datetime МСК), ACTOR_ID, ACTOR_ROLE (R1/R2/system), ENTITY_TYPE (booking/stock), ENTITY_ID, OPERATION, OLD_DATA (JSON), NEW_DATA (JSON)
- Защита от изменений: переопределить `update()` и `delete()` — бросать `\Exception('Read-only table')`
- Метод: `EventLogService::log($operation, $entityType, $entityId, $actorId, $old, $new)`
- Вызов: контроллеры передают `actorId`; BookingService/NsiService пишут одну запись внутри транзакции успешной операции

## Критерии готовности (Definition of Done)
- [x] Таблица event_log создаётся при установке модуля
- [x] Каждая операция (create/cancel/issue/close/unissue/unclose/archive) создаёт запись
- [x] Вызов EventLogTable::update() бросает исключение (insert-only)
- [x] TIMESTAMP записывается в МСК

## Проверка
- Настоящий MySQL 8.0: install.sql создаёт `b_enplus_event_log` с ID/TIMESTAMP/ACTOR_ID/ACTOR_ROLE/ENTITY_TYPE/ENTITY_ID/OPERATION/OLD_DATA/NEW_DATA; uninstall.sql удаляет таблицу, повторный install восстанавливает. `TIMESTAMP` заменил расходящийся `LOG_TIME`, сущности — только booking/stock.
- `tests/run.php`: 158 групп, включая 100 unit (6 EventLog) и 5 MySQL EventLog. Проверены insert-only update/delete с `Read-only table`, МСК, R1/R2/system, JSON redaction, DI и R2-only `eventlog_view`.
- Create/update/cancel/issue/close/unissue/unclose/archive/restore пишут ровно одну booking-запись; НСИ updateStock пишет одну stock/stock_edit. Внутренний recalcStock дополнительных событий не создаёт.
- INSERT журнала находится в транзакции бизнес-операции: ошибка журнала откатывает booking/stock; ошибки бизнес-операции и повторные WRONG_STATUS не добавляют записей. 100 concurrent MySQL/HTTP creates дают ровно 25 событий для 25 успешных броней.
- HTTP restore: denied/repeat не пишут событие, успешный R2 пишет одно. Post-commit archive/restore hooks сохранены.
- Регрессии: NsiController 20, AccessPolicy 8, AdminBoard PHP 3, NsiPanel PHP 3, BookingForm PHP 5; JS 90/90. PHP lint и `git diff --check` без ошибок.
- Viewer task-137 и фильтры task-138 не реализованы. HANDOFF.md и docs/test-cases не изменялись.
- Ограничения: реальные Bitrix 26.800.0/CAgent не запускались; атомарность проверена для БД, внешние CAgent/post-commit hooks остаются вне неё. Миграция уже существующей таблицы LOG_TIME не добавлялась — проверены чистые install/uninstall через install.sql.

## Зависимости
- Зависит от: —
- Блокирует: task-137

## Связанные US
— (BP в проработке)
