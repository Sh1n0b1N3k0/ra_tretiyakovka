# [104] T-NSI-05: UI ручного управления закрытыми датами

**Фича:** НСИ  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Добавить в панель НСИ блок управления закрытыми датами: компонент-календарь для добавления/удаления дат, список текущих закрытых дат с кнопкой удаления. Все операции требуют подтверждения. После сохранения матрица доступности на странице бронирования обновляется.

## Технические детали
- Компонент: секция в `/local/components/enplus/nsi.panel/`
- AJAX: `BX.ajax.runAction('enplus:nsi.closeddate.add', {data: {date}})` и `.delete`
- Datepicker: `BX.calendar` (встроенный Bitrix) для выбора даты
- Confirm dialog: `BX.confirm()` перед удалением
- Влияние на матрицу: закрытые даты кэшируются в localStorage, сброс при изменении

## Критерии готовности (Definition of Done)
- [x] Добавление закрытой даты блокирует её для бронирования немедленно
- [x] Удаление закрытой даты делает её снова доступной
- [x] Confirm-диалог показывается перед каждой операцией удаления
- [x] Список закрытых дат сортирован по дате ASC

## Проверка
- `tests/Unit/NsiControllerTest.php`: 13 PHP-тестов пройдены, включая R2 add/delete, идемпотентность, ASC, R1/403 и связку add/delete → `AvailabilityService` (`closed/0` → `available`).
- `tests/Unit/NsiPanelComponentTest.php`: 3 PHP-теста компонента и шаблона пройдены.
- `tests/Unit/NsiPanel/script.test.js` и `closed-dates.test.js`: 13 JS-тестов пройдены, включая confirm, ошибки, `BX.calendar` и выборочный сброс localStorage.
- `tests/Unit/NsiPanel/closed-dates-ui.html`: браузерный DOM-сценарий Chrome пройден для add/delete confirmations, ASC и сброса кэша матрицы; ошибок и предупреждений консоли нет.
- После интеграции task-108/task-110: `tests/Unit/BookingFormComponentTest.php` — 4 теста; объединённый JS-прогон — 27 тестов.
- Регрессии `tests/run.php`: 25 тестовых групп booking/availability/validation пройдены; MySQL integration test пропущен без `TEST_MYSQL_DSN`.
- Связанные тест-кейсы: TC-1402, TC-0202.
- Ограничение: реальное ядро Битрикс в окружении отсутствует. D7/R2/AvailabilityService проверены на test doubles; браузерный сценарий использует настоящий Vue 2.6 DOM, но моки `BX.ajax`, `BX.confirm` и `BX.calendar`. Интеграционный QA на странице Битрикс не выполнялся.

## Зависимости
- Зависит от: task-103
- Блокирует: —

## Связанные US
US-0114
