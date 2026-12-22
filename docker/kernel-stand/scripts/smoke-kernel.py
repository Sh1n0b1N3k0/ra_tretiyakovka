#!/usr/bin/env python3
"""Повторяемый smoke стенда enplus.booking на реальном ядре Битрикса.

Проверяет реальный AJAX-роутер (BX.ajax.runAction), CSRF, права R1/R2 и AccessLog,
REST-маршруты routing_index.php, остатки и страницы компонентов.
Пароли берутся из .env. Перед проверками снимает активные брони r1second, чтобы повторные
запуски не упирались в лимит активных броней. Возвращает exit code 1 при любом провале.
"""
from __future__ import annotations

import http.cookiejar
import json
import os
from pathlib import Path
import re
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent.parent


def read_env(path: Path) -> dict[str, str]:
    env: dict[str, str] = {}
    for raw in path.read_text(encoding='utf-8').splitlines():
        line = raw.strip()
        if line and not line.startswith('#') and '=' in line:
            key, value = line.split('=', 1)
            env[key.strip()] = value.strip()
    return env


ENV = read_env(ROOT / '.env')
BASE_URL = os.environ.get('STAND_BASE_URL') or f"http://localhost:{ENV.get('HTTP_PORT', '8588')}"
MAILPIT_URL = f"http://localhost:{ENV.get('MAILPIT_UI_PORT', '18025')}"
DB_NAME = ENV.get('DB_NAME', 'enplus_bitrix')


def run_compose(*args: str, input_text: str | None = None) -> subprocess.CompletedProcess:
    res = subprocess.run(
        ['docker', 'compose', *args],
        cwd=ROOT,
        input=input_text,
        text=True,
        capture_output=True,
        timeout=300,
    )
    if res.returncode != 0:
        raise RuntimeError(f"compose {' '.join(args)} failed ({res.returncode}):\n{res.stdout}\n{res.stderr}")
    return res


def sql(query: str) -> str:
    res = run_compose(
        'exec', '-T', '-e', f"MYSQL_PWD={ENV['DB_ROOT_PASSWORD']}", 'mysql',
        'mysql', '-uroot', '--default-character-set=utf8mb4', '-N', '-B', DB_NAME, '-e', query,
    )
    return res.stdout.strip()


def stock_invariant_violations() -> int:
    out = sql('SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED')
    return int(out.strip())


def stock_row(date_ymd: str) -> tuple[int, int, int] | None:
    out = sql(
        f"SELECT TOTAL, RESERVED, AVAILABLE FROM b_enplus_card_stock "
        f"WHERE STOCK_DATE = '{date_ymd}' LIMIT 1"
    )
    if not out:
        return None
    parts = out.splitlines()[0].split('\t')
    return int(parts[0]), int(parts[1]), int(parts[2])


def cleanup_user_bookings(login: str) -> None:
    php_code = r'''
$_SERVER['DOCUMENT_ROOT'] = '/opt/www';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
chdir('/opt/www');
require '/opt/www/bitrix/modules/main/include/prolog_before.php';
\Bitrix\Main\Loader::includeModule('enplus.booking');
$login = $argv[1];
$row = \CUser::GetList($by = 'id', $order = 'asc', ['LOGIN' => $login])->Fetch();
if (is_array($row)) {
    $uid = (int)$row['ID'];
    $svc = \Bitrix\Main\DI\ServiceLocator::getInstance()->get(\Beta\Enplus\Booking\Service\BookingService::class);
    $active = \Beta\Enplus\Booking\Model\BookingTable::getList([
        'filter' => ['=OWNER_ID' => $uid, '=STATUS' => ['new', 'issued']],
        'select' => ['ID', 'STATUS'],
    ])->fetchAll();
    foreach ($active as $item) {
        if ($item['STATUS'] === 'issued') {
            $svc->unissue((int)$item['ID'], $uid);
        }
        $svc->cancel((int)$item['ID'], $uid);
    }
    echo 'cleaned=' . count($active);
}
'''
    run_compose('exec', '-T', 'php', 'php', '-r', php_code, 'smoke-cleanup', login)


def kernel_version() -> str:
    php_code = (
        '$_SERVER["DOCUMENT_ROOT"]="/opt/www"; chdir("/opt/www"); '
        'require "/opt/www/bitrix/modules/main/include/prolog_before.php"; '
        'echo defined("SM_VERSION") ? SM_VERSION : "unknown";'
    )
    return run_compose('exec', '-T', 'php', 'php', '-r', php_code).stdout.strip()


def extract_sessid(html: str) -> str | None:
    patterns = [
        r'"bitrix_sessid"\s*:\s*"([^"]+)"',
        r"'sessid'\s*:\s*'([a-f0-9]{32})'",
        r'name="sessid"\s+value="([^"]+)"',
        r'[?&]sessid=([a-f0-9]{32})',
    ]
    for pattern in patterns:
        m = re.search(pattern, html)
        if m:
            return m.group(1)
    return None


class HttpClient:
    def __init__(self, follow_redirects: bool = True) -> None:
        self.cj = http.cookiejar.CookieJar()
        handlers = [urllib.request.HTTPCookieProcessor(self.cj)]
        if not follow_redirects:
            class NoRedirectHandler(urllib.request.HTTPRedirectHandler):
                def redirect_request(self, req, fp, code, msg, headers, newurl):
                    return None
            handlers.append(NoRedirectHandler())
        self.opener = urllib.request.build_opener(*handlers)
        self.opener.addheaders = [('User-Agent', 'Mozilla/5.0 enplus-kernel-smoke')]
        self.last_headers = {}

    def request(
        self,
        path: str,
        data: dict | None = None,
        method: str | None = None,
        json_body: dict | None = None,
    ) -> tuple[int, str, str]:
        headers: dict[str, str] = {}
        if json_body is not None:
            body = json.dumps(json_body).encode('utf-8')
            headers['Content-Type'] = 'application/json'
        elif data is not None:
            body = urllib.parse.urlencode(data).encode('utf-8')
            headers['Content-Type'] = 'application/x-www-form-urlencoded'
        else:
            body = None
        req = urllib.request.Request(BASE_URL + path, data=body, headers=headers, method=method)
        try:
            with self.opener.open(req, timeout=60) as resp:
                self.last_headers = dict(resp.headers.items())
                return resp.status, resp.read().decode('utf-8', errors='replace'), resp.headers.get('Content-Type', '')
        except urllib.error.HTTPError as exc:
            self.last_headers = dict(exc.headers.items()) if exc.headers else {}
            return exc.code, exc.read().decode('utf-8', errors='replace'), exc.headers.get('Content-Type', '')

    def ajax(self, action: str, data: dict | None = None, sessid: str | None = None, method: str = 'POST') -> tuple[int, dict, str]:
        url = '/bitrix/services/main/ajax.php?action=' + urllib.parse.quote(action, safe=':.')
        params = dict(data or {})
        if sessid:
            params['sessid'] = sessid
        if method.upper() == 'GET':
            status, raw, _ = self.request(url + ('&' if params else '') + urllib.parse.urlencode(params), method='GET')
        else:
            status, raw, _ = self.request(url, params, method='POST')
        try:
            return status, json.loads(raw), raw
        except json.JSONDecodeError:
            return status, {'_parse_error': True}, raw

    def login(self, username: str, password: str) -> bool:
        _, html, _ = self.request('/booking/login.php', method='GET')
        sessid = extract_sessid(html)
        _, after, _ = self.request('/booking/login.php', {
            'enplus_stand_login': '1',
            'sessid': sessid or '',
            'USER_LOGIN': username,
            'USER_PASSWORD': password,
            'redirect': '/booking/',
        }, method='POST')
        if f'Вы вошли: {username}' in after:
            return True
        _, page, _ = self.request('/booking/', method='GET')
        return (
            f'Вы вошли: {username}' in page
            or (
                'data-page-section="booking-form"' in page
                and 'data-page-section="booking-my"' in page
                and 'Вход на локальный стенд' not in page
            )
        )


def main() -> int:
    results: list[tuple[str, bool, str]] = []

    def check(name: str, condition: bool, detail: str = '') -> bool:
        ok = bool(condition)
        results.append((name, ok, detail))
        print(f"{'PASS' if ok else 'FAIL'}  {name}" + (f' — {detail}' if detail and not ok else ''), flush=True)
        return ok

    try:
        version = kernel_version()
        print(f'Kernel SM_VERSION: {version}', flush=True)
        check('kernel main version detected', version not in ('', 'unknown'), version)

        run_compose('exec', '-T', 'php', 'php', '-r',
                    '$_SERVER["DOCUMENT_ROOT"]="/opt/www"; chdir("/opt/www"); '
                    'require "/opt/www/bitrix/modules/main/include/prolog_before.php"; '
                    '\\Bitrix\\Main\\Config\\Option::set("enplus.booking", "vk_emails", "[]");')

        cleanup_user_bookings('r1second')
        invariant_before = stock_invariant_violations()
        check('stock invariant AVAILABLE=TOTAL-RESERVED before smoke', invariant_before == 0, f'violations={invariant_before}')

        anon = HttpClient()
        st, _, raw_body = anon.ajax('enplus:booking.AvailabilityController.get', {'qty': 1}, method='POST')
        check('anonymous AJAX availability.get -> HTTP 403', st == 403, f'HTTP {st}: {raw_body[:160]}')

        st, body, _ = anon.request('/booking/api/v1/availability?qty=1', method='GET')
        check('anonymous REST availability -> HTTP 403', st == 403, f'HTTP {st}: {body[:120]}')

        anon_pages = HttpClient(follow_redirects=False)
        st, body, _ = anon_pages.request('/booking/', method='GET')
        location = anon_pages.last_headers.get('Location', '')
        parsed = urllib.parse.urlsplit(location)
        base = urllib.parse.urlsplit(BASE_URL)
        query = urllib.parse.parse_qs(parsed.query)
        check(
            'anonymous booking page -> 302 local login with return URI and no pre',
            st == 302
            and parsed.path == '/booking/login.php'
            and parsed.scheme in ('', 'http', 'https')
            and parsed.netloc in ('', base.netloc)
            and query.get('redirect') == ['/booking/']
            and '<pre>' not in body,
            f'HTTP {st}, Location={location}',
        )

        r1 = HttpClient()
        check('R1 login r1user', r1.login('r1user', ENV['STAND_R1_PASSWORD']))
        _, page_r1, _ = r1.request('/booking/', method='GET')
        check(
            'R1 page /booking/ renders components without <pre>',
            'data-page-section="booking-form"' in page_r1
            and 'data-page-section="booking-my"' in page_r1
            and '<pre>' not in page_r1
            and 'Cannot find' not in page_r1,
        )
        sessid_r1 = extract_sessid(page_r1) or extract_sessid(r1.request('/booking/login.php', method='GET')[1])
        check('R1 bitrix sessid extracted', bool(sessid_r1))

        st, r1_admin, _ = r1.request('/booking/admin/', method='GET')
        check(
            'R1 admin page -> HTTP 403 without pre or stack trace',
            st == 403
            and '<pre>' not in r1_admin
            and 'Stack trace' not in r1_admin
            and 'data-page-section="admin-denied"' in r1_admin,
            f'HTTP {st}',
        )

        css_hrefs = sorted(set(re.findall(r'<link[^>]+href="([^"]+\.css[^"]*)"', page_r1)))
        css_blobs = []
        for href in css_hrefs[:6]:
            stc, css_body, _ = r1.request(href, method='GET')
            if stc == 200:
                css_blobs.append(css_body)
        combined_css = '\n'.join(css_blobs)
        check(
            'CSS bundle served with a-button + domain-status + Geologica',
            '.a-button' in combined_css and 'domain-status' in combined_css and 'Geologica' in combined_css,
            f'checked {len(css_blobs)} css links',
        )
        st_font, _, _ = r1.request('/local/templates/a-layout/fonts/geologica-regular.woff2', method='GET')
        check('Geologica font served HTTP 200', st_font == 200, f'HTTP {st_font}')

        st, avail, _ = r1.ajax('enplus:booking.AvailabilityController.get', {'qty': 1}, sessid=sessid_r1)
        dates = (avail.get('data') or {}).get('dates') or []
        check(
            'AJAX availability.get success with dates',
            st == 200 and avail.get('status') == 'success' and len(dates) > 0,
            f'HTTP {st}, keys={list(avail.keys())}',
        )

        open_dates = [
            d['date'] for d in dates
            if d.get('status') == 'available' and int(d.get('available', 0)) >= 2
        ]
        check('at least 2 open dates with >=2 cards available', len(open_dates) >= 2, f'open={open_dates}')
        if len(open_dates) < 2:
            raise RuntimeError('Недостаточно открытых дат в матрице для smoke — выполните make seed и повторите')

        d1, d2 = open_dates[0], open_dates[1]
        st, dl, _ = r1.ajax('enplus:booking.BookingController.calcDeadline', {'date_from': d1, 'date_to': d1}, sessid=sessid_r1)
        return_date = (dl.get('data') or {}).get('return_date') or ''
        check(
            'AJAX calcDeadline returns Y-m-d return_date',
            st == 200 and dl.get('status') == 'success' and re.fullmatch(r'\d{4}-\d{2}-\d{2}', return_date) is not None,
            str(dl)[:200],
        )

        st, csrf_resp, raw_csrf = r1.ajax(
            'enplus:booking.BookingController.create',
            {'date_from': d1, 'date_to': d1, 'card_qty': 1},
            sessid=None,
        )
        csrf_errors = json.dumps(csrf_resp.get('errors', []), ensure_ascii=False)
        check(
            'CSRF: create without sessid rejected with invalid_csrf',
            csrf_resp.get('status') == 'error' and 'invalid_csrf' in csrf_errors.lower(),
            f'HTTP {st}: {raw_csrf[:160]}',
        )

        # Контракт ошибок (docs/specs/api.md, §1.4): строковый errors[].code, HTTP 200.
        st, invalid_qty, raw_invalid_qty = r1.ajax(
            'enplus:booking.BookingController.create',
            {'date_from': d1, 'date_to': d1, 'card_qty': 0},
            sessid=sessid_r1,
        )
        invalid_errors = invalid_qty.get('errors') or [{}]
        check(
            'errors: create with card_qty=0 -> HTTP 200, errors[0].code=INVALID_QTY',
            st == 200 and invalid_qty.get('status') == 'error' and invalid_errors[0].get('code') == 'INVALID_QTY',
            f'HTTP {st}: {raw_invalid_qty[:200]}',
        )

        access_before = int(sql('SELECT COUNT(*) FROM b_enplus_access_log').strip())
        st, denied, raw_denied = r1.ajax('enplus:booking.AdminController.issue', {'id': 1}, sessid=sessid_r1)
        time.sleep(0.2)
        access_after = int(sql('SELECT COUNT(*) FROM b_enplus_access_log').strip())
        check(
            'ACL: R1 calling AdminController.issue -> HTTP 403 Access denied',
            st == 403 and 'Access denied' in raw_denied,
            f'HTTP {st}: {raw_denied[:160]}',
        )
        check('ACL: denied call written to b_enplus_access_log', access_after > access_before, f'{access_before} -> {access_after}')

        r1_second = HttpClient()
        check('R1 login r1second', r1_second.login('r1second', ENV['STAND_R1_PASSWORD']))
        _, page_second, _ = r1_second.request('/booking/', method='GET')
        s_second = extract_sessid(page_second)

        stock_d1_before = stock_row(d1)
        stock_d2_before = stock_row(d2)
        booking_id = None
        try:
            st, created, raw_created = r1_second.ajax(
                'enplus:booking.BookingController.create',
                {'date_from': d1, 'date_to': d1, 'card_qty': 1},
                sessid=s_second,
            )
            created_ok = st == 200 and created.get('status') == 'success'
            booking_id = ((created.get('data') or {}).get('bookingId')) if created_ok else None
            check('lifecycle: create on r1second success', created_ok and booking_id is not None, raw_created[:200])

            if booking_id is not None:
                s1_after_create = stock_row(d1)
                check(
                    'lifecycle: stock reserved +1 and available -1 after create',
                    stock_d1_before is not None and s1_after_create is not None
                    and s1_after_create[1] == stock_d1_before[1] + 1
                    and s1_after_create[2] == stock_d1_before[2] - 1,
                    f'before={stock_d1_before} after={s1_after_create}',
                )

                _, mine, _ = r1_second.ajax('enplus:booking.BookingController.myList', {}, sessid=s_second)
                ids_in_my = [item.get('id') for item in ((mine.get('data') or {}).get('items') or [])]
                check('lifecycle: myList contains created booking', mine.get('status') == 'success' and booking_id in ids_in_my, str(ids_in_my))

                st, raw_upd, _ = r1_second.request(
                    f'/booking/api/v1/booking/{booking_id}?sessid={s_second}',
                    method='PUT',
                    json_body={'date_from': d2, 'date_to': d2, 'card_qty': 1},
                )
                upd_json = json.loads(raw_upd) if raw_upd.startswith('{') else {}
                check(
                    'REST PUT /booking/{id} updates date via path id + JSON body',
                    st == 200 and upd_json.get('status') == 'success',
                    raw_upd[:200],
                )

                st, cancelled, raw_cancel = r1_second.ajax(
                    'enplus:booking.BookingController.cancel',
                    {'id': booking_id},
                    sessid=s_second,
                )
                check('lifecycle: cancel success', st == 200 and cancelled.get('status') == 'success', raw_cancel[:200])
                check(
                    'lifecycle: stock restored to exact pre-create values',
                    stock_row(d1) == stock_d1_before and stock_row(d2) == stock_d2_before,
                    f'd1 {stock_d1_before}->{stock_row(d1)}, d2 {stock_d2_before}->{stock_row(d2)}',
                )
                booking_id = None
        finally:
            cleanup_user_bookings('r1second')

        r2 = HttpClient()
        check('R2 login r2admin', r2.login('r2admin', ENV['STAND_R2_PASSWORD']))
        for label, path, marker in [
            ('R2 board page /booking/admin/', '/booking/admin/', 'data-admin-board'),
            ('R2 NSI page ?tab=nsi', '/booking/admin/?tab=nsi', 'data-nsi-panel'),
            ('R2 log page ?tab=log', '/booking/admin/?tab=log', 'data-eventlog'),
        ]:
            stp, html_p, _ = r2.request(path, method='GET')
            check(
                f'{label} HTTP 200 + component marker',
                stp == 200 and marker in html_p and '<pre>' not in html_p,
                f'HTTP {stp}',
            )

        _, page_board, _ = r2.request('/booking/admin/', method='GET')
        s2 = extract_sessid(page_board) or extract_sessid(r2.request('/booking/admin/', method='GET')[1])

        st, board, raw_board = r2.ajax('enplus:booking.BookingController.adminList', {}, sessid=s2)
        check('AJAX adminList for R2 success', st == 200 and board.get('status') == 'success', raw_board[:200])

        st, stock_get, raw_stock = r2.ajax('enplus:booking.NsiController.stockGet', {'date': d1}, sessid=s2)
        check(
            'AJAX NsiController.stockGet success',
            st == 200 and stock_get.get('status') == 'success' and (stock_get.get('data') or {}).get('date') == d1,
            raw_stock[:200],
        )

        st, logs, raw_logs = r2.ajax('enplus:booking.EventLogController.list', {'page': 1, 'limit': 10}, sessid=s2)
        check('AJAX EventLogController.list success', st == 200 and logs.get('status') == 'success', raw_logs[:200])

        st_rest, raw_rest_avail, _ = r1.request(f'/booking/api/v1/availability?qty=1&sessid={sessid_r1}', method='GET')
        rest_avail = json.loads(raw_rest_avail) if raw_rest_avail.startswith('{') else {}
        check(
            'REST GET /booking/api/v1/availability success',
            st_rest == 200 and rest_avail.get('status') == 'success',
            raw_rest_avail[:160],
        )

        st_rnsi, raw_rnsi, _ = r2.request(f'/booking/api/v1/nsi/stock/{d1}?sessid={s2}', method='GET')
        rnsi = json.loads(raw_rnsi) if raw_rnsi.startswith('{') else {}
        check(
            'REST GET /nsi/stock/{date} binds path param and succeeds for R2',
            st_rnsi == 200 and rnsi.get('status') == 'success' and (rnsi.get('data') or {}).get('date') == d1,
            raw_rnsi[:160],
        )

        try:
            with urllib.request.urlopen(MAILPIT_URL + '/api/v1/messages?limit=5', timeout=10) as resp:
                mp_json = json.loads(resp.read().decode('utf-8'))
            mp_ok = 'messages' in mp_json
        except Exception as exc:  # noqa: BLE001
            mp_ok = False
        check('Mailpit HTTP API reachable', mp_ok)

        invariant_after = stock_invariant_violations()
        check('stock invariant AVAILABLE=TOTAL-RESERVED after smoke', invariant_after == 0, f'violations={invariant_after}')

    except Exception as exc:  # noqa: BLE001
        import traceback
        traceback.print_exc()
        check('unhandled smoke exception', False, f'{type(exc).__name__}: {exc}')
    finally:
        try:
            cleanup_user_bookings('r1second')
        except Exception as cleanup_exc:  # noqa: BLE001
            print(f'WARNING cleanup failed: {cleanup_exc}', flush=True)

    failed = [item for item in results if not item[1]]
    passed = len(results) - len(failed)
    print(f'\nSmoke summary: {passed}/{len(results)} checks passed, kernel main {kernel_version_safe()}', flush=True)
    if failed:
        print('Failed checks:', flush=True)
        for name, _, detail in failed:
            print(f'  - {name}: {detail}', flush=True)
        return 1
    return 0


def kernel_version_safe() -> str:
    try:
        return kernel_version()
    except Exception:  # noqa: BLE001
        return 'unknown'


if __name__ == '__main__':
    raise SystemExit(main())
