# [100] T-NSI-01: Модель данных: таблица остатков карт по датам

**Фича:** НСИ  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Спроектировать и создать схему БД для хранения данных о промо-картах. Реализовать ORM-сущности D7: `CardStock` (дата, всего, доступно, зарезервировано), `ClosedDate` (нерабочие даты), `BookingLimit` (параметры L-01..L-07). Написать миграции и агент установки таблиц в `install/db/`. Добавить индексы на поле даты и диапазон для производительных запросов.

## Технические детали
- Платформа: 1С-Битрикс 26.800.0, D7/ORM
- Класс: `\Bitrix\Main\ORM\Data\DataManager` (базовый для CardStockTable, ClosedDateTable)
- Файлы: `lib/model/cardstock.php`, `lib/model/closeddate.php`, `lib/model/bookinglimit.php`
- Установка: `install/db/mysql/install.sql`, агент в `install/index.php::DoInstall()`
- Индексы: `DATE` (eq), `(DATE, AVAILABLE)` (range-запросы матрицы)

## Критерии готовности (Definition of Done)
- [ ] Созданы файлы ORM-сущностей в `lib/model/`
- [ ] SQL-скрипты в `install/db/mysql/install.sql` и `uninstall.sql`
- [ ] Таблицы создаются при установке модуля без ошибок
- [ ] Поля соответствуют схеме: DATE, TOTAL, AVAILABLE, RESERVED для CardStock
- [ ] Индексы проверены через EXPLAIN на запросе диапазона дат

## Зависимости
- Зависит от: —
- Блокирует: task-101, task-102, task-105

## Связанные US
US-0114
