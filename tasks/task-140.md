# [140] T-ACL-02: Middleware проверки прав + фиксация несанкционированных запросов

**Фича:** Права доступа  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Добавить серверный middleware для всех защищённых эндпоинтов: проверять роль пользователя из сессии Битрикс24, при несоответствии — 403 Forbidden. Несанкционированные запросы фиксировать в таблице `access_log`.

## Технические детали
- Middleware: переопределить `configureActions()` в базовом контроллере `lib/controller/base.php`
- Проверка: `AccessController::getInstance($userId)->check(new $ruleClass())` перед каждым action
- access_log таблица: `AccessLogTable` (USER_ID, ENDPOINT, TIMESTAMP_MSK, IP, USER_AGENT)
- HTTP 403: `throw new AccessDeniedException()` → Bitrix обработает как 403
- Лог: только несанкционированные попытки (не каждый запрос)

## Критерии готовности (Definition of Done)
- [x] R1 получает 403 при попытке доступа к admin/nsi/log эндпоинтам
- [x] Попытка фиксируется в access_log с timestamp МСК + user_id + endpoint + IP
- [x] R2 проходит проверку без ошибок
- [x] Middleware применяется ко всем action-методам контроллеров

## Проверка кодовой части
- `BaseController::configureActions()` финальный: Reflection сверяет все public `*Action` с картой permissions, неизвестные/отсутствующие permissions и неучтённые actions дают secure default `LogicException`. Наследуемая карта проверена отдельно.
- `Controller\Filter\Access` выполняется до action и до Authentication, чтобы anonymous получил 403 с AccessLog. Authentication/HTTP/CSRF сохранены; идемпотентный guard в начале actions защищает прямые REST-style вызовы без повторной проверки/логирования после prefilter.
- Единая матрица 21 action: admin 5, booking 4, NSI 9, availability 1, eventlog 1, user 1. Дубли `requireR2/requireAccess` и повторное логирование удалены. NSI read использует `NSI_VIEW`, write — `NSI_EDIT`.
- R1 create/cancel/update own и availability сохранены; create-for-other и foreign cancel/update используют второй permission check. Существующие ownership/остатки/transaction regressions прошли.
- Parameterized unit: 7 новых групп, R2/R1/anonymous по всем actions, direct REST-style anonymous по всем actions, поля USER_ID/ENDPOINT/LOG_TIME MSK/IP/USER_AGENT, ровно один denied log и ноль success logs, secure default и anti-double.
- HTTP harness `tests/Unit/AccessMiddlewareHttpTest.php`: 3/3 группы, 63 запроса (21 × R2/R1/anonymous); denied останавливается до `action_reached`, успешные запросы не логируются.
- `tests/run.php`: 111 unit-групп; JS 98/98. EventLog PHP 3/3, AdminBoard 3/3, NsiPanel 3/3, BookingForm 5/5, NsiController 20/20, AccessPolicy 8/8. PHP lint всех tracked/new PHP и `git diff --check` пройдены.
- После интеграции параллельного task-127 (`d4e941f`): 114 unit-групп, NsiController 21/21, JS 98/98, HTTP 3/3 и все component/access suites повторно пройдены; mail-изменения task-127 сохранены.
- HANDOFF.md, docs/test-cases и task-139 не изменялись. Task-139 остаётся `Blocked`: реальные серверные группы не настраивались.
- Ограничение: реальные группы и Bitrix Engine middleware ядра 26.800.0 не запускались; HTTP/unit используют доступные Engine/D7 test doubles. MySQL integration пропущена без DSN.

## Зависимости
- Зависит от: task-139
- Блокирует: task-141

## Связанные US
US-0118
