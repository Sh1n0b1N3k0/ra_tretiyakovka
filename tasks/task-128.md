# [128] T-NTF-03: Защита от дублей уведомлений в пределах дня

**Фича:** Уведомления  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Done

## Описание
Добавить поля `NOTIF_T01_DATE`, `NOTIF_T02_DATE`, `NOTIF_T03_DATE` в таблицу Booking. Перед отправкой проверять: если флаг уже содержит сегодняшнюю дату по МСК — пропустить. Гарантирует не более одного письма каждого типа в сутки на одну бронь.

## Технические детали
- Поля: NOTIF_T01/T02/T03_DATE — nullable Date sent-маркеры; отдельный nullable Date NOTIF_T03_SCHEDULED_DATE для расписания T03
- Проверка: под `SELECT FOR UPDATE` повторно проверяются наступивший триггер, активный статус и sent-маркер, строго по дате МСК
- После успешного основного `Event::send()`: `BookingTable::update($id, [$marker => $today])` и commit в той же транзакции; ошибка transport — rollback без маркера
- Повторные/конкурентные запуски сериализуются блокировкой брони; error isolation и Debug-лог сохраняются
- Часовая зона: все сравнения в МСК

## Критерии готовности (Definition of Done)
- [x] Второй запуск агента в тот же день не отправляет повторные письма
- [x] Новые сутки без нового триггера не дают ложной отправки; новый валидный триггер отправляет снова
- [x] Поля NOTIF_T*_DATE заполняются только после успешной отправки

## Проверка
- Чистая install.sql + ORM: три nullable Date sent-маркера и NOTIF_T03_SCHEDULED_DATE. OverdueAgent заполняет schedule; NotificationAgent отправляет T03 только при scheduled=today, IS_OVERDUE=Y, status=issued и sent!=today.
- T01/T02 требуют DATE_FROM/RETURN_DATE=today на каждый запуск. Следующие сутки сами по себе не воскрешают старый триггер; новый валидный trigger с прошлым sent-маркером отправляет снова. МСК проверен UTC→МСК границей.
- Каждый тип выполняется в отдельной транзакции с FOR UPDATE, повторной проверкой и маркером после основного Event::send. Transport exception/false/неуспешный result не даёт маркера; retry работает, Debug и error isolation сохранены.
- `tests/run.php` на MySQL 8.0: 187 групп, включая 119 unit (3 новые dedup) и 5 новых MySQL dedup. Четыре конкурентных процесса с задержанным transport: sent=1, marker_writes=1.
- После интеграции свежего develop task-114 (`50b39ee`) полный набор повторён: 192 группы; отдельные PHP 47/47 с BookingMy, JS 108/108. Concurrency повторно sent=1.
- Проверены second run same day, next-day silence, новые T01/T02/T03 triggers, T03 first scheduled send, sent/schedule сохранность, transport retry и rollback. Все booking/EventLog/real HTTP/Overdue/Archive regressions прошли.
- NsiController 21, AccessPolicy 8, AdminBoard PHP 3, NsiPanel PHP 3, BookingForm PHP 6, EventLog PHP 3 — 44/44; JS 103/103. PHP lint и `git diff --check` без ошибок.
- Копии task-130 и escalation task-131 не реализовывались. HANDOFF.md/docs/test-cases и статусы task-126/127 не изменялись.
- Ограничения: реальные CAgent/Bitrix Event queue/SMTP не запускались; успешность маркера означает принятие основного письма Bitrix, не SMTP-доставку. Авария после внешней отправки, но до commit не может быть атомарной с БД. Схема проверена для чистой установки; миграция существующих БД не добавлялась.

## Зависимости
- Зависит от: task-127
- Блокирует: —

## Связанные US
US-0116
