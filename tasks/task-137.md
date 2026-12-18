# [137] T-LOG-02: API журнала с фильтрами по типу, дате, объекту

**Фича:** Журнал событий  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** In Progress

## Описание
Реализовать пагинированный endpoint GET /events с фильтрами: по типу операции, диапазону дат, ID объекта, ID инициатора. Доступен только R2.

## Технические детали
- Контроллер: `lib/controller/eventlog.php`, action `list`
- Запрос: `EventLogTable::getList(['filter' => $filter, 'limit' => $limit, 'offset' => $offset, 'order' => ['TIMESTAMP' => 'DESC']])`
- Параметры: `operation`, `entity_type`, `entity_id`, `actor_id`, `date_from`, `date_to`, `page`, `limit`
- Права: только R2 (AccessController)
- OQ-3: экспорт CSV/XLS — уточнить до реализации

## Критерии готовности (Definition of Done)
- [ ] GET /events возвращает пагинированный список событий
- [ ] Фильтры by operation, entity_type, entity_id, date_from, date_to работают корректно
- [ ] Доступно только R2 (R1 получает 403)

## Зависимости
- Зависит от: task-136
- Блокирует: task-138

## Связанные US
— (BP в проработке)
