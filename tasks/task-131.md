# [131] T-NTF-06: UI настройки группы ВК в панели НСИ

**Фича:** Уведомления  
**Тип:** FE  
**Этап:** Phase 2 — Расширение  
**Статус:** Done

## Описание
Добавить в панель НСИ секцию «Группа уведомлений»: список Email-адресов с кнопкой удаления каждого, форма добавления нового адреса с валидацией email, кнопка «Сохранить».

## Технические детали
- Компонент: секция в `/local/components/enplus/nsi.panel/`
- Валидация email: `/^[^@]+@[^@]+\.[^@]+$/` на фронте перед добавлением
- AJAX: `BX.ajax.runAction('enplus:nsi.vkemail.update', {emails: [...]})` при сохранении
- Список: рендерится из `Option::get(MODULE_ID, 'vk_emails')` при загрузке страницы

## Критерии готовности (Definition of Done)
- [x] Добавление нового email работает с валидацией формата
- [x] Удаление адреса убирает его из сохранённого списка
- [x] После сохранения агент использует обновлённый список при следующем запуске

## Проверка кодовой части
- Textarea task-130 заменён единой секцией «Группа уведомлений»: список, add/remove, empty state, один draft array + saved snapshot, без второго редактора и без `v-html`.
- Frontend trim/lowercase/dedup и email validation; pending/saved/error, editable retry и anti-double. Production `enplus:nsi.vkemail.update` получает полный replacement array.
- `NsiController::vkemailUpdateAction` включён в secure BaseController map с `NSI_EDIT`, Authentication/HTTP/CSRF; R1/anonymous получают 403+AccessLog. Access matrix: 25 actions.
- `NsiService::updateVkEmails` валидирует весь список до единственного `Option::set`: FILTER_VALIDATE_EMAIL, trim/lowercase/dedup, атомарный INVALID_VK_EMAILS без partial update. Остальные NSI options не изменяются.
- NotificationCopies lifecycle использует новый controller action перед следующим NotificationAgent run: T-01/T-02 payload содержит только новый адрес, старые отсутствуют; повторный run молчит. Существующие partial copy failure, primary failure, T-03 и dedup regressions прошли.
- NsiController PHP 23/23; access HTTP 3/3 = 75 запросов (25 × R2/R1/anonymous). `tests/run.php`: 128 unit-групп; JS 118/118, NsiPanel 34/34.
- Реальный встроенный Chromium: add/invalid/dedup/remove, save/pending/anti-double, error/retry, empty, next-run T01/T02/T03 payload до/после save без старых адресов, неизменные backup/archive settings, console errors 0.
- EventLog/AdminBoard/NsiPanel/BookingMy PHP 3/3 каждый, BookingForm 6/6, AccessPolicy 8/8. PHP lint всех tracked/new PHP и `git diff --check` пройдены.
- HANDOFF.md, docs/test-cases и статусы task-126/127 не изменялись.
- Ограничение: реальный Bitrix Event queue/SMTP и демостенд не запускались; использованы mail/Engine test doubles и браузерный transport mock. Отправка означает принятие события, не SMTP-доставку. MySQL integration пропущена без DSN; схема БД не менялась.

## Зависимости
- Зависит от: task-130
- Блокирует: —

## Связанные US
US-0117
