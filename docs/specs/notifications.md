# Уведомления — модуль `enplus.booking`

**Механизм:** `\Bitrix\Main\Mail\Event` (почтовые события Битрикс24)  
**Источник:** BP-113, US-0116, US-0117

> **PHP 8.2:** весь PHP-код этого раздела совместим с PHP 8.2 без изменений. `\Bitrix\Main\Type\Date`/`DateTime` и `\Bitrix\Main\Mail\Event::send()` работают штатно. При рефакторинге — добавить `declare(strict_types=1)` и return types (`void`, `string`, `array`) согласно PSR-12.

---

## 1. Типы почтовых событий

| Тип события | Триггер | Получатели | Фаза |
|------------|---------|-----------|------|
| `ENPLUS_T01` | День начала брони (DATE_FROM = сегодня) | R1 (владелец) + группа ВК | Phase 1 / 2 |
| `ENPLUS_T02` | День возврата (RETURN_DATE = сегодня) | R1 (владелец) + группа ВК | Phase 1 / 2 |
| `ENPLUS_T03` | Просрочка (на следующий рабочий день) | R1 (владелец) + группа ВК | Phase 1 / 2 |

---

## 2. Регистрация типов событий и шаблонов

При установке `MailTemplateInstaller` использует актуальные API `CEventType::Add()` и `CEventMessage::Add()/Update()`. Типы создаются для языка `ru`, HTML-шаблоны — для сайта `s1`. Повторная установка обновляет шаблоны без создания дублей.

```php
$type = new \CEventType();
$type->Add([
    'LID'          => 'ru',
    'EVENT_NAME'   => 'ENPLUS_T01',
    'NAME'         => 'Напоминание о выдаче промо-карт (T-01)',
    'DESCRIPTION'  => 'Отправляется в день начала бронирования',
    'SORT'         => 100,
]);

$message = new \CEventMessage();
$message->Add([
    'ACTIVE' => 'Y',
    'EVENT_NAME' => 'ENPLUS_T01',
    'LID' => ['s1'],
    'EMAIL_FROM' => '#DEFAULT_EMAIL_FROM#',
    'EMAIL_TO' => '#EMAIL#',
    'BODY_TYPE' => 'html',
    // SUBJECT и MESSAGE загружаются из lib/mail/event/t01event.php
]);
```

Регистрация вызывается в `install/index.php::InstallMailEvents()` для `ENPLUS_T01`, `ENPLUS_T02`, `ENPLUS_T03`. `ENPLUS_TEST` регистрируется дополнительно для совместимости с проверкой почты task-129. Устаревшие имена `TRETYAKOVKA_*` не используются.

В HTML-теле динамические значения подставляются макросами `#HTML_FIELD#`: Bitrix создаёт для них экранированную копию соответствующего `C_FIELDS[FIELD]`. В теме письма используются обычные макросы `#FIELD#`. Предварительно экранировать `C_FIELDS` не требуется.

---

## 3. Переменные шаблонов

### T-01 (день начала)

| Переменная | Описание | Пример |
|-----------|---------|-------|
| `#USER_NAME#` | Имя сотрудника-владельца | Тест Иванов |
| `#DATE_FROM#` | Дата начала | 16 декабря 2026 (среда) |
| `#DATE_TO#` | Дата окончания | 17 декабря 2026 (четверг) |
| `#RETURN_DATE#` | Расчётный срок возврата | 18 декабря 2026 (пятница) |
| `#CARD_QTY#` | Количество карт | 4 |
| `#ISSUE_LOCATION#` | Место выдачи | Значение Option `issue_location`; production не задано (OQ-4) |
| `#ISSUE_WINDOW#` | Окно выдачи | 14:00–18:00 |
| `#CONTACT_NAME#` | ФИО ответственного | [заполнить до тестирования, OQ-4] |
| `#CONTACT_EMAIL#` | Email ответственного | [заполнить до тестирования, OQ-4] |
| `#BACKUP_EMAIL#` | Резервный email | [резервный email из НСИ] |

### T-02 (день возврата)

Те же переменные, добавляются:

| Переменная | Описание |
|-----------|---------|
| `#RETURN_DEADLINE#` | Дедлайн возврата | до 12:00 |
| `#RETURN_LOCATION#` | Место возврата (= место выдачи) |

### T-03 (просрочка)

| Переменная | Описание |
|-----------|---------|
| `#USER_NAME#` | Имя сотрудника |
| `#OVERDUE_DATE#` | Дата наступления просрочки |
| `#BOOKING_ID#` | ID брони |
| `#ADMIN_EMAIL#` | Email администратора для связи |
| `#BACKUP_EMAIL#` | Резервный email |

---

## 4. Класс `NotificationService`

```php
// lib/service/notificationservice.php
namespace Beta\Enplus\Booking\Service;

use Bitrix\Main\Mail\Event;
use Bitrix\Main\Config\Option;

class NotificationService
{
    private const MODULE_ID = 'enplus.booking';

    // Отправка T-01
    public static function sendT01(array $booking): void
    {
        $fields = self::getBaseFields($booking);
        $fields['ISSUE_LOCATION'] = Option::get(self::MODULE_ID, 'issue_location', '');
        $fields['ISSUE_WINDOW']   = Option::get(self::MODULE_ID, 'issue_window_start', '14:00')
            . '–' . Option::get(self::MODULE_ID, 'issue_window_end', '18:00');

        // Основное письмо владельцу
        self::send('ENPLUS_T01', $fields, $booking['OWNER_EMAIL']);

        // Копии группе ВК (Phase 2)
        self::sendToVkGroup('ENPLUS_T01', $fields);
    }

    // Отправка T-02
    public static function sendT02(array $booking): void
    {
        $fields = self::getBaseFields($booking);
        $fields['RETURN_DEADLINE'] = 'до ' . Option::get(self::MODULE_ID, 'return_deadline_hour', 12) . ':00';
        $fields['RETURN_LOCATION'] = Option::get(self::MODULE_ID, 'return_location', '')
            ?: Option::get(self::MODULE_ID, 'issue_location', '');

        self::send('ENPLUS_T02', $fields, $booking['OWNER_EMAIL']);
        self::sendToVkGroup('ENPLUS_T02', $fields);
    }

    // Отправка T-03
    public static function sendT03(array $booking): void
    {
        $fields = self::getBaseFields($booking);
        $fields['OVERDUE_DATE'] = $booking['RETURN_DATE'];
        $fields['BOOKING_ID']   = $booking['ID'];

        self::send('ENPLUS_T03', $fields, $booking['OWNER_EMAIL']);
        self::sendToVkGroup('ENPLUS_T03', $fields);
    }

    // ── Вспомогательные методы ───────────────────────────────────────────

    private static function getBaseFields(array $booking): array
    {
        return [
            'USER_NAME'     => $booking['OWNER_NAME'],
            'DATE_FROM'     => self::formatDate($booking['DATE_FROM']),
            'DATE_TO'       => self::formatDate($booking['DATE_TO']),
            'RETURN_DATE'   => self::formatDate($booking['RETURN_DATE']),
            'CARD_QTY'      => $booking['CARD_QTY'],
            'CONTACT_NAME'  => Option::get(self::MODULE_ID, 'contact_name', '[не указано в настройках модуля]'),
            'CONTACT_EMAIL' => Option::get(self::MODULE_ID, 'contact_email', '')
                ?: Option::get(self::MODULE_ID, 'backup_email', ''),
            'BACKUP_EMAIL'  => Option::get(self::MODULE_ID, 'backup_email', ''),
            'ADMIN_EMAIL'   => Option::get(self::MODULE_ID, 'backup_email', ''),
        ];
    }

    private static function send(string $eventType, array $fields, string $email): void
    {
        $fields['EMAIL'] = $email;
        Event::send([
            'EVENT_NAME' => $eventType,
            'LID'        => SITE_ID,
            'C_FIELDS'   => $fields,
        ]);
    }

    // Phase 2: отправка копий группе ВК
    private static function sendToVkGroup(string $eventType, array $fields): void
    {
        $vkEmailsJson = Option::get(self::MODULE_ID, 'vk_emails', '[]');
        $vkEmails     = json_decode($vkEmailsJson, true) ?: [];

        foreach ($vkEmails as $email) {
            try {
                self::send($eventType, $fields, $email);
            } catch (\Exception $e) {
                // Ошибка копии не блокирует основную отправку
                \Bitrix\Main\Diag\Debug::log(
                    "VK copy failed [{$email}]: " . $e->getMessage(),
                    'enplus_booking_errors'
                );
            }
        }
    }

    private static function formatDate(\Bitrix\Main\Type\Date $date): string
    {
        // Формат: "16 декабря 2026 (среда)"
        $months = ['','января','февраля','марта','апреля','мая','июня',
                   'июля','августа','сентября','октября','ноября','декабря'];
        $days   = ['','понедельник','вторник','среда','четверг','пятница','суббота','воскресенье'];

        $ts = $date->getTimestamp();
        return sprintf('%d %s %d (%s)',
            date('j', $ts),
            $months[(int)date('n', $ts)],
            date('Y', $ts),
            $days[(int)date('N', $ts)]
        );
    }
}
```

---

## 5. Дедупликация — защита от повторных отправок

**Принцип:** nullable Date-поля `NOTIF_T01_DATE`, `NOTIF_T02_DATE`, `NOTIF_T03_DATE` — маркеры успешно принятого Bitrix основного письма. `NOTIF_T03_SCHEDULED_DATE` отдельно хранит назначенную дату T-03, поэтому scheduled-событие не маскируется под уже отправленное.

Для каждого типа `NotificationAgent` открывает отдельную транзакцию, блокирует бронь через `ReservationService::lockNotificationBooking()` (`SELECT ... FOR UPDATE`) и повторно проверяет под блокировкой:

1. Триггер всё ещё наступил: `DATE_FROM=today` для T-01, `RETURN_DATE=today` для T-02, `NOTIF_T03_SCHEDULED_DATE=today` и `IS_OVERDUE=Y` для T-03.
2. Соответствующий sent-маркер не равен текущей дате МСК.
3. Статус брони допускает уведомление.

Только после успешного `Event::send()` основного письма выполняется `BookingTable::update($id, [$marker => $today])` и commit. `false`, неуспешный result или exception откатывают транзакцию; маркер не записывается, ошибка логируется, остальные типы и брони продолжают обработку.

**Гарантия кода:** не более одного основного письма каждого типа в сутки на одну броню при повторных и конкурентных запусках через этот agent. На следующие сутки сам маркер отправку не инициирует: требуется новый наступивший триггер. Как и для любой внешней почтовой очереди, авария процесса после принятия письма Bitrix, но до commit маркера, не может быть атомарной с БД.

### Копии группы «Внутренние коммуникации»

После успешной основной отправки и commit sent-маркера agent читает `Option vk_emails` заново и последовательно отправляет копии через тот же `ENPLUS_T01/T02/T03` с подменой `EMAIL`/`USER_EMAIL`. Каждый получатель изолирован собственным try/catch; `false`, неуспешный result и exception пишутся в Debug, остальные адреса продолжаются. Ошибка копии или невалидная JSON-конфигурация не откатывает основное письмо и маркер. При ошибке основного письма копии не запускаются.

Значение Option — канонический JSON-массив: строки trim, адреса приводятся к lowercase, дубликаты удаляются, каждый адрес проходит `FILTER_VALIDATE_EMAIL`. Обновление выполняется через существующий R2 `nsi.settings.update`; простой textarea editor в `nsi.panel` принимает адреса построчно и не использует HTML-рендеринг. Специальный `vkemail.update` и детальный add/remove UI относятся к task-131 и здесь не используются.

---

## 6. Настройки уведомлений в НСИ

| Параметр (`b_option.NAME`) | Тип | Описание |
|---------------------------|-----|---------|
| `contact_name` | string | ФИО ответственного за выдачу (OQ-4) |
| `contact_email` | string | Email ответственного (OQ-4) |
| `issue_location` | string | Место выдачи (OQ-4, по умолчанию пусто) |
| `return_location` | string | Место возврата; если пусто, используется `issue_location` |
| `backup_email` | string | Резервный email (болезнь/отпуск ответственного) |
| `vk_emails` | JSON array | Email-адреса группы «Внутренние коммуникации» (Phase 2) |

---

## 7. Последовательность событий для одной брони

```
СОЗДАНИЕ БРОНИ
  │
  ├─ Система планирует T-01 на DATE_FROM
  └─ Система планирует T-02 на RETURN_DATE

ЕЖЕДНЕВНЫЙ АГЕНТ (00:30 МСК)
  ├─ DATE_FROM = сегодня → отправить T-01 → NOTIF_T01_DATE = сегодня
  └─ RETURN_DATE = сегодня → отправить T-02 → NOTIF_T02_DATE = сегодня

АГЕНТ ПРОСРОЧКИ (12:00 МСК)
  └─ RETURN_DATE < сегодня, STATUS = issued
       → IS_OVERDUE = Y
       → NOTIF_T03_SCHEDULED_DATE = завтра (след. рабочий день)

СЛЕДУЮЩИЙ ДЕНЬ (агент 00:30)
  └─ NOTIF_T03_SCHEDULED_DATE = сегодня, NOTIF_T03_DATE != сегодня
       → отправить T-03 → NOTIF_T03_DATE = сегодня; scheduled-дата сохраняется
```

---

## 8. HTML-шаблоны

Установочные шаблоны находятся в `lib/mail/event/t01event.php`, `t02event.php`, `t03event.php` и регистрируются для сайта из опции `mail_site_id` (по умолчанию `s1`). Все динамические значения в HTML используют макросы `#HTML_*#`.

Темы писем задаются в тех же файлах (`SUBJECT`); при расхождении верен код:

| Шаблон | Тема |
|--------|------|
| T-01 | `Напоминание: карты выдаются сегодня, #DATE_FROM#` |
| T-02 | `Напоминание: срок возврата сегодня, #RETURN_DATE#` |
| T-03 | `Просрочен возврат промо-карт по брони № #BOOKING_ID#` |

Копии для группы «Внутренние коммуникации» отправляются тем же почтовым событием с той же темой.

Пример фрагмента T-01:

```html
<html lang="ru">
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #0b62d0;">Напоминание: карты выдаются сегодня</h2>
  <p>Уважаемый(ая) <strong>#HTML_USER_NAME#</strong>,</p>
  <p>Сегодня (<strong>#HTML_DATE_FROM#</strong>) начинается ваше бронирование промо-карт Третьяковской галереи.</p>
  <table style="border-collapse: collapse; width: 100%; margin: 16px 0;">
    <tr><td>Дата получения</td><td>#HTML_DATE_FROM#</td></tr>
    <tr><td>Количество карт</td><td>#HTML_CARD_QTY# шт.</td></tr>
    <tr><td>Место получения</td><td>#HTML_ISSUE_LOCATION#, #HTML_ISSUE_WINDOW#</td></tr>
    <tr><td>Срок возврата</td><td>#HTML_RETURN_DATE#, #HTML_RETURN_DEADLINE#</td></tr>
  </table>
  <p>Ответственный: #HTML_CONTACT_NAME#,
    <a href="mailto:#HTML_CONTACT_EMAIL#">#HTML_CONTACT_EMAIL#</a>.</p>
  <p>Резервный контакт: #HTML_BACKUP_EMAIL#.</p>
</body>
</html>
```

T-02 содержит `#HTML_RETURN_DATE#`, `#HTML_RETURN_LOCATION#`, `#HTML_RETURN_DEADLINE#` и контакт администратора. T-03 содержит `#HTML_RETURN_DATE#`, `#HTML_OVERDUE_DATE#`, `#HTML_CONTACT_EMAIL#` и `#HTML_ADMIN_EMAIL#`.

---

## 9. Открытые вопросы

| OQ | Статус | Влияние |
|----|--------|---------|
| OQ-4: Контактные данные ответственного | ⚠️ Нужно заполнить до тестирования | `#CONTACT_NAME#`, `#CONTACT_EMAIL#` в шаблонах — плейсхолдеры |
| OQ-3 (Phase 2): Экспорт журнала событий | Не блокирует Phase 1 | Влияет на `eventlog.list` API |

**Действие по OQ-4:** заказчик должен предоставить имя/email ответственного и фактические места выдачи/возврата до проверки на демостенде. Production-значения не выдумываются: `contact_name`, `contact_email`, `issue_location`, `return_location` по умолчанию пустые. Письма явно показывают `[не указано в настройках модуля]`; пустой `contact_email` использует `backup_email`. Тесты применяют только fixture-значения `*.example.test`.
