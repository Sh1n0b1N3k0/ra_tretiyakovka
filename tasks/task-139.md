# [139] T-ACL-01: Конфигурация ролей R1 и R2 в Битрикс24

**Фича:** Права доступа  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** In Progress

## Описание
Настроить группы доступа в Битрикс24: R1 (Сотрудник) — страница бронирования и личный кабинет, R2 (Администратор) — рабочее место, панель НСИ, журнал событий. Задокументировать конфигурацию ролей.

## Технические детали
- AccessPolicy: `lib/access/bookingaccesspolicy.php` реализует `AccessPolicyInterface`
- Правила: `lib/access/rule/` — классы `CanBookRule`, `CanIssueRule`, `CanViewNsiRule`, etc.
- Регистрация: `EventManager::getInstance()->addEventHandler('main', 'OnBuildGlobalMenu', ...)` для меню
- Документация: `docs/access-roles.md` с таблицей роль → разрешения
- Тест: `AccessController::getInstance()->check(new CanIssueRule(), $user)` возвращает bool

## Критерии готовности (Definition of Done)
- [ ] AccessPolicy зарегистрирована в модуле
- [ ] R1 не может получить доступ к разделам R2 (проверка AccessController)
- [ ] R2 имеет доступ ко всем операциям администратора
- [ ] Конфигурация задокументирована

## Зависимости
- Зависит от: —
- Блокирует: task-140

## Связанные US
US-0118
