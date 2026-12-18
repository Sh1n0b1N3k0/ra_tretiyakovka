# [136] T-LOG-01: Модель и запись событий журнала (insert-only, МСК)

**Фича:** Журнал событий  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** In Progress

## Описание
Создать insert-only таблицу `event_log` для аудита всех операций с бронями и остатками. Добавить INSERT в каждый операционный метод. Таблица не допускает UPDATE и DELETE. Доступ только R2.

## Технические детали
- ORM-сущность: `lib/model/eventlog.php` — EventLogTable (insert-only, нет Update/Delete методов)
- Поля: ID, TIMESTAMP (datetime МСК), ACTOR_ID, ACTOR_ROLE (R1/R2/system), ENTITY_TYPE (booking/stock), ENTITY_ID, OPERATION, OLD_DATA (JSON), NEW_DATA (JSON)
- Защита от изменений: переопределить `update()` и `delete()` — бросать `\Exception('Read-only table')`
- Метод: `EventLogService::log($operation, $entityType, $entityId, $actorId, $old, $new)`
- Вызов: в BookingService и AdminController после каждого успешного изменения

## Критерии готовности (Definition of Done)
- [ ] Таблица event_log создаётся при установке модуля
- [ ] Каждая операция (create/cancel/issue/close/unissue/unclose/archive) создаёт запись
- [ ] Вызов EventLogTable::update() бросает исключение (insert-only)
- [ ] TIMESTAMP записывается в МСК

## Зависимости
- Зависит от: —
- Блокирует: task-137

## Связанные US
— (BP в проработке)
