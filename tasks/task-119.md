# [119] T-ADM-03: SLA-маркировка заявок >24 ч в колонке «Новые»

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать визуальное выделение заявок в колонке «Новые», где `CREATED_AT` < now() − 24ч: оранжевая рамка, иконка часов, текст «>24 ч». Вычисление на фронте при рендере, обновление каждые 5 минут.

## Технические детали
- Вычисление в JS: `(Date.now() - new Date(booking.createdAt)) / 3600000 > 24`
- CSS: `.sla-overdue { border: 2px solid #f97316; }` на карточке
- Таймер обновления: `setInterval(() => rerenderColumn('new'), 300000)` (5 мин)
- Данные: `CREATED_AT` включён в ответ `enplus:booking.adminList`
- Иконка: SVG-часы или `BX.UI.Icon` с классом `.sla-icon`

## Критерии готовности (Definition of Done)
- [x] Карточки старше 24ч имеют оранжевую рамку и иконку ⏱
- [x] Карточки новее 24ч не имеют SLA-маркировки
- [x] Маркировка обновляется каждые 5 минут без перезагрузки
- [x] После выдачи/отмены маркировка снимается вместе с карточкой

## Проверка
- `AdminBoardService`: adminList дополнен `server_time`, `createdAt` и начальным `is_sla_overdue`; PHP/MySQL-проверки подтверждают +03:00 и SLA только для new.
- `tests/Unit/AdminBoard/sla.test.js`: 4 fake-clock/fake-timer теста — 24:00:01, ровно 24:00:00, 23:55:01, server offset, 300000 мс, отсутствие дублей, timer cleanup, createdAt alias и точный CSS.
- `tests/Unit/AdminBoard/sla-ui.html`: реальный Vue DOM-сценарий пройден — начальные границы, orange `2px #f97316`, доступные SVG/`>24 ч`, обновление через 5 минут без reload, issue/cancel cleanup; консоль чистая.
- `tests/Unit/AdminBoard/ui.html`: исходный admin.board browser regression (sorting/issue/close/cancel/errors) повторно пройден с чистой консолью.
- `tests/Unit/AdminBoard/script.test.js` + `sla.test.js`: 12/12; объединённый admin.board + остальные JS — 49/49.
- Полный `tests/run.php` на настоящем MySQL 8.0 после интеграции task-124: 110 групп пройдено; временный контейнер удалён. PHP lint и AdminBoard component PHP 3/3 пройдены.
- Связанные тест-кейсы: TC-1003, TC-2201, TC-2202.
- Ограничение: браузерные сценарии используют настоящий Vue 2.6 DOM, но mock BX и управляемые clock/interval. PHP test doubles заменяют ядро; реальные Bitrix middleware/D7/ServiceLocator и страница 26.800.0 не запускались.
- Return-today/overdue и unissue UI параллельных задач не реализовывались.

## Зависимости
- Зависит от: task-117
- Блокирует: —

## Связанные US
US-0122
