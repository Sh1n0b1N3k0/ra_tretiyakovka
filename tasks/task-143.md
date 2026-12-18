# [143] T-MOB-02: Адаптивная вёрстка личного кабинета сотрудника (<768px)

**Фича:** Мобильная адаптация  
**Тип:** FE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** Done

## Описание
Переработать список броней в личном кабинете для мобильного экрана: карточечный вид вместо таблицы, кнопка «Отменить» крупная и удобная для тапа.

## Технические детали
- Breakpoint: `@media (max-width: 767px)`
- Карточечный вид: `display: flex; flex-direction: column` вместо таблицы
- Кнопка: `min-height: 44px; width: 100%; font-size: 16px`
- Пустое состояние: текст «Нет активных броней» с подсказкой

## Критерии готовности (Definition of Done)
- [x] Список броней отображается в карточечном виде на 375px
- [x] Кнопка «Отменить» имеет min-height 44px, font-size 16px и full-width touch target
- [x] Пустое состояние показывает «Нет активных броней» и подсказку для создания брони

## Проверка

- Реальный встроенный Chromium 375×812, mobile:true/touch:true/DPR2: flex-direction column cards, `bodyScrollWidth=375` и document без overflow; full-width cancel с computed min-height≥44px/font16; empty title+hint; status colors, confirm/anti-double/delete-without-reload; consoleErrors=0.
- Desktop Chromium `tests/Unit/BookingMy/ui.html`: immediate cards, new/issued/overdue, new-only cancel, confirm/error/anti-double/no-reload/empty — passed. Desktop layout и R2/task-141 elements не изменялись.
- `node --test tests/Unit/BookingMy/script.test.js`: 7 passed; объединённый JS — 114 passed. Проверены empty semantics, mobile CSS, focus-visible и прежний owner/cancel behavior.
- `php tests/Unit/BookingMyComponentTest.php`: 3 passed; server fallback содержит «Нет активных броней» и подсказку. `php tests/run.php`: 124 unit-группы; BookingForm/NsiPanel/AdminBoard PHP 6/3/3, AccessPolicy 8.
- Физическое устройство не требуется DoD; эмуляция использована только для Chromium mobile. Реальное ядро Битрикса не запускалось, browser AJAX управляется mock; MySQL не запускался для FE-only изменения.

## Зависимости
- Зависит от: —
- Блокирует: —

## Связанные US
— (BP в проработке)
