# [145] T-UI-01: Интеграция дизайн-системы `a-layout` в UI модуля

**Фича:** Дизайн-система / UI
**Тип:** FE
**Этап:** Phase 1 — MVP (устранение расхождения с исходным дизайн-контрактом)
**Статус:** Blocked

## Описание
Привести интерфейс модуля к исходной дизайн-системе сайта `a-layout`, а не поддерживать параллельную локальную стилистику. PR [#65](https://github.com/Sh1n0b1N3k0/ra_tretiyakovka/pull/65) добавил эталонный `docs/design/a-layout-kit/README.md`, исходники атомов, токены, Geologica и примеры разметки.

Сейчас компоненты используют собственные базовые палитры и типографику: `#1769aa`, `#1e293b`, `#d9e0e8`, локальные радиусы/отступы и наследуемый системный шрифт. Это расходится с исходными токенами `a-layout` (`#F04923`, `#393330`, Geologica) и с внешним видом основного сайта. Задача меняет presentation layer, не переписывая бизнес-логику и API.

После PR #67 выявлена отдельная регрессия: базовые атомы были подключены, но доменные состояния были визуально подменены generic-токенами. Исправление восстанавливает цвета, границы, радиусы и отступы интерактивного прототипа без замены атомов `a-layout` и без изменения поведения компонентов.

## Технические детали

### Исходный контракт
- Нормативный источник базовых атомов: `docs/design/a-layout-kit/README.md`, `examples/markup-examples.html`, `examples/{Button,Input,Control,Tag}.vue` и SCSS атомов из kit.
- Нормативный источник доменного визуального контракта: `docs/design/prototype/Прототип_v2.18.html`, блок стилей `.cell`, `.warn`, `.timer-box`, `.block-booking`, `.pill`, `.kb`, `.kcard`, `table.t`, `.import-block`.
- Матрица доступности использует prototype-состояния available/error/closed/disabled/selected/selecting; отдельно сохранены warn/timer/active booking. Pills New/Issued/Done/Cancel/Over/Arch, SLA `#d79a3c`, return-today `#fdf1ef/#e0a9a4`, panel header `#f7f9fb`, board body `#fbfcfd` и import `#fafbfd` берутся из прототипа, а не из нейтральной палитры атомов.
- Календарь формы — месячная сетка 7 колонок как в прототипе v2.18 (решение пересмотрено по ТЗ интерактив v2.18, US-01 AC-1/AC-2/AC-4): активны только 8 дат inclusive T+7, прошедшие и даты за горизонтом неактивны, поля дат справа с ручным вводом ДД.ММ.ГГГГ, подпись «Осталось карт: N», значок и надпись про понедельники перед кнопкой. Kanban по-прежнему 3 функциональные колонки вместо демонстрационных 4.
- Базовые атомы: `a-button`, `a-input` внутри `a-control`, `a-tag`, `a-card`; дополнительные атомы допустимы только из дерева `a-layout`.
- Использовать исходные токены и типографические классы, включая Geologica; не создавать модульную копию базовой палитры с новыми значениями.
- На production предпочтительно переиспользовать уже собранный host `/local/templates/a-layout/style.css`. Не копировать без необходимости весь kit в модуль и не коммитить собранные `style.css`/`script.js`/fonts-бандлы.
- Порядок assets соблюдать по kit: `style.css` → `runtime/script.js` → `vendors/script.js` → `script.js`. Для CSS-атомов достаточно `style.css`; JS-чанки подключаются только при реальном переиспользовании Vue-атомов.

### Объём
Охватить все пять компонентов:

- `booking.form`: поля qty/date через `a-control`/`a-input`, submit/reset и базовые интерактивные controls через `a-button`; статусы доступности и предупреждения через `a-tag`, контейнеры через `a-card` там, где это соответствует атому.
- `booking.my`: карточки через `a-card`, статусы new/issued/overdue через `a-tag`, cancel/confirm через `a-button`.
- `admin.board`: карточки и панели через `a-card`, действия/tabs/employee booking через `a-button`, поиск и поля через `a-control`/`a-input`, счётчики и SLA/return-today/overdue/status через `a-tag`.
- `nsi.panel`: stock/settings/closed-date/calendar/VK-email controls через `a-control`/`a-input` и `a-button`; состояния и метки через `a-tag`, панели через `a-card`.
- `eventlog`: фильтры через `a-control`/`a-input`, apply/reset/retry/pagination через `a-button`, метки через `a-tag`, табличный контейнер через `a-card` без потери семантической `<table>`.

Дополнительные требования:

- Цвета доменных состояний, которые не покрываются атомами, задать одним централизованным mapping к исходным токенам: new/issued/overdue/closed/cancelled/archived, SLA, return-today, selected, success/error/warning. Не дублировать hex-значения в пяти компонентах.
- Domain-specific CSS оставить только для раскладки матрицы/доски/таблиц, состояний данных и специальной моноширинной записи JSON. Базовые кнопки, поля, карточки, текст и focus/hover/disabled не стилизовать параллельной дизайн-системой.
- Сохранить pending/success/error/empty/disabled/selected/focus/hover states, server-side R1/R2 conditional render без flash, edit booking, TTL/reset, V-04, AJAX payloads/actions, refresh, anti-double и ownership/access checks.
- Сохранить semantic HTML, labels, roles, keyboard navigation, screen-reader announcements и touch targets не меньше 44px там, где они уже предусмотрены. Проверить 375px, 768px и desktop без body overflow.

## Критерии готовности (Definition of Done)
- [x] Во всех пяти компонентах базовые controls используют реальную разметку и классы `a-button`, `a-input`/`a-control`, `a-tag`, `a-card`; DOM-тесты подтверждают атомы, а не только похожие локальные стили.
- [x] Geologica и исходные токены применены; computed styles кнопок, полей, тегов и карточек совпадают с reference atoms по font-family, accent/text colors, border/radius и ключевым состояниям.
- [x] Старые локальные базовые палитры/типографика (`#1769aa` и аналоги) удалены либо каждое оставшееся исключение обосновано и ограничено централизованной domain-specific частью; status colors используют единый mapping.
- [x] Assets подключены в порядке kit без дублирования host CSS; production использует `/local/templates/a-layout/style.css` либо документированный минимальный source build. Собранные бандлы не добавлены в репозиторий.
- [x] Visual browser tests загружают настоящий `a-layout` CSS (host CSS или собранный из kit временный test artifact, не mock) и содержат screenshots + computed-style assertions против reference atoms и всех пяти компонентов на 375/768/desktop.
- [x] Полные PHP/JS/MySQL/browser regressions пройдены; отдельно подтверждены R1/R2/no-flash, edit/TTL/V-04, все AJAX и anti-double, accessibility/keyboard/touch, mobile/desktop и отсутствие console errors. Если MySQL DSN недоступен, это явно указано и не выдаётся за пройденный MySQL.
- [ ] Demo smoke на реальном сайте/ядре проверяет порядок assets, Geologica, отсутствие конфликтов host CSS и основные сценарии. Если ядро недоступно, smoke не отмечается как пройденный: ограничение фиксируется отдельно от результатов test doubles и browser fixtures.

## Проверка кодовой части
- Все пять components используют реальные атомы и общий `enplus-ui` scope. Static atom contract: 3/3; базовые buttons/inputs проверены по DOM markup. Matrix date cells — обоснованный composite `a-card` для multiline drag/touch grid; eventlog JSON — обоснованное monospace-исключение. Остальной локальный CSS ограничен layout, tables/progress и domain states.
- `LayoutAssetService` через ServiceLocator/Asset подключает детерминированно host `/local/templates/a-layout/style.css` → `domain-status.css` → component `templates/default/layout.css`. Пять component CSS переименованы из `style.css` в `layout.css`, чтобы Bitrix не подключал их автоматически второй раз до общего mapping. Повторные вызовы и несколько компонентов на странице не дублируют и не теряют assets. Host JS chunks не подключались, поскольку host Vue atoms не переиспользуются. Layout asset unit: 2/2.
- Все исходные hex-значения находятся только в `assets/domain-status.css`; локальные component CSS не содержат hex. Mapping new/issued/overdue/closed/cancelled/archived/SLA/return-today/selected/success/error/warning централизован.
- После PR #67 исправлены: зелёные available и красные error states; закрытая диагональная штриховка и отдельный disabled; solid selected и светлый selecting без серого `:disabled`-перекрытия; предупреждения, timer и active booking; все доменные pills; SLA/return-today/kanban; границы/radius/padding карточек, panel headers, НСИ/import и таблиц журнала. Для `#fdeceb` browser assertion использует корректный `rgb(253, 236, 235)`.
- `tests/Visual/build-a-layout-reference.sh` собирает настоящие global/atoms SCSS kit через pinned test-only `sass@1.77.8`; fonts резолвятся в kit. Полный сайтный entry содержит внешний non-atom import, поэтому reference subset собирается из задокументированных globals/atoms, не mock. `/.artifacts/` игнорируется; артефакты не коммитятся.
- Реальный встроенный Chromium + Vue 2.6, visual contract 1280/768/375: screenshots получены; computed reference/module button accent `rgb(240,73,35)`, control radius 8px, tag radius 30px, Geologica, disabled token, card radii и domain colors совпали. Same-origin iframe загружает настоящий `Прототип_v2.18.html`; штатные prototype controls создают диапазон, SLA/return-today, pills, board/NSI states. Computed styles ячеек, предупреждений, таймера, active booking, pills, канбана, таблиц и импорта сравниваются непосредственно с prototype, без CSS mock. 375 bodyScrollWidth=375, mobile cell 64px и kanban padding 10px сохранены, touch targets >=44px, console errors=0.
- Все 20 существующих DOM fixtures прошли с настоящим reference CSS: booking.form base/edit/complete/mobile, booking.my desktop/mobile, 8 admin.board, 5 nsi.panel, eventlog. R1/R2 server-render/no-flash отдельно прошли. NSI Enter keyboard handler сохраняет blur semantics и anti-double.
- JS: 121/121. Полный PHP/MySQL/HTTP `tests/run.php` на временном MySQL 8.0: 205 групп, включая concurrency и 100 parallel HTTP. EventLog/AdminBoard/NsiPanel/BookingMy PHP 3/3, BookingForm 6/6, NsiController 23/23, AccessPolicy 8/8, access HTTP 3/3 (25 actions). PHP lint всех tracked/new PHP и `git diff --check` пройдены.
- HANDOFF.md, docs/test-cases и статусы внешних QA-blocked задач не изменялись.
- Оставшийся блокер: реальный demo site/Bitrix 26.800.0 и host middleware недоступны. Demo smoke не выполнялся и не отмечен как пройденный; browser fixtures, PHP test doubles и generated reference CSS не заменяют QA ядра. Поэтому задача остаётся `Blocked` до demo smoke.

## Зависимости
- Зависит от: task-109, task-114, task-117, task-131, task-138, task-141
- Вне-task dependency: merged PR #65, `docs/design/a-layout-kit`
- Блокирует: —
- Физические QA task-142/task-144 не являются зависимостями и не блокируют эту задачу.

## Связанные US
US-0101, US-0105, US-0106, US-0107, US-0110, US-0112, US-0114, US-0117, US-0118, US-0122
