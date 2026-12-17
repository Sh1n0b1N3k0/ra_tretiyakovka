# [121] T-ADM-05: Сортировка «Выдано» по сроку возврата + подсветка «сегодня»

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
В колонке «Выдано» реализовать сортировку карточек по полю `RETURN_DATE` ASC и красную подсветку карточек, у которых `RETURN_DATE` = сегодня по МСК.

## Технические детали
- Сортировка: в ответе `enplus:booking.adminList` поле `issued` → ORDER BY RETURN_DATE ASC
- Подсветка: в JS `booking.returnDate === todayMsk` → добавить класс `.return-today`
- CSS: `.return-today { border-left: 4px solid #dc3545; background: rgba(220,53,69,.06); }`
- Дата сегодня в МСК: `new Date(new Date().toLocaleString('en-US', {timeZone: 'Europe/Moscow'})).toDateString()`
- Обновление полночи: `setTimeout` до следующей полуночи МСК для перекраски

## Критерии готовности (Definition of Done)
- [x] Карточки в «Выдано» отсортированы по RETURN_DATE ASC
- [x] Карточки с RETURN_DATE = сегодня подсвечены красным
- [x] Подсветка меняется в полночь МСК без перезагрузки

## Проверка
- Серверная сортировка `issued RETURN_DATE ASC, ID ASC` в `AdminBoardService` не изменялась; AdminBoard PHP/MySQL-контракт остаётся прежним.
- `tests/Unit/AdminBoard/return-today.test.js`: 4 fake-clock/fake-timer теста — TC-1202 order 16→18→21, только today, 23:59:59→00:00:00 МСК, вчера/завтра, UTC−05 клиента, server offset, strict ISO, recursive timeout/cleanup и SLA compatibility.
- `tests/Unit/AdminBoard/return-today-ui.html`: реальный Vue DOM-сценарий с симулированным UTC−05 клиентом пройден — красная рамка/«Возврат сегодня» только у today, перекраска в полночь МСК без reload, стабильная сортировка и SLA new-карточки; консоль чистая.
- Browser regressions: `sla-ui.html` и исходный `ui.html` повторно пройдены.
- AdminBoard JS 16/16; объединённый JS после интеграции task-142 — 58/58, включая mobile BookingForm. Полный `tests/run.php` на настоящем MySQL 8.0: 110 групп пройдено, включая 73 unit-группы; временный контейнер удалён.
- PHP lint, AdminBoard component PHP 3/3, NsiController 16, AccessPolicy 8, NsiPanel PHP 3, BookingForm PHP 4 пройдены.
- Связанный тест-кейс: TC-1202.
- Ограничение: браузерные сценарии используют настоящий Vue 2.6 DOM, но mock BX и управляемые clock/timeout; часовой пояс клиента в fixture симулируется как UTC−05. Реальная страница и middleware ядра 26.800.0 не запускались.
- Overdue badge, unissue и unclose UI других задач не реализовывались.

## Зависимости
- Зависит от: task-117
- Блокирует: —

## Связанные US
US-0112
