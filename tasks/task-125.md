# [125] T-ADM-09: Кнопка «Отмена закрытия» в колонке «Готово или отмена»

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** Done

## Описание
Добавить кнопку «Отмена закрытия» на карточки со статусом «Закрыта» в колонке «Готово или отмена». Скрыта для карточек «Отменена сотрудником». При нажатии — модальное подтверждение. Доступно только R2.

## Технические детали
- FE: условный рендер кнопки `v-if='booking.status === "closed"'` (или аналог без Vue)
- Confirm: `BX.confirm({message: 'Вернуть в «Выдано»?', onYes: () => runUnclose()})` 
- AJAX: `BX.ajax.runAction('enplus:admin.unclose', {id})` → перерендер
- Кнопка скрыта для STATUS='cancelled' (проверка через `booking.status`)

## Критерии готовности (Definition of Done)
- [x] Кнопка «Отмена закрытия» видна для STATUS='closed'
- [x] Кнопка НЕ видна для STATUS='cancelled'
- [x] Confirm-диалог показывается перед выполнением
- [x] После подтверждения карточка переходит в «Выдано»

## Проверка
- 4 новых JS unit-теста `tests/Unit/AdminBoard/unclose.test.js`: confirm/cancel, production action `enplus:admin.unclose`, защита от повторного запуска, refresh и восстановление `return-today`/`overdue` по данным сервера, ошибка без refresh, ограничение closed-only/cancelled.
- Реальный Vue 2.6 DOM со mock BX: 6 браузерных сценариев (`unclose`, `unissue`, `overdue`, `return-today`, SLA, исходный `admin.board`), ошибок в консоли нет.
- AdminBoard JS: 28/28; объединённый JS: 70/70.
- `tests/run.php`: 73 unit-группы, включая TC-1301/TC-1302 и backend-проверки `WRONG_STATUS`/`OPERATION_NOT_ALLOWED`, восстановления резерва и R2/R1. MySQL integration пропущена без DSN.
- PHP: AdminBoard 3/3, NsiController 19/19, AccessPolicy 8/8, NsiPanel 3/3, BookingForm 4/4; lint всех tracked/new PHP пройден.
- TC-1301: подтверждение, refresh и переход closed → issued проверены на UI; TC-1302: кнопка для cancelled отсутствует. Серверные ошибки и восстановление резерва покрыты существующим backend-набором.
- Ограничение проверки: браузерные сценарии используют настоящий Vue DOM и mock BX; реальная страница и middleware ядра 26.800.0 не запускались.

## Зависимости
- Зависит от: task-124
- Блокирует: —

## Связанные US
US-0113
