# [121] T-ADM-05: Сортировка «Выдано» по сроку возврата + подсветка «сегодня»

**Фича:** Администрирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
В колонке «Выдано» реализовать сортировку карточек по полю `RETURN_DATE` ASC и красную подсветку карточек, у которых `RETURN_DATE` = сегодня по МСК.

## Технические детали
- Сортировка: в ответе `enplus:booking.adminList` поле `issued` → ORDER BY RETURN_DATE ASC
- Подсветка: в JS `booking.returnDate === todayMsk` → добавить класс `.return-today`
- CSS: `.return-today { border-left: 4px solid #dc3545; background: rgba(220,53,69,.06); }`
- Дата сегодня в МСК: `new Date(new Date().toLocaleString('en-US', {timeZone: 'Europe/Moscow'})).toDateString()`
- Обновление полночи: `setTimeout` до следующей полуночи МСК для перекраски

## Критерии готовности (Definition of Done)
- [ ] Карточки в «Выдано» отсортированы по RETURN_DATE ASC
- [ ] Карточки с RETURN_DATE = сегодня подсвечены красным
- [ ] Подсветка меняется в полночь МСК без перезагрузки

## Зависимости
- Зависит от: task-117
- Блокирует: —

## Связанные US
US-0112
