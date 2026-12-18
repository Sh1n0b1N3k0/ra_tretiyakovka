# [138] T-LOG-03: Страница журнала событий (только R2)

**Фича:** Журнал событий  
**Тип:** FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Реализовать страницу журнала событий для администратора: таблица с колонками Время МСК / Инициатор / Роль / Операция / Объект / Было→Стало. Фильтры сверху: тип операции, диапазон дат, ID объекта. Пагинация. Доступна только R2.

## Технические детали
- Компонент: `/local/components/enplus/eventlog/`
- Данные: `BX.ajax.runAction('enplus:eventlog.list', {filters, page})`
- Таблица: кастомная HTML с `<thead>`, строки по страницам
- Пагинация: BX.Main.Paginator или кастомная (prev/next + page number)
- Защита: проверка роли R2 при загрузке страницы, ссылка скрыта для R1

## Критерии готовности (Definition of Done)
- [x] Таблица отображает события с корректным форматом Время МСК
- [x] Фильтры применяются без перезагрузки страницы
- [x] Пагинация работает корректно (page 1,2,...)
- [x] Страница недоступна R1 (403 при прямом URL)

## Проверка
- Class-based `enplus:eventlog`: R2 получает Vue mount point; прямой R1 — HTTP 403, `AccessLog` endpoint `eventlog`, без рендера. EventLog PHP component tests: 3/3.
- Доступная таблица 6 колонок с caption/scope и keyboard-focusable scroll region; МСК форматируется через явный UTC+3 независимо от часового пояса браузера.
- Production `enplus:eventlog.list`, фильтры operation/entity_type/entity_id/date_from/date_to, apply/reset без reload, empty/error/retry, prev/next/page numbers и total.
- JSON выводится только текстовой Vue-интерполяцией без `v-html`; рекурсивный client-side redaction дополняет серверный. Browser mock с raw secrets и HTML payload не создал DOM-элементы и не раскрыл значения.
- Реальный встроенный Chromium + Vue 2.6: formatting/R2, filters/reset, empty, pagination 1→2→3→2, total, error/retry, no-reload, console errors — 0. JS EventLog: 8/8; объединённый JS: 98/98.
- `tests/run.php`: 104 unit-группы. Регрессии: AdminBoard PHP 3/3, NsiPanel 3/3, BookingForm 5/5, NsiController 20/20, AccessPolicy 8/8. PHP lint всех tracked/new PHP и `git diff --check` пройдены.
- CSV/XLS export не добавлялся. HANDOFF.md и docs/test-cases не изменялись.
- Ограничение: реальные Bitrix 26.800.0/BX router/middleware не запускались; использованы D7/access test doubles и браузерные BX mocks. MySQL integration пропущена без DSN.

## Зависимости
- Зависит от: task-137
- Блокирует: —

## Связанные US
— (BP в проработке)
