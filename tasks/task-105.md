# [105] T-NSI-06: Парсер и импорт производственного календаря (XML / JSON / iCal)

**Фича:** НСИ  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Реализовать бэкенд-парсер для загрузки производственного календаря в трёх форматах. Нерабочие дни из файла автоматически добавляются как закрытые даты в таблицу `ClosedDate`. Дублирование дат не создаёт ошибок. Валидация формата файла с понятным сообщением при ошибке.

## Технические детали
- Парсеры: `lib/import/xmlcalendarparser.php`, `lib/import/jsoncalendarparser.php`, `lib/import/icalparser.php`
- XML-формат: Консультант+ (`<CalendarItem><Date>`, `<DayType>`)  
- iCal: библиотека `kigkonsult/icalcreator` или нативный парсинг `VCALENDAR/VEVENT`
- Запись: `ClosedDateTable::add(['DATE' => $date])` с `ON DUPLICATE KEY IGNORE`
- Загрузка файла: `$_FILES` через `\Bitrix\Main\Engine\Controller` action

## Критерии готовности (Definition of Done)
- [x] Корректный XML-файл импортирует все нерабочие дни без ошибок
- [x] Дублирование дат не вызывает исключений (ORM-проверка существующих + уникальный индекс)
- [x] Некорректный формат возвращает ошибку с текстом «Неподдерживаемый формат»
- [x] Ручные закрытые даты не удаляются при импорте

## Проверка
- `php tests/run.php` с MySQL 8.0: 49 групп, включая 6 calendar unit-групп и 2 MySQL-группы; XML, JSON и iCal проверены на реальных fixtures.
- TC-2001: preview 5 найдено / 3 новых / 2 существующих; apply добавил 3, повтор — 0; ручная дата сохранена, COUNT=COUNT(DISTINCT CLOSED_DATE).
- TC-2002: plain text, malformed XML/JSON/iCal и empty файл возвращают «Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal» без записей.
- `NsiControllerTest`: 16 тестов, включая R2 preview/apply, R1/403 + access log и upload filters.
- Регрессии: AccessPolicy 8, NsiPanel 3 PHP, BookingForm 4 PHP, JS 27; reservation/availability/performance наборы также пройдены.
- Ограничение: настоящие PHP 8.2/MySQL, но тестовые замены ядра Битрикса; реальные multipart middleware, D7 ORM, ServiceLocator и CSRF ядра 26.800.0 не запускались.

## Зависимости
- Зависит от: task-100
- Блокирует: task-106

## Связанные US
US-0120
