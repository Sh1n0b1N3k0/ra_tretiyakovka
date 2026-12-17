# [115] T-BRN-09: Оформление брони администратором за сотрудника

**Фича:** Бронирование  
**Тип:** BE+FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
BE: расширение endpoint создания брони полем `owner_id` (сотрудник-владелец). Поиск сотрудника через API Битрикс24 по ФИО/подразделению. FE: вкладка «Забронировать за сотрудника» в рабочем месте администратора с autocomplete-поиском.

## Технические детали
- BE — поле `OWNER_ID` в BookingTable (отдельно от `USER_ID` = инициатор)
- Поиск сотрудников: `\CUser::GetList()` с фильтром по `NAME LIKE '%...%'`
- Fallback: поле ручного ввода ФИО+email если API оргструктуры недоступен
- FE — Autocomplete: `BX.ajax.runAction('enplus:user.search', {q})` с debounce 400 мс
- Уведомления T-01..T-03: отправляются на email `OWNER_ID` (не инициатора)

## Критерии готовности (Definition of Done)
- [x] В карточке заявки OWNER_ID ≠ USER_ID различимы (поля «Владелец» и «Инициатор»)
- [x] Autocomplete возвращает результаты за < 500 мс
- [x] Уведомления уходят владельцу, а не инициатору (тест: check email recipient)
- [x] При недоступности API поиска — поля ручного ввода доступны (fallback)

## Проверка
- `php tests/run.php` с MySQL 8.0: 117 групп, включая 4 employee unit, 2 MySQL и реальную HTTP user.search/owner-create группу.
- Production user.search: 20 HTTP-запросов average=4.651 мс, max=6.590 мс при лимите 500 мс; R2 успешен, R1 403 + user.search AccessLog.
- OWNER_ID=200/USER_ID=100 подтверждены в response, MySQL и AdminBoardService; владелец/инициатор имена и email различимы. Active-check выполняется по OWNER_ID.
- T-01/T-02 recipient всегда owner@example.com, не admin@example.com при USER_ID≠OWNER_ID; NotificationAgent продолжает выбирать OWNER_ID для совместимости T-03.
- JS: debounce ровно 400 мс, timeout/5xx fallback, empty/403 без fallback, numeric owner_id submit. Реальный Vue browser DOM PASS для autocomplete/create/manual fallback без лишнего submit.
- Миграция не требуется: канонический create принимает числовой owner_id; ручной fallback TC-0902 не создаёт пользователя или бронь и не подставляет email в OWNER_ID.
- Ограничение: реальные Bitrix24 orgstructure/AD, b_user и доставка почты не запускались; D7 UserTable, доступ и mail recipient проверены test doubles на настоящих HTTP/MySQL.

## Зависимости
- Зависит от: task-111
- Блокирует: task-116

## Связанные US
US-0109
