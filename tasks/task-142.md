# [142] T-MOB-01: Адаптивная вёрстка страницы бронирования (<768px)

**Фича:** Мобильная адаптация  
**Тип:** FE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** Blocked

## Описание
Переработать макет страницы бронирования для экранов шириной 375–767px: матрица-календарь — горизонтальный скролл или компактный вид, форма — вертикальное расположение полей. Вся интерактивность должна работать на тач-устройствах.

## Технические детали
- Breakpoint: `@media (max-width: 767px)` в CSS компонента
- Матрица: `overflow-x: scroll; white-space: nowrap` или переключение на недельный вид
- Тач: заменить hover-события на touch-события (`touchstart`/`touchend`), `cursor: default`
- Минимальный размер тапа: `min-height: 44px; min-width: 44px` для всех кликабельных элементов
- Верификация: DevTools Mobile + реальный iPhone 375px

## Критерии готовности (Definition of Done)
- [ ] Страница на реальном iPhone 375px: Chromium mobile 375px прошёл без horizontal body scroll; физический iPhone недоступен
- [x] Матрица доступна для выбора на тач-экране: два тапа проверены в Chromium touch emulation и реальными browser tap-действиями
- [x] Форма бронирования читаема и заполняема на экране 375px в мобильном Chromium
- [x] Кнопки имеют min-height 44px (проверены computed sizes всех controls)

## Проверка

- Встроенный Chromium, responsive 375×812, `mobile:true`, `touch:true`, DPR 2: `viewport=375`, `bodyScrollWidth=375`, document без horizontal overflow; вертикальные форма и матрица, все buttons/inputs ≥44px.
- Два реальных browser tap-действия: первый задаёт только начало, второй — конец `2026-12-21..2026-12-22`; synthetic click не дублирует выбор. Touchmove/touchcancel не выбирают дату.
- Mobile DOM `tests/Unit/BookingForm/mobile-ui.html`: матрица T+7, tap range, qty/debounce/API, сохранение desktop behavior и `console.error`/window error/unhandled rejection = 0.
- Desktop DOM `tests/Unit/BookingForm/ui.html`: прежние clicks/drag/qty/API прошли, визуальный пересчёт 0,700 мс.
- `node --test tests/Unit/BookingForm/script.test.js`: 19 passed; объединённый JS с НСИ/AdminBoard — 50 passed. Проверены cleanup mouse/touch document listeners и timers.
- Регрессии: `php tests/run.php` — 73 unit-группы; BookingForm/NsiPanel/AdminBoard PHP 4/3/3, NsiController 16, AccessPolicy 8. MySQL не запускался для FE-only изменения.
- Блокер статуса: физический iPhone 375px недоступен. Эмуляция Chromium не является проверкой реального устройства; реальное ядро Битрикса также не запускалось.

## Зависимости
- Зависит от: —
- Блокирует: —

## Связанные US
— (BP в проработке)
