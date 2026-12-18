# [140] T-ACL-02: Middleware проверки прав + фиксация несанкционированных запросов

**Фича:** Права доступа  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Добавить серверный middleware для всех защищённых эндпоинтов: проверять роль пользователя из сессии Битрикс24, при несоответствии — 403 Forbidden. Несанкционированные запросы фиксировать в таблице `access_log`.

## Технические детали
- Middleware: переопределить `configureActions()` в базовом контроллере `lib/controller/base.php`
- Проверка: `AccessController::getInstance($userId)->check(new $ruleClass())` перед каждым action
- access_log таблица: `AccessLogTable` (USER_ID, ENDPOINT, TIMESTAMP_MSK, IP, USER_AGENT)
- HTTP 403: `throw new AccessDeniedException()` → Bitrix обработает как 403
- Лог: только несанкционированные попытки (не каждый запрос)

## Критерии готовности (Definition of Done)
- [ ] R1 получает 403 при попытке доступа к admin/nsi/log эндпоинтам
- [ ] Попытка фиксируется в access_log с timestamp МСК + user_id + endpoint + IP
- [ ] R2 проходит проверку без ошибок
- [ ] Middleware применяется ко всем action-методам контроллеров

## Зависимости
- Зависит от: task-139
- Блокирует: task-141

## Связанные US
US-0118
