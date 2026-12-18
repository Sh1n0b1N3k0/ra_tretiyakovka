# [114] T-BRN-08: Личный кабинет сотрудника: список активных броней

**Фича:** Бронирование  
**Тип:** BE+FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
BE: API списка броней текущего сотрудника, исключая статусы «Отменена» и «Закрыта». FE: компонент с таблицей/карточками броней: статус с цветовой индикацией, кнопка «Отменить» — активна только для «Новая».

## Технические детали
- BE — Контроллер: `lib/controller/booking.php`, action `myList`
- Запрос: `BookingTable::getList(['filter' => ['USER_ID' => $userId, '!STATUS' => ['cancelled','closed']]])`
- FE — Компонент: `/local/components/enplus/booking.my/`
- Кнопка «Отменить»: `disabled` если `STATUS != 'new'`; клик → `BX.ajax.runAction('enplus:booking.cancel')`
- Цвета статусов: new→синий, issued→жёлтый, overdue→красный

## Критерии готовности (Definition of Done)
- [x] Список показывает только активные new/issued текущего OWNER_ID; cancelled/closed/archived исключены
- [x] Список виден сразу при открытии страницы бронирования через server initial render
- [x] Кнопка «Отменить» активна только для статуса 'new'
- [x] После отмены карточка исчезает из списка без перезагрузки страницы

## Проверка

- `php tests/run.php` на MySQL 8.0 — 184 группы passed, включая 2 booking.my unit, 2 MySQL и real HTTP myList. Объединённый JS — 108 passed.
- TC-0601/0602: серверная выборка только OWNER_ID=current и STATUS IN(new,issued), DATE_FROM/ID ASC; чужие, cancelled/closed/archived исключены без изменения DB/остатков. Инициатор без ownership получает пустой myList.
- Поля: id/status/status_title, даты/return_date/card_qty, can_cancel, is_overdue, created_at/server_time с +03:00, initiator_id/owner_id. Добавлен production BookingViewOwnRule для middleware.
- OWNER_ID-aware cancel: владелец брони, созданной администратором с другим USER_ID, отменяет её и освобождает резерв; чужой R1 получает 403+AccessLog, защита инициатора и R2 fallback сохранены.
- Class-based booking.my имеет немедленный server render, Vue initial JSON, new/issued/overdue цвета, new-only cancel, confirm/error/anti-double, удаление карточки без reload и empty state; анонимный component 403+AccessLog.
- Реальный Chromium booking.my: immediate cards/colors/confirm/anti-double/no-reload/empty; booking.form complete, edit task-116 и mobile 375px touch task-142 также passed, consoleErrors=0.
- Регрессии: BookingForm/NsiPanel/AdminBoard PHP 6/3/3, AccessPolicy 8, NsiController 21; прежние MySQL/HTTP/concurrency наборы пройдены.
- HTTP использует PHP built-in server/production services на MySQL; browser AJAX — управляемый mock. Реальное ядро Битрикса 26.800.0, D7 ORM/CSRF/middleware не запускались; test doubles не являются QA ядра.

## Зависимости
- Зависит от: task-113, task-109
- Блокирует: —

## Связанные US
US-0106, US-0107
