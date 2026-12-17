# [129] T-NTF-04: Настройка SMTP и резервный email администратора

**Фича:** Уведомления  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Настроить конфигурацию SMTP через почтовый сервис Битрикс24. Добавить в настройки модуля параметр «Резервный email администратора». Реализовать тестовую отправку из панели НСИ.

## Технические детали
- Конфигурация SMTP: Настройки → Настройка почтового сервера Битрикс24 (CMailSmtp)
- Параметр НСИ: `Option::set(MODULE_ID, 'backup_email', $value)` через интерфейс панели
- Тестовая отправка: action `testEmail` в `lib/controller/nsi.php` → `mail($backupEmail, 'Test', 'OK')`
- Резервный email используется в шаблонах T-01..T-03 как адрес для связи

## Критерии готовности (Definition of Done)
- [ ] SMTP настроен и тестовая рассылка проходит успешно — требуется реальная проверка на демонстенде с CMailSmtp/доставкой
- [x] Параметр резервного email сохраняется в настройках модуля
- [x] Кнопка «Тестовая рассылка» в панели НСИ передаёт письмо на указанный адрес через Bitrix mail Event; подтверждена постановка в очередь, не SMTP-доставка

## Проверка
- `NsiControllerTest`: 19 тестов — backup_email get/update/trim/validation, R2 testEmail, ENPLUS_TEST recipient, transport false/exception, R1 403 + nsi.testEmail AccessLog, POST+CSRF.
- `NsiPanelComponentTest`: 3 PHP-теста; settings JSON и backup_email передаются в шаблон.
- JS: 48 тестов, включая 6 backup-email групп — save pending/success, invalid input, dirty guard, testEmail success и transport error.
- Реальный Vue 2 browser DOM `backup-email-ui.html`: PASS для сохранения, вызова action, success очереди, transport error и invalid email.
- Transport: Bitrix\Main\Mail\Event, без mail(), секретов, SMTP credentials или CMailSmtp-настроек в коде. Success означает принятие в очередь, не доставку.
- Блокировка: реальные SMTP/CMailSmtp и доставка локально недоступны. Первый DoD не отмечен; статус Blocked до проверки на демонстенде с настроенным почтовым событием ENPLUS_TEST.

## Зависимости
- Зависит от: —
- Блокирует: —

## Связанные US
US-0116
