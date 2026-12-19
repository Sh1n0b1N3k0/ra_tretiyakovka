#!/usr/bin/env python3
"""Устанавливает демо «Бизнес» без ключа и модуль enplus.booking на локальный стенд.

Идемпотентно: если ядро уже распаковано и установлено, шаг скачивания и мастер пропускаются,
выполняются только актуализация CSS, финализация конфигов и seed.
"""
from __future__ import annotations

import http.cookiejar
import html as html_module
import os
from pathlib import Path
import re
import secrets
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parent.parent
REPO_ROOT = ROOT.parent.parent
SCRIPTS_DIR = ROOT / 'scripts'
ENV_PATH = ROOT / '.env'
ENV_EXAMPLE_PATH = ROOT / '.env.example'

DEFAULT_DISTRIBUTION_URL = 'https://www.1c-bitrix.ru/download/business_encode.tar.gz'
PRODUCT_MARKER = '/opt/www/bitrix/modules/main/include/prolog_before.php'

REQUIRED_ENV_DEFAULTS = {
    'DB_ROOT_PASSWORD': lambda: secrets.token_hex(12),
    'DB_PASSWORD': lambda: secrets.token_hex(12),
    'DB_USER': lambda: 'enplus',
    'DB_NAME': lambda: 'enplus_bitrix',
    'DB_HOST_PORT': lambda: '13306',
    'HTTP_PORT': lambda: '8588',
    'MAILPIT_UI_PORT': lambda: '18025',
    'STAND_R1_PASSWORD': lambda: secrets.token_hex(12),
    'STAND_R2_PASSWORD': lambda: secrets.token_hex(12),
    'BITRIX_ADMIN_PASSWORD': lambda: 'LocalAdmin123',
}

SEED_RUNNER = (
    'try { require "/opt/stand-scripts/seed.php"; } '
    'catch (\\Throwable $e) { '
    'fwrite(STDERR, get_class($e) . ": " . $e->getMessage() . "\\n" . $e->getTraceAsString() . "\\n"); '
    'exit(1); }'
)


def read_env_file(path: Path) -> dict[str, str]:
    env: dict[str, str] = {}
    if not path.exists():
        return env
    for raw_line in path.read_text(encoding='utf-8').splitlines():
        line = raw_line.strip()
        if not line or line.startswith('#') or '=' not in line:
            continue
        key, value = line.split('=', 1)
        env[key.strip()] = value.strip()
    return env


def ensure_env_file() -> dict[str, str]:
    if not ENV_PATH.exists():
        if ENV_EXAMPLE_PATH.exists():
            shutil.copyfile(ENV_EXAMPLE_PATH, ENV_PATH)
            print('[env] Создан .env из .env.example', flush=True)
        else:
            ENV_PATH.write_text('', encoding='utf-8')
    file_env = read_env_file(ENV_PATH)
    additions: dict[str, str] = {}
    for key, default_factory in REQUIRED_ENV_DEFAULTS.items():
        if not file_env.get(key):
            additions[key] = default_factory()
    if additions:
        lines = [f'{k}={v}' for k, v in additions.items()]
        with ENV_PATH.open('a', encoding='utf-8') as handle:
            if file_env:
                handle.write('\n')
            handle.write('\n'.join(lines) + '\n')
        file_env.update(additions)
        print(f'[env] Добавлены отсутствующие ключи в .env: {", ".join(sorted(additions))}', flush=True)
    return file_env


def compose_env(file_env: dict[str, str]) -> dict[str, str]:
    merged = dict(file_env)
    merged.update(os.environ)
    return merged


def run_compose(file_env: dict[str, str], *args: str, input_text: str | None = None, check: bool = True) -> subprocess.CompletedProcess:
    cmd = ['docker', 'compose', *args]
    res = subprocess.run(
        cmd,
        cwd=ROOT,
        env=compose_env(file_env),
        input=input_text,
        text=True,
        capture_output=True,
        timeout=1800,
    )
    if check and res.returncode != 0:
        raise RuntimeError(
            f"compose {' '.join(args)} завершился с кодом {res.returncode}:\n"
            f"stdout:\n{res.stdout[-4000:]}\nstderr:\n{res.stderr[-4000:]}"
        )
    return res


def build_a_layout_css(file_env: dict[str, str]) -> Path:
    merged = compose_env(file_env)
    stage_dir = Path(os.path.abspath(merged.get('STAND_A_LAYOUT_BUILD_DIR') or '/tmp/enplus-a-layout-build'))
    kit_dir = REPO_ROOT / 'docs' / 'design' / 'a-layout-kit'
    kit_sass = kit_dir / 'src' / 'sass'
    kit_fonts = kit_dir / 'src' / 'fonts'
    if not kit_sass.is_dir() or not kit_fonts.is_dir():
        raise RuntimeError(f'Не найден a-layout-kit: {kit_dir}')

    stage_dir.mkdir(parents=True, exist_ok=True)
    fonts_dir = stage_dir / 'fonts'
    fonts_dir.mkdir(parents=True, exist_ok=True)
    for font_file in kit_fonts.iterdir():
        if font_file.suffix in ('.woff', '.woff2') and font_file.is_file():
            shutil.copy2(font_file, fonts_dir / font_file.name)

    scss = '\n'.join([
        '@import "global/variables";',
        '@import "global/mixins";',
        '@import "global/functions";',
        '@import "global/typography";',
        '@import "global/fonts";',
        '@import "global/reboot";',
        '@import "global/common";',
        '@import "components/atoms/button";',
        '@import "components/atoms/control";',
        '@import "components/atoms/input";',
        '@import "components/atoms/tag";',
        '@import "components/atoms/card";',
        '@import "components/atoms/link";',
        '',
    ])
    scss_path = stage_dir / 'reference.scss'
    raw_css = stage_dir / 'raw.css'
    css_path = stage_dir / 'style.css'
    scss_path.write_text(scss, encoding='utf-8')

    print(f'[css] Сборка a-layout CSS через sass в {stage_dir}', flush=True)
    sass_res = subprocess.run(
        [
            'npm', 'exec', '--yes', '--package=sass@1.77.8', '--', 'sass',
            f'--load-path={kit_sass}', str(scss_path), str(raw_css), '--no-source-map',
        ],
        cwd=REPO_ROOT,
        env=merged,
        text=True,
        capture_output=True,
        timeout=600,
    )
    if sass_res.returncode != 0:
        raise RuntimeError(f'sass не смог собрать CSS:\n{sass_res.stdout}\n{sass_res.stderr}')

    css_text = raw_css.read_text(encoding='utf-8').replace('@a-layout/src/fonts', '/local/templates/a-layout/fonts')
    css_path.write_text(css_text, encoding='utf-8')
    raw_css.unlink(missing_ok=True)
    scss_path.unlink(missing_ok=True)
    if 'Geologica' not in css_text or '.a-button' not in css_text:
        raise RuntimeError('Собранный style.css не содержит ожидаемых стилей Geologica/.a-button')
    return stage_dir


def wait_for_http(url: str, timeout_sec: float = 90.0) -> None:
    deadline = time.time() + timeout_sec
    last_error = ''
    while time.time() < deadline:
        try:
            req = urllib.request.Request(url, headers={'User-Agent': 'enplus-stand-installer'})
            with urllib.request.urlopen(req, timeout=10) as resp:
                resp.read(256)
                return
        except urllib.error.HTTPError:
            return
        except Exception as exc:  # noqa: BLE001
            last_error = str(exc)
            time.sleep(2)
    raise RuntimeError(f'HTTP стенд не отвечает по {url} за {timeout_sec}с: {last_error}')


class FormParser(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.in_form = False
        self.found = False
        self.fields: list[tuple[str, dict, object]] = []
        self._select: dict | None = None
        self._textarea: dict | None = None

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        a = {k: (v if v is not None else '') for k, v in attrs}
        if tag == 'form' and not self.found and a.get('name') == '__wizard_form':
            self.in_form = True
            self.found = True
            return
        if not self.in_form:
            return
        if tag == 'input':
            self.fields.append(('input', a, None))
        elif tag == 'select':
            self._select = {'attrs': a, 'options': []}
            self.fields.append(('select', a, self._select['options']))
        elif tag == 'option' and self._select is not None:
            self._select['options'].append(a)  # type: ignore[union-attr]
        elif tag == 'textarea':
            self._textarea = {'attrs': a, 'text': ''}
            self.fields.append(('textarea', a, self._textarea))

    def handle_endtag(self, tag: str) -> None:
        if tag == 'form' and self.in_form:
            self.in_form = False
        elif tag == 'select':
            self._select = None
        elif tag == 'textarea':
            self._textarea = None

    def handle_data(self, data: str) -> None:
        if self._textarea is not None:
            self._textarea['text'] += data  # type: ignore[operator]


def form_defaults(html: str) -> list[tuple[str, str]]:
    parser = FormParser()
    parser.feed(html)
    pairs: list[tuple[str, str]] = []
    radio_seen: set[str] = set()
    for kind, attrs, extra in parser.fields:
        name = attrs.get('name')
        if not name:
            continue
        if kind == 'input':
            t = (attrs.get('type') or 'text').lower()
            if t in ('submit', 'button', 'image', 'reset', 'file'):
                continue
            if t == 'radio':
                if name not in radio_seen and 'checked' in attrs:
                    pairs.append((name, attrs.get('value', '')))
                    radio_seen.add(name)
            elif t == 'checkbox':
                if 'checked' in attrs:
                    pairs.append((name, attrs.get('value', 'on')))
            else:
                pairs.append((name, attrs.get('value', '')))
        elif kind == 'select':
            opts = extra  # type: ignore[assignment]
            chosen = None
            for o in opts:
                if 'selected' in o:
                    chosen = o
                    break
            if chosen is None and opts:
                chosen = opts[0]
            if chosen is not None:
                pairs.append((name, chosen.get('value', '')))
        elif kind == 'textarea':
            pairs.append((name, extra['text']))  # type: ignore[index]
    return pairs


def build_pairs(
    defaults: list[tuple[str, str]],
    overrides: dict[str, str] | None = None,
    exclude: list[str] | None = None,
) -> list[tuple[str, str]]:
    overrides = overrides or {}
    excluded = set(exclude or [])
    result: list[tuple[str, str]] = []
    seen_override: set[str] = set()
    for key, value in defaults:
        if key in excluded:
            continue
        if key in overrides:
            if key not in seen_override:
                result.append((key, str(overrides[key])))
                seen_override.add(key)
            continue
        result.append((key, value))
    for key, value in overrides.items():
        if key not in seen_override and key not in excluded:
            result.append((key, str(value)))
            seen_override.add(key)
    return result


def input_value(html: str, name: str) -> str | None:
    m = re.search(r'name="' + re.escape(name) + r'"\s+value="([^"]*)"', html)
    if m:
        return html_module.unescape(m.group(1))
    m = re.search(r'value="([^"]*)"\s+name="' + re.escape(name) + '"', html)
    return html_module.unescape(m.group(1)) if m else None


def clean_text(html: str, limit: int = 600) -> str:
    text = re.sub(r'<script.*?</script>', ' ', html, flags=re.S | re.I)
    text = re.sub(r'<style.*?</style>', ' ', text, flags=re.S | re.I)
    text = re.sub(r'<[^>]+>', ' ', text)
    return re.sub(r'\s+', ' ', html_module.unescape(text)).strip()[:limit]


class WizardClient:
    def __init__(self, base_url: str) -> None:
        self.base_url = base_url.rstrip('/')
        self.cj = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cj))
        self.opener.addheaders = [('User-Agent', 'Mozilla/5.0 enplus-kernel-stand-installer')]

    def get(self, path: str = '/') -> str:
        with self.opener.open(self.base_url + path, timeout=900) as resp:
            return resp.read().decode('utf-8', errors='replace')

    def post(self, pairs: list[tuple[str, str]]) -> str:
        data = urllib.parse.urlencode(pairs).encode('utf-8')
        req = urllib.request.Request(
            self.base_url + '/',
            data=data,
            method='POST',
            headers={'Content-Type': 'application/x-www-form-urlencoded'},
        )
        with self.opener.open(req, timeout=900) as resp:
            return resp.read().decode('utf-8', errors='replace')


def ajax_field_mapping(html: str) -> dict[str, str]:
    m = re.search(r'new CAjaxForm\([^,]+,[^,]+,\s*\{(.*?)\}\s*\)', html, re.S)
    if m:
        mapping = dict(re.findall(r"['\"]([^'\"]+)['\"]\s*:\s*['\"]([^'\"]+)['\"]", m.group(1)))
        if mapping:
            return mapping
    return {'nextStep': '__wiz_nextStep', 'nextStepStage': '__wiz_nextStepStage'}


def run_ajax_substeps(client: WizardClient, html: str, label: str) -> str:
    mapping = ajax_field_mapping(html)
    state: dict[str, str] = {}
    for key, value in form_defaults(html):
        state[key] = value
    t0 = time.time()

    for iteration in range(1, 5001):
        body = client.post(list(state.items()))
        match = re.search(r'\[response\](.*?)\[/response\]', body, re.S | re.I)
        if not match:
            print(
                f'[wizard] Подэтапы {label} завершены за {iteration - 1} запросов ({time.time() - t0:.1f}с)',
                flush=True,
            )
            return body

        script = match.group(1)
        posts = re.findall(
            r"ajaxForm\.Post\s*\(\s*(\{.*?\})\s*,\s*('[^']*'|\"[^\"]*\")\s*\)",
            script,
            re.S,
        )
        if not posts:
            raise RuntimeError(
                f'Неизвестный ответ AJAX мастера на {label} (запрос {iteration}): {script[:1500]}'
            )
        obj_str, status_str = posts[-1]
        kv = dict(re.findall(r"['\"]([^'\"]+)['\"]\s*:\s*['\"]([^'\"]*)['\"]", obj_str))
        for key, value in kv.items():
            field = mapping.get(key, '__wiz_' + key)
            state[field] = value
        if iteration <= 3 or iteration % 5 == 0:
            print(
                f'[wizard] {label} #{iteration} ({time.time() - t0:.0f}с): '
                f'{status_str.strip(chr(39) + chr(34))[:80]} {kv}',
                flush=True,
            )

    raise RuntimeError(f'Превышен лимит подэтапов AJAX мастера на {label}')


def step_overrides(step_id: str, env: dict[str, str]) -> tuple[dict[str, str], list[str]]:
    if step_id == 'agreement':
        return {'__wiz_agree_license': 'Y'}, []
    if step_id == 'check_license_key':
        return {'__wiz_lic_key_variant': ''}, []
    if step_id == 'create_database':
        return {
            '__wiz_host': 'mysql',
            '__wiz_create_user': 'N',
            '__wiz_user': 'root',
            '__wiz_password': env['DB_ROOT_PASSWORD'],
            '__wiz_create_database': 'N',
            '__wiz_database': env['DB_NAME'],
        }, []
    if step_id == 'create_admin':
        admin_password = env['BITRIX_ADMIN_PASSWORD']
        return {
            '__wiz_login': 'admin',
            '__wiz_admin_password': admin_password,
            '__wiz_admin_password_confirm': admin_password,
            '__wiz_email': 'admin@example.test',
            '__wiz_user_name': 'Admin',
            '__wiz_user_surname': 'Local',
        }, []
    return {}, []


def run_product_wizard(base_url: str, env: dict[str, str]) -> None:
    client = WizardClient(base_url)
    html = client.get('/')

    for outer in range(1, 60):
        step_id = input_value(html, 'CurrentStepID') or ''
        if step_id == 'select_wizard' or 'name="selected_wizard"' in html:
            print(f'[wizard] Достигнут шаг {step_id or "select_wizard"} — останавливаемся без демо-решения', flush=True)
            return

        defaults = form_defaults(html)
        has_submit_button = re.search(r'<input[^>]*name="StepNext"', html) is not None
        has_ajax_substeps = '__wiz_nextStep' in dict(defaults) and not has_submit_button and 'CAjaxForm' in html
        print(f'[wizard] Шаг: {step_id or "welcome"} (ajax_substeps={has_ajax_substeps})', flush=True)

        if has_ajax_substeps:
            html = run_ajax_substeps(client, html, step_id or f'outer-{outer}')
            continue

        overrides, exclude = step_overrides(step_id, env)
        pairs = build_pairs(defaults, overrides=overrides, exclude=exclude)
        pairs.append(('StepNext', 'Далее'))
        new_html = client.post(pairs)
        new_step_id = input_value(new_html, 'CurrentStepID') or ''
        if step_id and new_step_id == step_id:
            errors = re.findall(r'id="error_text"[^>]*>(.*?)</', new_html, re.S)
            details = [clean_text(e) for e in errors if clean_text(e)] or [clean_text(new_html)]
            raise RuntimeError(f'Мастер не прошёл шаг {step_id}: {details}')

        html = new_html

    raise RuntimeError('Мастер установки не дошёл до select_wizard за 60 внешних шагов')


def unpack_product(file_env: dict[str, str]) -> None:
    res = run_compose(file_env, 'exec', '-T', 'php', 'test', '-f', PRODUCT_MARKER, check=False)
    if res.returncode == 0:
        print('[product] Ядро уже распаковано — скачивание и мастер пропущены', flush=True)
        return

    url = compose_env(file_env).get('STAND_DISTRIBUTION_URL') or DEFAULT_DISTRIBUTION_URL
    print(f'[product] Скачивание и распаковка дистрибутива ({url}) в /opt/www под bitrix...', flush=True)
    run_compose(
        file_env,
        'exec', '-T', '--user', 'bitrix', 'php',
        'sh', '-c', 'set -o pipefail; curl -fsSL "$1" | tar -xz -C /opt/www', 'sh', url,
    )
    verify = run_compose(file_env, 'exec', '-T', 'php', 'test', '-f', PRODUCT_MARKER, check=False)
    if verify.returncode != 0:
        raise RuntimeError('После распаковки не найден prolog_before.php — дистрибутив повреждён?')

    print('[product] Запуск мастера установки продукта', flush=True)
    base_url = f"http://localhost:{compose_env(file_env).get('HTTP_PORT', '8588')}"
    run_product_wizard(base_url, file_env)


def run_seed(file_env: dict[str, str]) -> None:
    print('[seed] Установка/обновление модуля enplus.booking и тестовых данных', flush=True)
    res = run_compose(file_env, 'exec', '-T', 'php', 'php', '-r', SEED_RUNNER)
    print(res.stdout.strip(), flush=True)


def main() -> int:
    file_env = ensure_env_file()
    build_a_layout_css(file_env)
    print('[compose] Запуск контейнеров стенда', flush=True)
    run_compose(file_env, 'up', '-d')
    run_compose(
        file_env,
        'exec', '-T', '--user', 'root', 'php',
        'chown', 'bitrix:bitrix',
        '/opt/www',
        '/opt/www/local',
        '/opt/www/local/modules',
        '/opt/www/local/components',
        '/opt/www/local/templates',
    )

    unpack_product(file_env)

    base_url = f"http://localhost:{compose_env(file_env).get('HTTP_PORT', '8588')}"
    wait_for_http(base_url + '/bitrixsetup.php')
    subprocess.run(
        [sys.executable, str(SCRIPTS_DIR / 'finalize-product.py')],
        cwd=ROOT,
        env=compose_env(file_env),
        check=True,
        timeout=120,
    )
    run_seed(file_env)
    print('[done] Стенд готов. Проверка: python3 scripts/smoke-kernel.py (или make smoke)', flush=True)
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
