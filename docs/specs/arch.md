# Архитектура модуля `enplus.booking`

**Платформа:** 1С-Битрикс: Управление сайтом 26.800.0  
**PHP:** 8.2 (readonly properties, enums, named arguments, fibers доступны)  
**СУБД:** MySQL 8.0+ (InnoDB)  
**Frontend:** Vue 2.6 (компоненты, подключаемые в Bitrix-шаблонах; axios/BX.ajax для вызовов API)  
**Namespace:** `\Beta\Enplus\Booking`  
**Расположение:** `/local/modules/enplus.booking/`

---

## 1. Файловая структура

```
/local/modules/enplus.booking/
│
├── install/
│   ├── index.php                   # Установщик модуля (DoInstall / DoUninstall)
│   ├── db/
│   │   └── mysql/
│   │       ├── install.sql         # Создание таблиц
│   │       └── uninstall.sql       # Удаление таблиц
│   └── unstep1.php
│
├── lib/
│   │
│   ├── model/                      # ORM-сущности D7
│   │   ├── booking.php             # BookingTable
│   │   ├── cardstock.php           # CardStockTable
│   │   ├── closeddate.php          # ClosedDateTable
│   │   ├── bookinglimit.php        # BookingLimitTable
│   │   └── eventlog.php            # EventLogTable (insert-only, Phase 2)
│   │
│   ├── service/                    # Бизнес-логика
│   │   ├── bookingservice.php      # Создание, отмена, TTL, recalcStock
│   │   ├── availabilityservice.php # Расчёт матрицы доступности
│   │   ├── reservationservice.php  # Атомарное резервирование (SELECT FOR UPDATE)
│   │   ├── validationservice.php   # V-01..V-04, C-01..C-03, МСК
│   │   └── notificationservice.php # Отправка T-01/T-02/T-03
│   │
│   ├── controller/                 # AJAX-контроллеры (\Bitrix\Main\Engine\Controller)
│   │   ├── base.php                # Базовый с проверкой прав (AccessController)
│   │   ├── booking.php             # create, cancel, myList, calcDeadline, update
│   │   ├── admin.php               # issue, close, unissue, unclose, adminList, restore
│   │   ├── nsi.php                 # stock CRUD, closeddate, limits, vkemail, testEmail
│   │   └── eventlog.php            # list (Phase 2)
│   │
│   ├── access/                     # Контроль доступа
│   │   ├── bookingaccesspolicy.php # Implements AccessPolicyInterface
│   │   └── rule/
│   │       ├── canbookrule.php     # R1: создание брони
│   │       ├── canissuerule.php    # R2: выдача карт
│   │       ├── canviewnsirule.php  # R2: панель НСИ
│   │       └── canviewlogrule.php  # R2: журнал событий
│   │
│   ├── agent/                      # CAgent-агенты
│   │   ├── notificationagent.php   # Ежедневные T-01/T-02
│   │   └── overdueagent.php        # Просрочки ≥12:00 МСК + архивирование (Phase 2)
│   │
│   ├── mail/
│   │   └── event/
│   │       ├── t01event.php        # Регистрация типа ENPLUS_T01
│   │       ├── t02event.php        # ENPLUS_T02
│   │       └── t03event.php        # ENPLUS_T03
│   │
│   ├── import/                     # Phase 2: импорт производственного календаря
│   │   ├── xmlcalendarparser.php
│   │   ├── jsoncalendarparser.php
│   │   └── icalparser.php
│   │
│   └── dto/
│       └── bookingdto.php          # Data Transfer Object для создания/обновления брони
│
├── /local/components/enplus/       # Компоненты (вне папки модуля)
│   ├── booking.form/               # Страница бронирования + матрица (R1)
│   │   ├── class.php
│   │   ├── templates/default/template.php
│   │   └── templates/default/script.js
│   ├── booking.my/                 # Личный кабинет сотрудника (R1)
│   ├── admin.board/                # Рабочее место администратора (R2)
│   │   ├── class.php
│   │   ├── templates/default/template.php
│   │   └── templates/default/script.js
│   └── nsi.panel/                  # Панель НСИ (R2)
│
├── options.php                     # Настройки модуля
├── default_option.php              # Значения по умолчанию (L-01..L-07)
└── include.php                     # Автозагрузка Composer/PSR-4
```

---

## 2. Слои архитектуры

```
┌─────────────────────────────────────────────────────────┐
│  Presentation Layer                                      │
│  /local/components/enplus/*/                             │
│  Bitrix-компоненты, PHP-шаблоны, Vue 2.6 компоненты,    │
│  JS (BX.ajax / axios для вызовов API)                    │
└───────────────────────┬─────────────────────────────────┘
                        │ BX.ajax.runAction / HTTP
┌───────────────────────▼─────────────────────────────────┐
│  Controller Layer                                        │
│  lib/controller/*.php                                    │
│  extends \Bitrix\Main\Engine\Controller                  │
│  Проверка прав → вызов Service → ответ JSON              │
└───────────────────────┬─────────────────────────────────┘
                        │
┌───────────────────────▼─────────────────────────────────┐
│  Service Layer                                           │
│  lib/service/*.php                                       │
│  BookingService, AvailabilityService, ReservationService │
│  ValidationService, NotificationService                  │
│  Бизнес-правила + транзакции БД                          │
└───────────────────────┬─────────────────────────────────┘
                        │
┌───────────────────────▼─────────────────────────────────┐
│  ORM Layer                                               │
│  lib/model/*.php                                         │
│  DataManager D7: BookingTable, CardStockTable,           │
│  ClosedDateTable, BookingLimitTable, EventLogTable       │
└───────────────────────┬─────────────────────────────────┘
                        │
┌───────────────────────▼─────────────────────────────────┐
│  Database (MySQL)                                        │
│  b_enplus_booking, b_enplus_card_stock,                  │
│  b_enplus_closed_date, b_enplus_event_log                │
└─────────────────────────────────────────────────────────┘
```

---

## 3. Схема взаимодействия компонентов

```
Сотрудник (R1)                     Администратор (R2)
     │                                      │
     ▼                                      ▼
booking.form (component)          admin.board (component)
     │  BX.ajax.runAction()               │  BX.ajax.runAction()
     ▼                                    ▼
BookingController                 AdminController
     │                                    │
     ├─► ValidationService ◄──────────────┤
     │        │ V-01..V-04, МСК           │
     ├─► ReservationService               │
     │        │ SELECT FOR UPDATE         │
     │        ▼                           │
     ├─► BookingTable (ORM)               │
     │   ├── CardStockTable ◄─────────────┤
     │   └── ClosedDateTable              │
     │                                    │
     └─► NotificationService              │
              │ \Bitrix\Mail\Event         │
              ▼                           │
         Email → R1 + R2 + VK-group       │
                                          │
              CAgent (ежедневно)          │
              ├── NotificationAgent       │
              │   T-01 / T-02             │
              └── OverdueAgent ≥12:00 МСК │
                  T-03, IS_OVERDUE=Y      │
                  Archive (Phase 2)       │
```

---

## 4. Инициализация модуля

```php
// include.php — подключение Composer-автозагрузчика
require_once $_SERVER['DOCUMENT_ROOT'] . '/local/vendor/autoload.php';

// PSR-4 в local/composer.json:
// "Beta\\Enplus\\Booking\\": "local/modules/enplus.booking/lib/"
// После изменения: composer dump-autoload

// Регистрация политики доступа
\Bitrix\Main\Access\AccessController::addPolicy(
    'enplus.booking',
    \Beta\Enplus\Booking\Access\BookingAccessPolicy::class
);

// DI-контейнер: ServiceLocator + константы ServiceList
$serviceLocator = \Bitrix\Main\DI\ServiceLocator::getInstance();
// Ключи зарегистрированы в Beta\Enplus\ServiceList::*
// Например: $serviceLocator->get(\Beta\Enplus\ServiceList::BOOKING_SERVICE)
```

---

## 4а. DI-контейнер

Зависимости внутри модуля разрешаются через `\Bitrix\Main\DI\ServiceLocator::getInstance()`. Ключи сервисов определены как константы в `Beta\Enplus\ServiceList` (класс находится в пространстве имён проекта, реализован вне этого модуля):

```php
use Bitrix\Main\DI\ServiceLocator;
use Beta\Enplus\ServiceList;

$locator        = ServiceLocator::getInstance();
$bookingService = $locator->get(ServiceList::BOOKING_SERVICE);
```

Регистрация сервисов модуля происходит в `install/index.php::DoInstall()` или через `local/php_interface/init.php`.

---

## 5. Деплой и сборка

**CI/CD:** GitLab CI (`.gitlab-ci.yml`)  
**Пайплайн (прод-бэкенд):** `ssh $STAGE_SERVER "cd www; git pull"` → `cd www/local; composer install` → `php modules/sprint.migration/tools/migrate.php up`  
**Миграции БД:** модуль `sprint.migration`; запуск: `migrate.php up`  
**Frontend:** Vue 2.6 компоненты, встраиваемые в Bitrix-шаблоны; сборка через webpack (`local/package.json`); артефакт → `/_html/`; команда: `npm run build`. Компоненты вызывают эндпоинты модуля через `BX.ajax.runAction` или `axios`.

---

## 6. Технические ограничения

| Параметр | Значение | Код |
|---------|----------|-----|
| Макс. карт в брони | 6 | L-01 |
| Горизонт бронирования | T+7 дней | L-02 |
| Одна активная бронь | 1 на пользователя | L-03 |
| Таймаут формы | 30 мин | L-04 |
| Дедлайн бронирования сегодня | 16:00 МСК | L-05 |
| Окно выдачи карт | 14:00–18:00 | L-06 |
| Дедлайн возврата | до 12:00 след. раб. дня | L-07 |
| Часовая зона всех проверок | Europe/Moscow (UTC+3) | — |

---

## 7. Стандарты и соглашения по коду

| Аспект | Стандарт |
|--------|---------|
| Стиль PHP-кода | **PSR-12** (форматирование) + **PSR-1** (базовые соглашения) |
| Автозагрузка | PSR-4 через Composer (`\Beta\Enplus\Booking\` → `lib/`); vendor-путь `/local/vendor/autoload.php`; запись в `local/composer.json`: `"Beta\\Enplus\\Booking\\": "local/modules/enplus.booking/lib/"` |
| PHP-версия | 8.2: использовать `readonly` свойства, `enum`, именованные аргументы где уместно |
| Типизация | Строгая (`declare(strict_types=1)` в каждом файле), возвращаемые типы обязательны |
| Frontend | Vue 2.6 SFC или inline-компоненты; не писать логику в `script.js` вне компонента |
| Именование таблиц | Префикс `b_enplus_`, snake_case, ENGINE=InnoDB, charset utf8mb4 |
