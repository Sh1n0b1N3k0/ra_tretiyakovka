#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="${1:-$ROOT/.artifacts/a-layout}"
KIT="$ROOT/docs/design/a-layout-kit"
mkdir -p "$OUT"

cat > "$OUT/reference.scss" <<'SCSS'
@import "global/variables";
@import "global/mixins";
@import "global/functions";
@import "global/typography";
@import "global/fonts";
@import "global/reboot";
@import "global/common";
@import "components/atoms/button";
@import "components/atoms/control";
@import "components/atoms/input";
@import "components/atoms/tag";
@import "components/atoms/card";
@import "components/atoms/link";
SCSS

cd "$ROOT"
npm exec --yes --package=sass@1.77.8 -- sass \
  --load-path="$KIT/src/sass" \
  "$OUT/reference.scss" "$OUT/a-layout.css" --no-source-map

python3 - "$OUT/a-layout.css" <<'PY'
from pathlib import Path
import sys
path = Path(sys.argv[1])
path.write_text(path.read_text().replace(
    '@a-layout/src/fonts', '/docs/design/a-layout-kit/src/fonts'
))
PY
