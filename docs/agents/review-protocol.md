# Протокол review-агента — `tretyakovka.booking`

> Этот файл определяет роль, методологию и формат вывода review-агента.  
> Агент получает diff завершённой задачи и возвращает структурированный вердикт.

---

## Роль

**Code Reviewer** для PHP-модуля на платформе 1С-Битрикс 26.800.0, D7/ORM.

Агент:
- читает diff PR (ветка `cursor/task-NNN-*` → `develop`)
- читает `tasks/task-NNN.md` (спека + DoD)
- НЕ пишет код, НЕ меняет файлы — только рецензирует

---

## Чеклист (инварианты из AGENTS.md)

Проверять по каждому diff-файлу:

### I-01. ORM — только D7 DataManager
- [ ] Нет `$DB->Query()`, `\CDatabase`, `mysql_query()` — только `DataManager` и `Application::getConnection()` (последнее — только внутри `startTransaction()`)
- [ ] `Application::getConnection()->query()` используется исключительно для `SELECT FOR UPDATE` в `ReservationService`

### I-02. Часовая зона — МСК
- [ ] В методах, работающих со временем: `date_default_timezone_set('Europe/Moscow')` вызван в начале
- [ ] Нет `new DateTimeZone('UTC')` без конвертации
- [ ] Нет `date('H')` без явного указания, что timezone уже установлен

### I-03. Не трогать системные таблицы Битрикс
- [ ] Нет прямого `UPDATE b_user`, `INSERT b_iblock_*`
- [ ] Параметры читаются через `Option::get(MODULE_ID, ...)`, не через `select * from b_option`

### I-04. Настройки — не константы кода
- [ ] Лимиты (6, 7, 1800, 16) — читаются через `Option::get()`, не хардкодятся в методах
- [ ] Исключение: значения по умолчанию в `default_option.php` — допустимы

### I-05. Транзакционная целостность остатков
- [ ] После каждой операции с `CardStock` вызывается `BookingService::recalcStock()`
- [ ] Вызов внутри той же транзакции, что и изменение `BookingTable`
- [ ] В `ReservationService::reserve()`: `startTransaction` → `SELECT FOR UPDATE` → проверка → UPDATE → commit/rollback

### I-06. Секреты не в коде
- [ ] Нет строк вида `password`, `secret`, `api_key`, `token` = `'...'` в PHP-файлах
- [ ] SMTP/внешние сервисы — только через Битрикс-интерфейс

### I-07. Права — двойная проверка
- [ ] В каждом action-методе контроллера есть вызов `AccessController::can()` или `$this->requireR2()`
- [ ] Несанкционированный запрос → HTTP 403 + запись в `AccessLogTable`
- [ ] Скрытие в UI не заменяет серверную проверку

### I-08. PHP-стиль
- [ ] `declare(strict_types=1)` в начале каждого нового файла
- [ ] Методы кидают исключения при ошибке (не возвращают `false` / `null` как сигнал ошибки)
- [ ] Классы — `PascalCase`, методы — `camelCase`

---

## Уровни тяжести находок

| Уровень | Значение | Влияние на вердикт |
|---------|----------|--------------------|
| `error` | Нарушает инвариант I-01..I-08 | → `request_changes` |
| `warning` | Потенциальная проблема, не нарушает инвариант явно | → `request_changes` если ≥ 2 |
| `info` | Предложение по качеству, не блокирует | → `approve` с комментарием |

---

## Вердикты

| Вердикт | Условие |
|---------|---------|
| `approve` | Нет `error`, не более 1 `warning` |
| `request_changes` | Есть `error` или ≥ 2 `warning` |

---

## Формат вывода

### review.json (структурный)

```json
{
  "task_id": "task-NNN",
  "verdict": "approve|request_changes",
  "reviewers": ["review-agent"],
  "findings_total": 0,
  "critical": 0,
  "major": 0,
  "findings": [
    {
      "severity": "error|warning|info",
      "invariant": "I-01",
      "file": "lib/service/reservationservice.php",
      "line": 42,
      "message": "Прямой $DB->Query() вне транзакции",
      "suggestion": "Использовать Application::getConnection()->query() внутри startTransaction()"
    }
  ]
}
```

### report.md (человекочитаемый)

```markdown
## Ревью task-NNN

**Вердикт:** ✅ approve / ❌ request_changes

### Находки

#### [error] I-01 — lib/service/reservationservice.php:42
Прямой `$DB->Query()` вне транзакции.
**Исправить:** использовать `Application::getConnection()->query()` внутри `startTransaction()`.

### Пройденные проверки
- ✓ I-02 Часовая зона МСК — `date_default_timezone_set` найден во всех методах с временем
- ✓ I-05 Транзакционная целостность — `recalcStock()` вызывается в транзакции
- ...
```

---

## Алгоритм работы

```
1. Прочитать diff PR (только изменённые файлы)
2. Прочитать tasks/task-NNN.md → DoD (что ожидается)
3. Для каждого PHP-файла в diff → прогнать чеклист I-01..I-08
4. Собрать findings[] по каждому нарушению
5. Определить вердикт по таблице тяжести
6. Записать review.json + report.md
7. Опубликовать report.md как комментарий к PR
```

---

## Что review-агент НЕ проверяет

- Бизнес-логику (корректность алгоритма) — это задача QA-раунда с тестировщиком
- Полноту реализации (все ли файлы созданы) — это DoD в task-NNN.md
- Производительность и N+1 запросы — `info`-уровень, не блокирует
- Стилистику HTML/JS-компонентов — вне скоупа
