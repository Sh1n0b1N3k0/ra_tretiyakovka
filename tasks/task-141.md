# [141] T-ACL-03: Скрытие/блокировка UI-элементов по роли

**Фича:** Права доступа  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать условный рендер компонентов на основе роли текущего пользователя: скрывать для R1 кнопки «Выдать», «Закрыть», ссылки на панель НСИ и журнал событий. Роль получать из API сессии Битрикс24 при инициализации.

## Технические детали
- Инициализация: `BX.ajax.runAction('enplus:auth.role')` → `{role: 'R1'|'R2'}` при загрузке страницы
- Скрытие: `document.querySelectorAll('[data-role-required="R2"]').forEach(el => el.hidden = true)` для R1
- Серверная защита: скрытие UI не заменяет проверку в T-ACL-02 (оба уровня обязательны)
- Атрибуты: `data-role-required='R2'` на кнопках Выдать/Закрыть/НСИ/Журнал

## Критерии готовности (Definition of Done)
- [x] R1 не видит кнопки Выдать, Закрыть, Отмена выдачи в UI
- [x] Ссылки на НСИ и Журнал отсутствуют в меню для R1
- [x] Скрытие происходит до рендера страницы (нет flash видимости)
- [x] Скрытие UI не является единственной защитой (T-ACL-02 обязателен)

## Проверка кодовой части
- `UiAccessService` вычисляет role/capabilities из `BookingAccessPolicy` на сервере и зарегистрирован через ServiceLocator. `auth.role` не требуется: нет сетевой задержки и flash по построению.
- booking.form PHP template выводит R2-ссылки Рабочее место/НСИ/Журнал только при соответствующих capabilities. У R1/anonymous в output нет `data-role-required="R2"`; собственные booking controls сохранены.
- admin.board получает safe JSON initial access. При отсутствии `admin_workspace` Vue root не создаётся, `adminList` и timers не запускаются. issue/cancel/close/unissue/unclose/create-for-other имеют отдельные server-provided capability conditions и `data-role-required="R2"`.
- R2-only admin.board/nsi.panel/eventlog components продолжают отклонять R1 с 403+AccessLog. BaseController и access middleware task-140 не изменялись.
- PHP Role UI: 3 группы (R1/R2/anonymous capability map, recursive menu handler, PHP conditional navigation). AdminBoard PHP 3/3, BookingForm 6/6; task-140 HTTP 3/3 — все 21 actions R1/R2/anonymous и AccessLog сохранены.
- Реальный встроенный Chromium + PHP server-render harness: R1/R2 menu/controls, R1 own booking, R2 create-for-other и actions, MutationObserver no-flash, protected API trace и console errors 0. Все 8 существующих AdminBoard DOM-сценариев также пройдены.
- `tests/run.php`: 119 unit-групп; JS 107/107 (AdminBoard 41/41). EventLog PHP 3/3, NsiPanel 3/3, NsiController 21/21, AccessPolicy 8/8. PHP lint и `git diff --check` пройдены.
- После интеграции task-114/128 (`0179e77`): 124 unit-группы, JS 112/112, BookingMy PHP 3/3 и browser DOM пройдены; access matrix расширена до 24 actions (`calcDeadline`, `reset`, `myList`), HTTP 3/3 = 72 запроса. R1/R2 no-flash browser повторены, чужие изменения сохранены.
- HANDOFF.md, docs/test-cases и task-139 не изменялись. Task-139 остаётся `Blocked`: реальные серверные группы не настраивались.
- Ограничение: реальные группы и страница ядра 26.800.0 не запускались; использованы component/Engine test doubles, PHP template server render и браузерные BX mocks. MySQL integration пропущена без DSN.

## Зависимости
- Зависит от: task-140
- Блокирует: —

## Связанные US
US-0118
