# [126] T-NTF-01: Cron-планировщик уведомлений (Битрикс24, МСК)

**Фича:** Уведомления  
**Тип:** BE  
**Этап:** Phase 1 — MVP  
**Статус:** Blocked

## Описание
Реализовать агент Битрикс24 для ежедневного обхода активных броней и отправки уведомлений T-01 и T-02. Запуск привязан к МСК. Ошибка отправки одного письма не прерывает обработку остальных.

## Технические детали
- Агент: `lib/agent/notificationagent.php`, метод `run(): string`
- Регистрация: `CAgent::AddAgent('\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run', MODULE_ID, 'Y', 86400, '', 'Y', '00:30:00')`
- Часовая зона: `date_default_timezone_set('Europe/Moscow')` в начале метода
- Выборка: `BookingTable::getList(['filter' => ['STATUS' => 'new|issued'], 'select' => [DATE_FROM, RETURN_DATE, USER_ID, ...]])`
- Обработка ошибок: `try/catch` вокруг каждой отправки, лог ошибок в `\Bitrix\Main\Diag\Debug::log()`

## Критерии готовности (Definition of Done)
- [ ] Агент зарегистрирован в таблице b_agent и запускается ежедневно (код/installer и test double проверены; реальная b_agent/CAgent ядра — нет)
- [x] T-01 отправляется для броней с DATE_FROM = сегодня (unit + MySQL, mail event double)
- [x] T-02 отправляется для броней с RETURN_DATE = сегодня (unit + MySQL, mail event double)
- [x] Ошибка отправки одного письма не прерывает обход (try/catch на каждую итерацию; unit + MySQL)

## Проверка
- `tests/Unit/NotificationAgentTest.php`: 3 группы — new/issued выборка и T-01/T-02, изоляция ошибки с `Debug::log`, `NotificationAgent::register()` и installer `InstallAgents()` с 86400/00:30 МСК.
- `tests/Integration/NotificationAgentMySqlTest.php`: 2 MySQL-группы — D7 IN-выборка/отправки и продолжение после transport exception.
- Полный `tests/run.php` с настоящим MySQL 8.0 после интеграции task-118: 65 групп пройдено, включая 47 unit и все MySQL/HTTP/performance регрессии. Временный isolated MySQL-контейнер удалён после прогона.
- Дополнительные регрессии: NsiController — 16, AccessPolicy — 8, NsiPanel PHP — 3, BookingForm PHP — 4, объединённый JS — 37.
- Шаблоны task-127, NOTIF-обновления и дедупликация task-128 намеренно не реализованы. Полные TC-1601/TC-1604 требуют этих задач; здесь проверены только триггер и error-isolation части.
- Связанные тест-кейсы: TC-1601 (часть DATE_FROM=T-01), TC-1604 (часть изоляции ошибки). TC-1606 относится к task-127/130 и остаётся Blocked по контракту имён событий.

## Блокер проверки на ядре
- [ ] Установщик на ядре 26.800.0 не запускался; запись в реальной `b_agent`, выполнение `CAgent` scheduler и ежедневный запуск не подтверждены.
- [ ] Реальные `\Bitrix\Main\Mail\Event`, SMTP/Mailpit и доставка писем не проверялись; использован mail event double.
- [ ] После серверного smoke-test регистрации и scheduler снять `Blocked` и перевести задачу в `Done`.

## Зависимости
- Зависит от: task-111
- Блокирует: task-127

## Связанные US
US-0116
