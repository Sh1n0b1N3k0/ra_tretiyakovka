# [118] T-ADM-02: API выдачи карт: переход «Новая» → «Выдано»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Реализовать endpoint выдачи карт: проверка статуса «Новая», смена на «Выдано», запись `ISSUED_AT` = текущее время МСК. Доступно только R2. Резерв карт сохраняется.

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `issue`
- Проверка: `BookingTable::getById($id)['STATUS'] == 'new'` (иначе ошибка WRONG_STATUS)
- Обновление: `BookingTable::update($id, ['STATUS' => 'issued', 'ISSUED_AT' => new DateTime()])`
- Права: `AccessController::can($user, 'booking_issue')` — только R2
- Запись в event_log (Phase 2): `EventLogService::log('issue', $id, $userId, $old, $new)`

## Критерии готовности (Definition of Done)
- [ ] POST /booking/{id}/issue меняет STATUS на 'issued' и заполняет ISSUED_AT
- [ ] Доступно только R2 (R1 получает 403)
- [ ] Операция в статусе 'issued' возвращает ошибку WRONG_STATUS
- [ ] ISSUED_AT записывается в МСК (UTC+3)

## Зависимости
- Зависит от: task-111
- Блокирует: task-117, task-120, task-122

## Связанные US
US-0110
