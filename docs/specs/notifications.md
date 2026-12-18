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

## 2. Регистрация типов событий

```php
// lib/mail/event/t01event.php
\Bitrix\Main\Mail\EventType::add([
    'LID'          => SITE_ID,
    'EVENT_NAME'   => 'ENPLUS_T01',
    'NAME'         => 'Напоминание о выдаче промо-карт (T-01)',
    'DESCRIPTION'  => 'Отправляется в день начала бронирования',
    'SORT'         => 100,
]);

// Аналогично ENPLUS_T02, ENPLUS_T03 в t02event.php, t03event.php
```

Регистрация вызывается в `install/index.php::DoInstall()`.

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
| `#ISSUE_LOCATION#` | Место выдачи | ресепшн 5 эт. Эн+ |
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
        $fields['ISSUE_LOCATION'] = 'ресепшн 5 эт. Эн+';
        $fields['ISSUE_WINDOW']   = '14:00–18:00';

        // Основное письмо владельцу
        self::send('ENPLUS_T01', $fields, $booking['OWNER_EMAIL']);

        // Копии группе ВК (Phase 2)
        self::sendToVkGroup('ENPLUS_T01', $fields);
    }

    // Отправка T-02
    public static function sendT02(array $booking): void
    {
        $fields = self::getBaseFields($booking);
        $fields['RETURN_DEADLINE'] = 'до 12:00';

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
            'CONTACT_NAME'  => Option::get(self::MODULE_ID, 'contact_name', '[не указано]'),
            'CONTACT_EMAIL' => Option::get(self::MODULE_ID, 'contact_email', '[не указано]'),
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
        // Формат: "20 декабря 2026 (вторник)"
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

**Принцип:** поля `NOTIF_T01_DATE`, `NOTIF_T02_DATE`, `NOTIF_T03_DATE` в таблице `b_enplus_booking`.

```php
// В NotificationAgent::run() перед каждой отправкой:
$today = date('Y-m-d');

$alreadySentT01 = $booking['NOTIF_T01_DATE']
    && $booking['NOTIF_T01_DATE'] instanceof \Bitrix\Main\Type\Date
    && $booking['NOTIF_T01_DATE']->format('Y-m-d') === $today;

if (!$alreadySentT01) {
    NotificationService::sendT01($booking);
    BookingTable::update($booking['ID'], [
        'NOTIF_T01_DATE' => new \Bitrix\Main\Type\DateTime()
    ]);
}
```

**Гарантия:** не более одного письма каждого типа в сутки на одну бронь.

---

## 6. Настройки уведомлений в НСИ

| Параметр (`b_option.NAME`) | Тип | Описание |
|---------------------------|-----|---------|
| `contact_name` | string | ФИО ответственного за выдачу (OQ-4) |
| `contact_email` | string | Email ответственного (OQ-4) |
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
       → NOTIF_T03_DATE = завтра (след. рабочий день)

СЛЕДУЮЩИЙ ДЕНЬ (агент 00:30)
  └─ NOTIF_T03_DATE = сегодня, NOT yet sent today
       → отправить T-03 → NOTIF_T03_DATE = сегодня (обновить)
```

---

## 8. HTML-шаблоны (пример T-01)

Темы писем (каноничные формулировки):

| Шаблон | Тема |
|--------|------|
| T-01 | Напоминание: карты промо-музея — выдача #DATE_FROM# |
| T-02 | Напоминание: карты промо-музея — возврат #RETURN_DATE# |
| T-03 | Просрочен возврат промо-карт |

Шаблон создаётся в **Настройки → Почтовые шаблоны** Битрикс24 для типа `ENPLUS_T01`:

```html
<!-- Тема: Напоминание: карты промо-музея — выдача #DATE_FROM# -->
<html>
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #0b62d0;">Напоминание о получении промо-карт</h2>
  <p>Уважаемый(ая) <strong>#USER_NAME#</strong>,</p>
  <p>
    Сегодня (<strong>#DATE_FROM#</strong>) начинается ваше бронирование
    промо-карт Третьяковской галереи.
  </p>
  <table style="border-collapse: collapse; width: 100%; margin: 16px 0;">
    <tr>
      <td style="padding: 8px; border: 1px solid #dee2e6; background: #f8fafc; font-weight: bold;">Дата получения</td>
      <td style="padding: 8px; border: 1px solid #dee2e6;">#DATE_FROM#</td>
    </tr>
    <tr>
      <td style="padding: 8px; border: 1px solid #dee2e6; background: #f8fafc; font-weight: bold;">Дата возврата</td>
      <td style="padding: 8px; border: 1px solid #dee2e6;">#RETURN_DATE# до #RETURN_DEADLINE#</td>
    </tr>
    <tr>
      <td style="padding: 8px; border: 1px solid #dee2e6; background: #f8fafc; font-weight: bold;">Количество карт</td>
      <td style="padding: 8px; border: 1px solid #dee2e6;">#CARD_QTY# шт.</td>
    </tr>
    <tr>
      <td style="padding: 8px; border: 1px solid #dee2e6; background: #f8fafc; font-weight: bold;">Место получения</td>
      <td style="padding: 8px; border: 1px solid #dee2e6;">#ISSUE_LOCATION#, #ISSUE_WINDOW#</td>
    </tr>
  </table>
  <p>По вопросам: <a href="mailto:#CONTACT_EMAIL#">#CONTACT_NAME#</a></p>
  <p style="color: #888; font-size: 12px;">
    Это автоматическое уведомление. Резервный контакт: #BACKUP_EMAIL#
  </p>
</body>
</html>
```

---

## 9. Открытые вопросы

| OQ | Статус | Влияние |
|----|--------|---------|
| OQ-4: Контактные данные ответственного | ⚠️ Нужно заполнить до тестирования | `#CONTACT_NAME#`, `#CONTACT_EMAIL#` в шаблонах — плейсхолдеры |
| OQ-3 (Phase 2): Экспорт журнала событий | Не блокирует Phase 1 | Влияет на `eventlog.list` API |

**Действие по OQ-4:** заказчик должен предоставить имя и email ответственного за выдачу до начала тестирования уведомлений. До этого в письмах будет `[не указано]`.
