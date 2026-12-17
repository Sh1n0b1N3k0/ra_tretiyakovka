# [123] T-ADM-07: Кнопка «Отмена выдачи» в колонке «Выдано»

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Добавить кнопку «Отмена выдачи» на карточку в колонке «Выдано» рабочего места администратора. При нажатии — модальное подтверждение. После подтверждения — API-вызов, карточка перемещается в «Новые» без перезагрузки.

## Технические детали
- FE: добавить кнопку в шаблон карточки в `/local/components/enplus/admin.board/`
- Confirm: `BX.confirm({message: 'Вернуть заявку в «Новые»?', onYes: () => runUnissue()})` или кастомный диалог
- AJAX: `BX.ajax.runAction('enplus:booking.unissue', {id})` → перерендер обеих колонок
- Кнопка видна только в колонке 'issued', только для R2

## Критерии готовности (Definition of Done)
- [x] Кнопка «Отмена выдачи» видна на каждой карточке в «Выдано»
- [x] Confirm-диалог показывается перед выполнением
- [x] После подтверждения карточка переходит в «Новые» без перезагрузки

## Проверка
- Используется существующий production `enplus:admin.unissue`; alias `booking.unissue` из текста задачи не добавлялся. PHP/backend изменений не потребовалось.
- `tests/Unit/AdminBoard/unissue.test.js`: 4 теста — exact confirm и cancel без API, production action, anti-double, adminList refresh в new, error без refresh, issued-only button и отсутствие unclose.
- `tests/Unit/AdminBoard/unissue-ui.html`: реальный Vue DOM-сценарий пройден — confirm/cancel, success refresh в new, anti-double, WRONG_STATUS без перемещения, отсутствие кнопки в new, сохранение дат/количества и снятие return-today/overdue после перехода; консоль чистая.
- Browser regressions: overdue, return-today, SLA и исходный admin.board сценарии повторно пройдены.
- AdminBoard JS 24/24; объединённый JS 66/66. `tests/run.php`: 73 unit-группы, включая production unissue, WRONG_STATUS, stock preservation и R2/R1 backend наборы; MySQL integration в этом прогоне пропущен без DSN.
- PHP lint, AdminBoard component PHP 3/3, NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4 пройдены.
- Связанные тест-кейсы: TC-1101 (UI/refresh часть и сохранение параметров), TC-1102 (нет кнопки в new; прямой серверный WRONG_STATUS покрыт существующим backend набором).
- Ограничение: браузерные сценарии используют настоящий Vue 2.6 DOM, но mock BX. Реальная страница и middleware ядра 26.800.0 не запускались.
- Unclose и mobile UI других задач не добавлялись.

## Зависимости
- Зависит от: task-122, task-117
- Блокирует: —

## Связанные US
US-0111
