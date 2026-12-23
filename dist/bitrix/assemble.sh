#!/usr/bin/env bash
# Сборка дистрибутива Битрикс из частей в закрытом контуре.
# Использование: bash dist/bitrix/assemble.sh [целевой_каталог]
# Результат: <каталог>/business_encode.tar (проверенный по sha256)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT_DIR="${1:-$SCRIPT_DIR/../..}"
OUT_FILE="$OUT_DIR/business_encode.tar"

cat "$SCRIPT_DIR"/business_encode.tar.part* > "$OUT_FILE"

if command -v shasum >/dev/null 2>&1; then
  (cd "$OUT_DIR" && shasum -a 256 -c "$SCRIPT_DIR/business_encode.tar.sha256")
else
  echo "shasum не найден — проверьте checksum вручную:" >&2
  cat "$SCRIPT_DIR/business_encode.tar.sha256" >&2
fi

echo "Собран: $OUT_FILE"
