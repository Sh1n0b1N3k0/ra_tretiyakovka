# [117] T-ADM-01: Кастомный UI рабочего места: 3-колоночная доска

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать страницу администратора с тремя колонками: «Новые» (сортировка по дате начала ASC, кнопки «Выдать»/«Отменить»), «Выдано» (сортировка по дате возврата ASC), «Готово или отмена». Кастомный компонент без использования стандартного Канбана Битрикс24. Данные обновляются без перезагрузки страницы при выполнении любого действия.

## Технические детали
- Компонент: `/local/components/enplus/admin.board/`
- Данные: `BX.ajax.runAction('enplus:booking.adminList')` при загрузке и после каждого действия
- Колонки: три контейнера `.board-col` с `data-status='new|issued|done'`
- Сортировка: `Новые` по `DATE_FROM ASC`, `Выдано` по `RETURN_DATE ASC`
- Действия: `BX.ajax.runAction('enplus:booking.issue|close|cancel')` → перерендер колонки
- Без Канбана: не использовать `BXKanban` / `BX.Kanban.View`

## Критерии готовности (Definition of Done)
- [x] Три колонки отображаются с корректными данными и сортировкой
- [x] После нажатия «Выдать» карточка перемещается в «Выдано» без перезагрузки страницы
- [x] Кастомный UI не использует компонент Bitrix Kanban (проверка исходников)
- [x] Страница недоступна для R1 (HTTP 403)

## Проверка
- `tests/Unit/AdminBoardTest.php`: 2 группы — D7 new DATE_FROM ASC, issued RETURN_DATE ASC, done UPDATED_AT DESC, полные owner/initiator/date/card fields, `booking.adminList` R2 и R1/403/AccessLog.
- `tests/Unit/AdminBoardComponentTest.php`: 3 PHP-теста R2 page, R1/403/AccessLog и class-based template.
- `tests/Integration/AdminBoardMySqlTest.php`: MySQL D7 sorting + UserTable enrichment пройдены.
- `tests/Unit/AdminBoard/script.test.js`: 8 JS-тестов adminList, сортировок, issue/close/cancel, confirm, anti-double, action/refresh/list errors и отсутствия out-of-scope UI.
- `tests/Unit/AdminBoard/ui.html`: реальный Vue DOM-сценарий Chrome пройден — три колонки, полные карточки, сортировки, issue/close/cancel без reload, disabled/anti-double и WRONG_STATUS без перемещения; консоль чистая.
- Полный `tests/run.php` на настоящем MySQL 8.0 после интеграции task-132: 97 групп пройдено, включая production issue/close/cancel HTTP/DB, overdue и concurrency/performance регрессии. Временный MySQL-контейнер удалён.
- Дополнительные регрессии: NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4, объединённый JS 45.
- Связанные тест-кейсы: TC-1001, TC-1002, TC-1201; R2/R1 части также связаны с TC-1801/TC-1802.
- Ограничение: браузерный сценарий использует настоящий Vue 2.6 DOM, но mock `BX.ajax`/`BX.confirm`. PHP test doubles заменяют ядро; реальные Bitrix AJAX middleware, D7, ServiceLocator и страница 26.800.0 не запускались. Интеграционный QA ядра не выполнялся.
- SLA task-119, подсветка task-121 и unissue UI Phase 2 намеренно не добавлялись.

## Зависимости
- Зависит от: task-111, task-118, task-120
- Блокирует: task-119, task-121, task-123, task-133

## Связанные US
US-0110, US-0112, US-0122
