# [127] T-NTF-02: Email-шаблоны T-01 (начало), T-02 (возврат), T-03 (просрочка)

**Фича:** Уведомления  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Разработать HTML-шаблоны трёх писем через почтовые события Битрикс24. T-01 «Напоминание: карты выдаются сегодня», T-02 «Напоминание: срок возврата сегодня», T-03 «Просрочен возврат». Отправка через `\Bitrix\Main\Mail\Event::send()`.

## Технические детали
- Шаблоны: `lib/mail/event/`, типы `ENPLUS_T01`, `ENPLUS_T02`, `ENPLUS_T03`; `ENPLUS_TEST` сохранён для task-129
- Регистрация типов и шаблонов: `MailTemplateInstaller` через `CEventType::Add()` и `CEventMessage::Add()/Update()`, язык `ru`, сайт `s1`
- Отправка: `\Bitrix\Main\Mail\Event::send()` с текущими именами `ENPLUS_*`
- Переменные шаблона: #DATE_FROM#, #RETURN_DATE#, #CARD_QTY#, #USER_NAME#, #CONTACT_EMAIL#; HTML-тело использует безопасные #HTML_*#
- Настройки OQ-4: Option `contact_name`, `contact_email`, `backup_email`, `issue_location`, `return_location`; production-значения не выдумываются

## Критерии готовности (Definition of Done)
- [ ] Три почтовых события зарегистрированы в системе Битрикс24
- [x] T-01 содержит: дату начала, место выдачи, количество карт, контакт ответственного
- [x] T-02 содержит: дату возврата, место, контакт администратора
- [x] T-03 содержит: дату просрочки, контакт администратора
- [ ] Тестовая отправка через Настройки → Почтовые шаблоны работает

## Проверка кода
- Код разрешён пользователем несмотря на Blocked task-126. `MailTemplateInstaller` через актуальные CEventType/CEventMessage APIs идемпотентно создаёт ENPLUS_T01/T02/T03 и ENPLUS_TEST для ru/s1; повторный install обновляет templates без дублей. Устаревших TRETYAKOVKA_* в production нет.
- `tests/run.php` с MySQL 8.0: 169 групп, включая 107 unit и 3 новые mail-template группы. Проверены типы/templates test doubles, s1, HTML, ENPLUS_TEST, идемпотентность, русские даты, Option payload и HTML_ escaping.
- T-01/T-02 текущие вызовы передают DATE_FROM/RETURN_DATE русским форматом с месяцем/днём недели, CARD_QTY, USER_NAME, ISSUE/RETURN_LOCATION, CONTACT/BACKUP/ADMIN_EMAIL, окна и дедлайны. MySQL notification regressions подтверждают эти поля.
- OQ-4: contact_name/contact_email/issue_location/return_location добавлены в default_option и nsi.settings get/update с trim/email validation. Пустые production defaults сохранены; fixture-контакты только *.example.test. contact_email fallback — backup_email; return_location fallback — issue_location.
- NsiController 21, AccessPolicy 8, AdminBoard PHP 3, NsiPanel PHP 3, BookingForm PHP 5, EventLog PHP 3 — всего 43/43; JS 98/98. PHP lint и `git diff --check` без ошибок.
- Дедупликация task-128 и копии task-130 не реализовывались. HANDOFF.md и docs/test-cases не изменялись.

## Блокер демостенда
- [ ] Запустить InstallMailEvents на Bitrix 26.800.0 и подтвердить три доменных типа и активные HTML-шаблоны s1 в реальных почтовых таблицах.
- [ ] Заполнить фактические OQ-4 contact_name/contact_email/issue_location/return_location и backup_email; сейчас production-места и контакты не заданы.
- [ ] Выполнить тестовую отправку через Настройки → Почтовые шаблоны и проверить SMTP/Mailpit, русские даты, escaping и получателя. Локально доступны только test doubles; реальная доставка не проверялась.
- [ ] После успешной регистрации и доставки отметить первый/последний DoD и перевести задачу в Done.

## Зависимости
- Зависит от: task-126
- Блокирует: task-128, task-130

## Связанные US
US-0116
