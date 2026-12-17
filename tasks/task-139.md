# [139] T-ACL-01: Конфигурация ролей R1 и R2 в Битрикс24

**Фича:** Права доступа  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Настроить группы доступа в Битрикс24: R1 (Сотрудник) — страница бронирования и личный кабинет, R2 (Администратор) — рабочее место, панель НСИ, журнал событий. Задокументировать конфигурацию ролей.

## Технические детали
- AccessPolicy: `lib/access/bookingaccesspolicy.php` реализует `AccessPolicyInterface`
- Правила: `lib/access/rule/` — классы `CanBookRule`, `CanIssueRule`, `CanViewNsiRule`, etc.
- Регистрация: `EventManager::getInstance()->addEventHandler('main', 'OnBuildGlobalMenu', ...)` для меню
- Документация: `docs/access-roles.md` с таблицей роль → разрешения
- Тест: `AccessController::getInstance()->check(new CanIssueRule(), $user)` возвращает bool

## Критерии готовности (Definition of Done)
- [x] AccessPolicy зарегистрирована в модуле (кодовая регистрация ServiceLocator + OnBuildGlobalMenu)
- [x] R1 не может получить доступ к разделам R2 (политика и действующие controllers проверены автотестами на test doubles)
- [x] R2 имеет доступ ко всем операциям администратора (вся кодовая матрица разрешений проверена)
- [x] Конфигурация задокументирована (`docs/access-roles.md`)

## Проверка
- `tests/Unit/AccessPolicyTest.php`: 8 тестов anonymous/R1/R2, запретов, R2/R3 group codes, `CanIssueRule`, действующих controllers, регистрации и меню пройдены.
- Регрессии: NsiController — 13 тестов, NsiPanel — 3, BookingForm — 4; объединённый JS-прогон — 27.
- После интеграции task-112: `tests/run.php` — 30 групп booking/availability/validation/reservation; MySQL integration test пропущен без `TEST_MYSQL_DSN`.
- Связанные тест-кейсы: TC-1801, TC-1802, TC-1803. Их реальное HTTP/access_log выполнение на сервере не проводилось.

## Блокер серверной конфигурации
- [ ] Реальные группы Битрикс и назначение пользователей недоступны локально и не настроены.
- [ ] `access_r2_group_ids` не заполнен фактическими ID R2/R3-групп; secure default разрешает R2 только встроенным администраторам.
- [ ] Регистрация на ядре 26.800.0 и TC-1801…TC-1803 с HTTP 403/access_log не проверены.
- [ ] После выполнения серверных шагов из `docs/access-roles.md` снять `Blocked` и перевести задачу в `Done`.

## Зависимости
- Зависит от: —
- Блокирует: task-140

## Связанные US
US-0118
