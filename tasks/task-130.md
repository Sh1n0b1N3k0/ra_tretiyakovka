# [130] T-NTF-05: Расширение шаблонов: копии T-01/T-02/T-03 в группу «Внутренние коммуникации»

**Фича:** Уведомления  
**Тип:** BE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Расширить логику отправки T-01, T-02, T-03: помимо письма сотруднику-владельцу, отправлять копии на все адреса из списка группы «ВК», хранимого в настройках НСИ. Ошибка отправки копии не блокирует основное письмо.

## Технические детали
- Параметр НСИ: `Option::get(MODULE_ID, 'vk_emails')` — валидированный канонический JSON-массив email-адресов; trim, lowercase dedup, FILTER_VALIDATE_EMAIL
- Отправка: после успешной основной отправки и commit sent-маркера `foreach` отправляет копии через те же `ENPLUS_T01/T02/T03` с EMAIL получателя копии
- Независимость: try/catch вокруг каждой копии; ошибка копии логируется и не откатывает основное письмо/маркер; основная ошибка не запускает копии
- Лог ошибок копий в `Bitrix\Main\Diag\Debug::log()`
- Редактор: простой textarea в существующей NSI panel через R2 `nsi.settings.update`; специальный `vkemail.update` и детальный add/remove UI остаются в task-131

## Критерии готовности (Definition of Done)
- [x] Копии T-01/T-02/T-03 уходят всем адресам группы ВК одновременно с основным письмом
- [x] Ошибка отправки копии не прерывает основную отправку
- [x] Список адресов группы ВК меняется из панели НСИ без правки кода

## Проверка
- `tests/run.php` на PHP 8.2/MySQL 8.0: 203 группы, включая 128 unit (4 новые copies) и 4 новых MySQL copies. Все booking/EventLog/HTTP/dedup/Overdue/Archive regressions прошли.
- T01/T02/T03: основное письмо owner, затем копии всем vk_emails через ENPLUS_*; second run не дублирует primary/copies. Обновлённый Option list применяется к следующему валидному trigger без правки кода.
- Partial copy failure: адрес с ошибкой логируется, остальные копии продолжаются, primary sent-маркер остаётся committed. Primary failure: ни копий, ни маркера. Невалидная JSON-конфигурация логируется после primary и не откатывает маркер.
- `vk_emails` через существующие nsi.settings get/update: JSON string или array input, trim, lowercase dedup, FILTER_VALIDATE_EMAIL, атомарный INVALID_VK_EMAILS без частичного update. Секреты/SMTP-настройки не добавляются.
- NSI textarea editor без v-html и специального action: pending/saved/error, client trim/dedup/validation, серверная канонизация. NsiController 22, editor JS 3/3.
- Отдельные PHP regressions: NsiController 22, AccessPolicy 8, AdminBoard 3, NsiPanel 3, BookingForm 6, EventLog 3, BookingMy 3 — 48/48; объединённый JS 115/115. PHP lint и `git diff --check` без ошибок.
- После интеграции свежего develop task-143 (`4e53afc`) полный набор повторён: 203 группы, PHP 48/48, JS 117/117 с мобильным BookingMy.
- Специальный `vkemail.update`, детальный add/remove UI task-131 и escalation не реализовывались. HANDOFF.md/docs/test-cases и статусы task-126/127 не изменялись.
- Ограничение: реальные Bitrix Event queue/SMTP и браузерный демостенд не запускались; проверены mail transport test doubles, MySQL и Node/Vue template tests. Отправка означает принятие события Bitrix, не фактическую SMTP-доставку.

## Зависимости
- Зависит от: task-127
- Блокирует: task-131

## Связанные US
US-0117
