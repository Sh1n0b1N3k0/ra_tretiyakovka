# [106] T-NSI-07: UI загрузки производственного календаря

**Фича:** НСИ  
**Тип:** FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Добавить в панель НСИ форму загрузки файла календаря (drag-and-drop или выбор файла). После загрузки показывать превью: список распознанных нерабочих дней, количество новых дат, конфликты с существующими. Кнопки «Применить» и «Отменить».

## Технические детали
- Компонент: секция в `/local/components/enplus/nsi.panel/`
- Drag-and-drop: `addEventListener('dragover')` / `'drop'` на dropzone-элемент
- Загрузка: `FormData` + `BX.ajax.runAction('enplus:nsi.calendar.upload')`
- Превью: список дат в таблице; новые — зелёные, дубли — серые
- Прогресс: `XMLHttpRequest.upload.onprogress` с анимированным прогрессбаром

## Критерии готовности (Definition of Done)
- [x] Drag-and-drop принимает .xml, .json, .ics файлы
- [x] Превью показывает корректное разделение новых / существующих дат
- [x] Кнопка «Применить» недоступна до завершения парсинга
- [x] После применения список закрытых дат в панели обновляется без перезагрузки

## Проверка
- `tests/Unit/NsiControllerTest.php`: 16 PHP-тестов, включая production preview/apply, R2/403 и TC-2002.
- `tests/Unit/NsiPanel/calendar-import.test.js`: 10 тестов drop/input, XML/JSON/ICS, progress, preview, Apply disabled, Cancel, apply, повторного apply и ошибок.
- `tests/Unit/NsiPanel/calendar-import-ui.html`: реальный браузерный Vue DOM-сценарий пройден: progress 40%, preview 5/3/2 без записей, Cancel, Apply, обновление списка до 5 дат, повторный Apply без дублей и ошибки; консоль чистая.
- Регрессии: AccessPolicy — 8, NsiPanel PHP — 3, BookingForm PHP — 4, объединённый JS — 37, `tests/run.php` — 36 групп booking/availability/validation/reservation/calendar.
- MySQL integration tests пропущены без `TEST_MYSQL_DSN`.
- Связанные тест-кейсы: TC-2001, TC-2002, TC-2003, TC-2004. Backend XML/JSON/iCal и идемпотентность проверены; UI-часть дополнительно покрыта DOM/JS-сценариями.
- Для TC-2002 transport assertion с точным HTTP-статусом и машинным `errors[].code` остаётся `Blocked` согласно тест-кейсу; UI/DB-часть ошибки проверена без назначения несуществующего кода.
- Ограничение: браузерный сценарий использует настоящий Vue 2.6 DOM, File и FormData, но mock XMLHttpRequest. PHP-тесты используют test doubles ядра. Реальные multipart middleware, CSRF, D7 ORM и HTTP-страница Битрикс 26.800.0 не запускались; интеграционный QA не выполнялся.

## Зависимости
- Зависит от: task-105
- Блокирует: —

## Связанные US
US-0120
