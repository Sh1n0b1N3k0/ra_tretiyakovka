# Дистрибутив ядра «1С-Битрикс: Управление сайтом» (редакция Бизнес)

Ядро 26.150.0. Разбито на части по 90 МБ (лимит GitHub — 100 МиБ на файл).
**Не коммитить в репозиторий целиком** — только через этот каталог `dist/`.

## Сборка в закрытом контуре

```bash
git clone <repo> && cd ra_tretiyakovka
bash dist/bitrix/assemble.sh        # -> artifacts/business_encode.tar (с проверкой sha256)
make bitrix-extract                 # распаковать в artifacts/site
docker compose -f docker-compose.yml -f docker-compose.bitrix.yml up -d
```

Для пересборки частей после обновления дистрибутива:

```bash
split -b 90m -d -a 2 artifacts/business_encode.tar dist/bitrix/business_encode.tar.part
shasum -a 256 artifacts/business_encode.tar > dist/bitrix/business_encode.tar.sha256
```
