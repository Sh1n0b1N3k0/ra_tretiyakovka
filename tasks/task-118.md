# [118] T-ADM-02: API выдачи карт: переход «Новая» → «Выдано»

**Фича:** Администрирование  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Реализовать endpoint выдачи карт: проверка статуса «Новая», смена на «Выдано», запись `ISSUED_AT` = текущее время МСК. Доступно только R2. Резерв карт сохраняется.

## Технические детали
- Контроллер: `lib/controller/admin.php`, action `issue`
- Проверка: `BookingTable::getById($id)['STATUS'] == 'new'` (иначе ошибка WRONG_STATUS)
- Обновление: `BookingTable::update($id, ['STATUS' => 'issued', 'ISSUED_AT' => new DateTime()])`
- Права: `AccessController::can($user, 'booking_issue')` — только R2
- Запись в event_log (Phase 2): `EventLogService::log('issue', $id, $userId, $old, $new)`

## Критерии готовности (Definition of Done)
- [x] POST /booking/{id}/issue меняет STATUS на 'issued' и заполняет ISSUED_AT
- [x] Доступно только R2 (R1 получает 403)
- [x] Операция в статусе 'issued' возвращает ошибку WRONG_STATUS
- [x] ISSUED_AT записывается в МСК (UTC+3)

## Проверка
- `php tests/run.php` с MySQL 8.0: 60 групп, включая 3 issue unit-группы и реальную HTTP issue-группу.
- R2 и настроенная R3-группа успешны; R1 получает HTTP 403, AccessLog admin.issue, статус/остатки/agent не меняются.
- Повторная выдача возвращает WRONG_STATUS; ISSUED_AT и остатки не изменяются. TOTAL/RESERVED/AVAILABLE до/после совпадают.
- TTL CAgent удаляется через существующий BookingService::issue lifecycle; timestamp соответствует серверному МСК.
- Реальные HTTP/MySQL и production AdminController/BookingService; PHP built-in server harness с test doubles только отсутствующего ядра.
- Ограничение: это не QA на Bitrix 26.800.0; реальные D7 ORM, AccessController, CAgent, CSRF и HTTP middleware не запускались.

## Зависимости
- Зависит от: task-111
- Блокирует: task-117, task-120, task-122

## Связанные US
US-0110
