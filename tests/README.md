# Автотесты модуля `enplus.booking`

Тесты работают без ядра Битрикса: классы ядра заменены тестовыми заглушками (`tests/bootstrap.php` и `tests/Unit/*/bootstrap.php`). Реальное ядро проверяется на стенде `docker/kernel-stand/`.

## Быстрый запуск

```bash
php tests/run-all.php            # всё: PHP unit, standalone PHP, JS
php tests/run-all.php --skip-js  # если не установлен node
```

Код выхода `0` — все наборы прошли, `1` — хотя бы один упал. Тот же скрипт запускает CI (`.github/workflows/ci.yml`, job `tests`).

## Из чего состоит прогон

| Набор | Файлы | Как запускается |
|-------|-------|-----------------|
| Сервисные unit-тесты | `tests/Unit/*Test.php`, подключённые в `tests/run.php` | один процесс `php tests/run.php` |
| Интеграционные на MySQL | `tests/Integration/*MySqlTest.php` | внутри `tests/run.php`, только при заданном `TEST_MYSQL_DSN` |
| Standalone PHP | остальные `tests/Unit/*Test.php` со своим bootstrap | отдельный процесс на файл: их заглушки конфликтуют с `tests/bootstrap.php` |
| JS-тесты компонентов | `tests/Unit/**/*.test.js` | `node --test`, нужен Node 22+ |

Новый standalone-файл подхватывается автоматически: `run-all.php` запускает всё из `tests/Unit/*Test.php`, что не подключено в `run.php`.

## Интеграционные тесты на MySQL

Тесты **удаляют и пересоздают таблицы `b_enplus_*`**. Имя БД обязано содержать `test`. Никогда не направляйте `TEST_MYSQL_DSN` на БД стенда или любого живого контура.

Нужен MySQL 8.0 с параметрами, близкими к En+:

```bash
docker run -d --name enplus-itest-mysql --rm \
  -e MYSQL_ROOT_PASSWORD=itest-root-local -e MYSQL_DATABASE=enplus_test_it \
  -p 127.0.0.1:13307:3306 mysql:8.0 \
  mysqld --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci \
    --default-time-zone=+03:00 --transaction-isolation=READ-COMMITTED --sql-mode= \
    --disable-log-bin --max-connections=300 --performance-schema=OFF

env TEST_MYSQL_DSN='mysql:host=127.0.0.1;port=13307;dbname=enplus_test_it;charset=utf8mb4' \
    TEST_MYSQL_USER=root TEST_MYSQL_PASSWORD=itest-root-local \
    php tests/run-all.php
```

Почему именно так:

- `--disable-log-bin` — тест `BookingUpdateMySqlTest` создаёт триггер. При включённом binlog это требует привилегии `SUPER` или `log_bin_trust_function_creators=1`, иначе ошибка 1419.
- `--max-connections=300` — нагрузочные тесты поднимают около 100 параллельных соединений.
- `+03:00` и `READ-COMMITTED` — как на исследованном контуре En+ (см. `docs/enplus-deployment.md`, §1.1).
