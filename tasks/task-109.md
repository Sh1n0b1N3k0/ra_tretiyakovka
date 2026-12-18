# [109] T-BRN-03: Форма бронирования: выбор дат, количества, расчёт срока

**Фича:** Бронирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать форму с выбором диапазона дат в матрице, полем количества с валидацией в реальном времени, отображением рассчитанного срока возврата до подтверждения. Добавить предупреждение о закрытых датах внутри диапазона (ответ заказчика №2 — V-04). Таймер обратного отсчёта 30 минут на незавершённую форму.

## Технические детали
- Компонент: секция в `/local/components/enplus/booking.form/`
- Срок возврата: AJAX к `enplus:booking.calcDeadline` → ближайший рабочий день
- V-04 предупреждение: проверка ClosedDate в выбранном диапазоне, `BX.message()` банер
- Countdown-таймер: `setInterval(1000)` с localStorage timestamp старта
- Сброс формы: при истечении 30 мин → `BX.ajax.runAction('enplus:booking.reset')`
- Кнопка «Забронировать»: `disabled=true` до заполнения обязательных полей

## Критерии готовности (Definition of Done)
- [x] Срок возврата отображается до подтверждения и соответствует правилам C-01..C-03
- [x] Видимый таймер из Option limit_form_timeout сбрасывает форму по истечении через booking.reset
- [x] V-04 предупреждение показывается при закрытой дате внутри диапазона и не блокирует продолжение
- [x] Кнопка «Забронировать» недоступна при невалидном qty/датах/T+7/активной брони; серверные запреты сохранены

## Проверка

- После интеграции task-127/140 (`6c74370`) и перевода calcDeadline/reset на единый access middleware: `php tests/run.php` на MySQL 8.0 — 179 групп passed; объединённый JS — 103 passed.
- Production calcDeadline: пятница + выходные + ClosedDate 21.12 даёт return_date=22.12 до подтверждения; реальный HTTP и browser API сценарии пройдены.
- Countdown берёт limit_form_timeout из Option (тест 900/2 сек, без hardcode 1800), видим каждую секунду; localStorage key содержит userId и стабильный formKey. Истечение вызывает booking.reset только с form_key, очищает даты/qty/timestamp и блокирует submit.
- booking.reset и BookingAgent.resetExpired не отменяют new/чужие/подтверждённые брони; DB snapshots до/после совпадают в unit и real HTTP. Session draft очищается только для текущего пользователя/формы.
- V-04: закрытая внутренняя дата даёт видимый warning и enabled submit; закрытая/недоступная граница запрещена, insufficient внутри диапазона блокирует. Прежний task-108 DOM обновлён под согласованное поведение.
- Active limit, qty, диапазон и T+7 блокируют кнопку с пояснением; create/update/validation запреты остаются на сервере.
- Реальный Chromium: complete (deadline/V04/active/timeout/reset), desktop, edit task-116 и mobile 375px touch task-142 — все passed; bodyScrollWidth=375, consoleErrors=0, старый edit резерв и old/new confirmation сохранены.
- Регрессии: BookingForm PHP 6, NsiPanel/AdminBoard 3/3, NsiController 21, AccessPolicy 8; access/mail/event/archive/update/concurrency наборы пройдены. task-108 не разблокировался.
- HTTP использует PHP built-in server/production services на MySQL; browser AJAX — управляемый mock. Реальное ядро Битрикса 26.800.0, CAgent, D7 ORM/CSRF/middleware не запускались; test doubles не являются QA ядра.

## Зависимости
- Зависит от: task-108, task-110
- Блокирует: task-114

## Связанные US
US-0101, US-0105
