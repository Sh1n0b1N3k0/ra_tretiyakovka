# Локальное развёртывание tretyakovka.booking

## Требования

- Docker Desktop 4.x+ или Docker Engine 24+
- Доступ к Docker-реестру с образом Битрикс (`BITRIX_IMAGE`)

## Быстрый старт

### 1. Создать `.env`

```bash
cp .env.example .env
```

Открыть `.env` и заполнить:

| Переменная      | Описание                                      | Пример                                    |
|-----------------|-----------------------------------------------|-------------------------------------------|
| `BITRIX_IMAGE`  | Полное имя образа Битрикс из внутреннего реестра | `registry.example.com/bitrix:8.2-latest` |
| `DB_PASSWORD`   | Пароль root-пользователя MySQL               | `secret`                                  |
| `DB_NAME`       | Имя БД (по умолчанию `prj`)                  | `prj`                                     |
| `CRYPTO_KEY`    | Ключ шифрования Битрикс                      | 32-символьная строка                      |

### 2. Запустить контейнеры

```bash
make up
```

Сервисы после запуска:
- **Сайт:** http://localhost
- **MySQL:** localhost:3306

### 3. Применить миграции

```bash
make migrate
```

## Доступные команды

| Команда        | Действие                                      |
|----------------|-----------------------------------------------|
| `make up`      | Поднять контейнеры в фоне                     |
| `make down`    | Остановить и удалить контейнеры               |
| `make migrate` | Применить миграции (sprint.migration)         |
| `make test`    | Запустить PHPUnit                             |
| `make lint`    | Запустить phpcs (PSR-12)                      |
| `make shell`   | Открыть bash-сессию внутри контейнера app     |

## Структура томов

| Локальный путь                          | Путь в контейнере                                                             |
|-----------------------------------------|-------------------------------------------------------------------------------|
| `./local/modules/tretyakovka.booking`   | `/var/www/html/local/modules/tretyakovka.booking`                             |
| `./migrations`                          | `/var/www/html/local/php_interface/migrations/tretyakovka.booking`            |
| `./docker/nginx.conf`                   | `/etc/nginx/sites-enabled/default`                                            |

Данные MySQL хранятся в именованном томе `db_data` (не удаляются при `make down`).  
Для полной очистки: `docker compose down -v`.

## Troubleshooting

**Контейнер `app` не поднимается** — проверьте, что образ `BITRIX_IMAGE` доступен:
```bash
docker pull $BITRIX_IMAGE
```

**MySQL не готов** — контейнер `app` ждёт healthcheck MySQL, подождите 30–60 сек после `make up`.

**Порт 80 занят** — измените маппинг в `docker-compose.yml`: `"8080:80"` и откройте http://localhost:8080.
