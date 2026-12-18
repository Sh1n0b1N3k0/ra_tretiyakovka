# [135] T-OVD-04: API восстановления заявки из архива (только R2)

**Фича:** Контроль просрочки  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Реализовать endpoint восстановления заявки из архива: доступен только R2, проверяет статус «Архив», возвращает статус «Новая». Новое резервирование не создаётся автоматически (даты могут быть в прошлом).

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `restore`
- Проверка: STATUS == 'archived' (иначе WRONG_STATUS)
- Обновление: `BookingTable::update($id, ['STATUS' => 'new'])` без изменения CardStock
- Права: только R2
- Журналирование: post-commit `onRestored()` hook; фактическая запись в `event_log` реализуется в task-136

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/restore меняет STATUS на 'new'
- [x] CardStock не изменяется (даты могут быть прошлыми, резерв не актуален)
- [x] Доступно только R2
- [x] Доступно только для статуса 'archived'

## Проверка
- `tests/run.php` на PHP 8.2 и MySQL 8.0: 147 групп; restore — 7 unit, 4 MySQL и 1 реальный HTTP-сценарий.
- R2 `POST /booking/api/v1/booking/{id}/restore` возвращает 200 и `new`; R1 — 403 с `AccessLog admin.restore`; повтор — 422 `WRONG_STATUS` без побочных эффектов.
- Past/future даты, полные booking/stock snapshots и повторный вызов подтверждают: D7 update задаёт только `STATUS`; reserve/release/recalcStock и CAgent не вызываются. Автоматический MySQL `UPDATED_AT ON UPDATE` учтён отдельно от неизменных доменных полей.
- New/issued/cancelled/closed/overdue отклоняются; ошибка UPDATE откатывает транзакцию; инвариант `AVAILABLE=TOTAL−RESERVED` сохранён. Регрессии archive/close/update прошли в общем наборе.
- NsiController 20, AccessPolicy 8, AdminBoard PHP 3, NsiPanel PHP 3, BookingForm PHP 5; объединённый JS — 90/90. PHP lint и `git diff --check` без ошибок.
- Добавлен post-commit `onRestored()` hook; фактическая запись EventLog, UI и регистрация CAgent не входят в реализацию.
- Ограничение: ядро Bitrix 26.800.0, реальные CAgent и D7 middleware не запускались; использованы проектные test doubles, настоящая MySQL 8.0 и встроенный PHP HTTP harness.

## Зависимости
- Зависит от: task-134
- Блокирует: —

## Связанные US
— (BP в проработке)
