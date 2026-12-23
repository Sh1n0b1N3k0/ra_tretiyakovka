# Локальное развёртывание enplus.booking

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
| `./local/modules/enplus.booking`   | `/var/www/html/local/modules/enplus.booking`                             |
| `./migrations`                          | `/var/www/html/local/php_interface/migrations/enplus.booking`            |
| `./docker/nginx.conf`                   | `/etc/nginx/sites-enabled/default`                                            |

Данные MySQL хранятся в именованном томе `db_data` (не удаляются при `make down`).  
Для полной очистки: `docker compose down -v`.

## Troubleshooting

**Контейнер `app` не поднимается** — проверьте, что образ `BITRIX_IMAGE` доступен:
```bash
docker pull $BITRIX_IMAGE
```

## Закрытый контур: дистрибутив ядра из artifacts/

Папка `artifacts/` (в `.gitignore`, в VCS не коммитится) содержит лицензионный
дистрибутив «1С-Битрикс: Управление сайтом» (редакция Бизнес, ядро 26.150.0):

| Файл | Назначение |
|------|-----------|
| `artifacts/business_encode.tar` | Дистрибутив ядра (~787 МБ): `bitrix/`, `index.php`, `.htaccess`, `.access.php`, `upload/` |
| `artifacts/business_encode.tar.sha256` | Контрольная сумма архива |
| `artifacts/site/` | Распакованное ядро (получается таргетом ниже) |

Перенос в закрытый контур — два способа:

1. **Через git (рекомендуется):** дистрибутив разбит на части по 90 МБ в
   `dist/bitrix/` и хранится в репозитории. В контуре:
   ```bash
   make bitrix-assemble   # собирает artifacts/business_encode.tar + проверка sha256
   ```
2. **Носитель:** скопировать `artifacts/business_encode.tar` +
   `business_encode.tar.sha256` напрямую.

Дальше всё воспроизводится из репозитория:

```bash
# Распаковать (make bitrix-extract делает то же самое, включая проверку checksum)
make bitrix-extract

# Поднять контейнеры с подменой ядра файлами из artifacts/site
docker compose -f docker-compose.yml -f docker-compose.bitrix.yml up -d
```

Override `docker-compose.bitrix.yml` монтирует ядро поверх docroot контейнера —
пригоден с любым базовым образом `BITRIX_IMAGE`. Установку БД выполнить через
веб-инсталлятор (`http://localhost`, файл `install.config` дистрибутива),
либо восстановить backup демостенда.

**MySQL не готов** — контейнер `app` ждёт healthcheck MySQL, подождите 30–60 сек после `make up`.

**Порт 80 занят** — измените маппинг в `docker-compose.yml`: `"8080:80"` и откройте http://localhost:8080.
