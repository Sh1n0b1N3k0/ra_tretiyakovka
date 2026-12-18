# [137] T-LOG-02: API журнала с фильтрами по типу, дате, объекту

**Фича:** Журнал событий  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Реализовать пагинированный endpoint GET /events с фильтрами: по типу операции, диапазону дат, ID объекта, ID инициатора. Доступен только R2.

## Технические детали
- Контроллер: `lib/controller/eventlog.php`, action `list`
- Запрос: D7 `getCount()` + `EventLogTable::getList()` с `limit/offset` и `order => ['TIMESTAMP' => 'DESC', 'ID' => 'DESC']`; page >= 1, limit 1–100 (default 50)
- Параметры: `operation`, `entity_type`, `entity_id`, `actor_id`, `date_from`, `date_to`, `page`, `limit`
- Права: только R2 (AccessController)
- OQ-3: экспорт CSV/XLS вынесен в отдельный отложенный вопрос; list реализуется и принимается независимо от экспорта

## Критерии готовности (Definition of Done)
- [x] GET /events возвращает пагинированный список событий
- [x] Фильтры by operation, entity_type, entity_id, date_from, date_to работают корректно
- [x] Доступно только R2 (R1 получает 403)

## Проверка
- `tests/run.php` на PHP 8.2/MySQL 8.0: 166 групп; EventLog list — 4 unit, 3 MySQL и 1 real HTTP. Полный набор повторяется после интеграции develop перед PR.
- Production `GET /booking/api/v1/events` и AJAX `eventlog.list` возвращают `items/total/page/limit`; D7 order `TIMESTAMP DESC, ID DESC`, страницы 1–4 при 7 записях/limit=3 и одинаковые timestamps детерминированы.
- Operation/entity_type/entity_id/actor_id/date_from/date_to проверены отдельно и в комбинации. Границы `00:00:00` и `23:59:59` включены по МСК; actor_id=0 выбирает system.
- Некорректные operation/entity/ID/dates/range, page <= 0/overflow и limit вне 1–100 отклоняются. Beyond-range page возвращает пустые items с исходным total.
- Ответ содержит точные actor/entity поля, ISO timestamp +03:00 и декодированные old_data/new_data; `[redacted]` сохраняется. R1 получает 403 и AccessLog eventlog.list; R2 поддерживает прямые и nested AJAX filters.
- Регрессии: NsiController 20 (16 routes), AccessPolicy 8, AdminBoard PHP 3, NsiPanel PHP 3, BookingForm PHP 5; JS 90/90. PHP lint и `git diff --check` без ошибок.
- OQ-3 CSV/XLS отложен отдельно и не блокирует list; export route/action не добавлялись. HANDOFF.md и docs/test-cases не изменялись.
- Ограничение: реальные Bitrix 26.800.0/BX router/middleware не запускались; использованы D7 test doubles, настоящий MySQL 8.0 и встроенный PHP HTTP harness.

## Зависимости
- Зависит от: task-136
- Блокирует: task-138

## Связанные US
— (BP в проработке)
