# [133] T-OVD-02: Визуальная маркировка просроченных заявок в «Выдано»

**Фича:** Контроль просрочки  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать визуальную маркировку карточек с `IS_OVERDUE = true` в колонке «Выдано»: красный бейдж «Просрочена», дата просрочки. Маркировка обновляется при перезагрузке данных.

## Технические детали
- Данные: `IS_OVERDUE` и `RETURN_DATE` включены в ответ `enplus:booking.adminList`
- CSS: `.overdue-badge { background: #fee2e2; color: #991b1b; border-radius: 4px; padding: 2px 8px; }`
- Рендер: в шаблоне карточки `if (booking.isOverdue) { добавить бейдж }`
- Обновление: при вызове `rerenderColumn('issued')` после любого действия

## Критерии готовности (Definition of Done)
- [x] Карточки с IS_OVERDUE='Y' отображают красный бейдж «Просрочена»
- [x] Дата просрочки (RETURN_DATE) видна на карточке
- [x] Маркировка снимается после закрытия брони

## Проверка
- `AdminBoardService`: D7 select дополнен `IS_OVERDUE`; adminList возвращает `is_overdue`/`isOverdue` без изменения CardStock. PHP unit и MySQL подтверждают Y/N normalization и неизменные сортировки.
- `tests/Unit/AdminBoard/overdue.test.js`: 4 теста — только issued Y/boolean, return-today + overdue одновременно, независимость SLA, close→adminList refresh и удаление badge condition, accessible markup/CSS.
- `tests/Unit/AdminBoard/overdue-ui.html`: реальный Vue DOM-сценарий пройден — красный бейдж и RETURN_DATE только у issued overdue, return-today + overdue, SLA new, close→done без badge и без reload; консоль чистая.
- Browser regressions: return-today, SLA и исходный admin.board сценарии повторно пройдены.
- AdminBoard JS 20/20; объединённый JS 62/62. `tests/run.php` на настоящем MySQL 8.0: 110 групп пройдено, включая 73 unit и production close/overdue/HTTP/performance наборы; временный контейнер удалён.
- PHP lint, AdminBoard component PHP 3/3, NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4 пройдены.
- Связанный тест-кейс: TC-1501 (UI/adminList/close части; выставление IS_OVERDUE агентом и неизменность остатков покрыты существующим OverdueAgent набором).
- Ограничение: браузерные сценарии используют настоящий Vue 2.6 DOM, но mock BX. PHP test doubles заменяют ядро; реальные Bitrix middleware/D7/ServiceLocator и страница 26.800.0 не запускались.

## Зависимости
- Зависит от: task-132, task-117
- Блокирует: —

## Связанные US
US-0115
