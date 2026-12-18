# [144] T-MOB-03: Адаптивная вёрстка рабочего места администратора (<768px)

**Фича:** Мобильная адаптация  
**Тип:** FE  
**Этап:** Phase 3 — Оптимизация  
**Статус:** Blocked

## Описание
Переработать 3-колоночную доску администратора для мобильного экрана: горизонтальный свайп между колонками или вкладки/аккордеон. Все кнопки действий доступны на тач-экране. Верификация на 375px и 768px.

## Технические детали
- Breakpoint: `@media (max-width: 767px)`
- Доска: переключение с `display: flex` (3 col) на вкладки `<div class='board-tabs'>` или аккордеон
- Свайп: `TouchEvent` для переключения между колонками (или нативные CSS scroll-snap)
- Кнопки: `min-height: 44px`; расположены в нижней части карточки
- 768px (планшет): возможно сохранить 2-колоночный вид

## Критерии готовности (Definition of Done)
- [x] На 375px доска отображается в режиме вкладок или свайпа
- [x] На 768px возможно частичное отображение (2 колонки)
- [x] Все кнопки Выдать/Закрыть/Отменить доступны и имеют min 44px
- [ ] Верификация пройдена на 375px в DevTools и реальном устройстве — Chromium DevTools 375×812 touch пройден; проверка на физическом устройстве ожидается

## Проверка кодовой части
- Встроенный Chromium, responsive mobile/touch 375×812: body/document `scrollWidth <= innerWidth`, одна активная колонка, вкладки, Arrow/Home keyboard navigation и swipe; все touch-target не меньше 44×44px.
- Встроенный Chromium 768×1024: две читаемые колонки без body overflow; 1280px: исходные три колонки сохранены.
- DOM-сценарий `mobile-ui.html` на 375/768/1280px: production mocks `issue`, `close`, `cancel`, `unissue`, `unclose`, `adminList` refresh и anti-double; `user.search`/`booking.create`, сохранение employee tab/autocomplete и owner/initiator labels; SLA/return-today/overdue; cleanup media/touch listeners и timers; console errors — 0.
- Все 7 существующих AdminBoard DOM-сценариев пройдены: основной, SLA, return-today, overdue, unissue, unclose, employee booking.
- AdminBoard JS: 37/37; объединённый JS: 85/85; PHP: 77 unit-групп; lint `admin.board` PHP пройден. MySQL integration пропущена без DSN.
- Блокер: физическое устройство недоступно. Эмуляция Chromium не заменяет реальное устройство, поэтому задача остаётся `Blocked` до физического QA.

## Зависимости
- Зависит от: —
- Блокирует: —

## Связанные US
— (BP в проработке)
