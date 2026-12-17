# [108] T-BRN-02: Компонент «Календарь-матрица» с динамической подсветкой

**Фича:** Бронирование  
**Тип:** FE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Реализовать интерактивный JS-компонент: сетка дат горизонта T+7, цветовая подсветка ячеек, количество доступных карт в каждой ячейке. При изменении поля «количество» — немедленный пересчёт и перекраска матрицы без перезагрузки страницы. Выбор диапазона дат через клик/тап.

## Технические детали
- Компонент: `/local/components/enplus/booking.form/` + `script.js`
- API-вызов: `BX.ajax.runAction('enplus:availability.get', {qty})` при изменении qty
- Debounce: 300 мс на debounce input qty для предотвращения лишних запросов
- Цвета: `.available` (зелёный), `.insufficient` (красный), `.closed` (серый), `.selected` (синий)
- Выбор диапазона: mousedown → mouseover → mouseup, с подсветкой промежуточных ячеек
- Touch: `touchstart`/`touchend` для мобильных устройств (Phase 3)

## Критерии готовности (Definition of Done)
- [x] Матрица рендерится при загрузке страницы без дополнительного клика
- [x] Локальный пересчёт и перекраска при изменении qty занимают < 300 мс; API-запрос отделён debounce 300 мс
- [x] Выбор диапазона работает через клик: клик начало → клик конец
- [x] Недоступные ячейки не выбираются (cursor: not-allowed)
- [ ] Chrome, Firefox, Edge последних версий: реальный Chromium пройден; Firefox и Edge в окружении недоступны

## Проверка

- `php tests/Unit/BookingFormComponentTest.php`: 4 passed — первичный T+7, остатки и статусы, R1/403, лимит qty, безопасный JSON и серверный шаблон. Используются тестовые замены ядра Битрикса.
- `node --test tests/Unit/BookingForm/script.test.js`: 14 passed — вся матрица, 300 мс debounce, AJAX success/error/race, цвета, два клика, mousedown → mouseover → mouseup, запрет недоступных дат и сброс выбора.
- Реальный встроенный Chromium, `tests/Unit/BookingForm/ui.html`: DOM-сценарий пройден после интеграции `origin/develop` `ba299f3`; визуальный пересчёт 0,600 мс, API debounce 300 мс.
- После интеграции task-110: `php tests/run.php` — 25 групп passed; `php tests/Unit/NsiControllerTest.php` — 11 passed; NsiPanel PHP — 3 passed, JS — 6 passed; `git diff --check` — без ошибок.
- TC-0201, TC-0202, TC-0301 и TC-0302 покрыты серверными/JS/DOM-проверками на тестовых данных. Полный UAT с реальным AJAX ядра Битрикса не выполнялся.
- MySQL-интеграции пропущены стандартным runner: не заданы `TEST_MYSQL_DSN`, `TEST_MYSQL_USER`, `TEST_MYSQL_PASSWORD`. Реальное ядро 26.800.0, его ORM, ServiceLocator и HTTP middleware не запускались.
- Сетевое время ответа реального API не измерялось; результат < 300 мс относится к немедленному локальному пересчёту и отрисовке. Firefox и Edge требуют отдельного QA.

## Зависимости
- Зависит от: task-107
- Блокирует: task-109

## Связанные US
US-0102, US-0103
