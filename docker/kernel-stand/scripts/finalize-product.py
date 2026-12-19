#!/usr/bin/env python3
"""Финализирует продуктовую установку без демо-решения и настраивает локальные опции .settings.php."""
import json
import os
import subprocess
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
ENV_PATH = os.path.join(ROOT, '.env')

env = {}
with open(ENV_PATH, encoding='utf-8') as f:
    for line in f:
        if '=' in line and not line.startswith('#'):
            k, v = line.strip().split('=', 1)
            env[k] = v


def run_compose(*args, input_text=None):
    cmd = ['docker', 'compose'] + list(args)
    res = subprocess.run(cmd, cwd=ROOT, input=input_text, text=True, capture_output=True)
    if res.returncode != 0:
        raise RuntimeError(f"compose {' '.join(args)} failed ({res.returncode}):\n{res.stdout}\n{res.stderr}")
    return res.stdout


LANDING = r'''<?php
declare(strict_types=1);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

global $APPLICATION;
$APPLICATION->SetTitle('Стенд enplus.booking');

require $_SERVER['DOCUMENT_ROOT'] . '/booking/_nav.php';
?>
<h1>Стенд модуля enplus.booking</h1>
<ul>
    <li><a href="/booking/">Бронирование (R1)</a></li>
    <li><a href="/booking/admin/">Рабочее место (R2)</a></li>
    <li><a href="/booking/login.php">Вход под тестовым пользователем</a></li>
    <li><a href="/bitrix/admin/">Админ-панель Битрикса</a></li>
</ul>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
'''

print(run_compose('exec', '-T', 'php', 'sh', '-c',
            'rm -f /opt/www/readme.html /opt/www/install.config /opt/www/restore.php /opt/www/bitrixsetup.php; '
            'rm -rf /opt/www/bitrix/cache/routing'))

run_compose('exec', '-T', 'php', 'sh', '-c', 'cat > /opt/www/index.php && chown bitrix:bitrix /opt/www/index.php', input_text=LANDING)

php_settings_code = r'''<?php
$path = '/opt/www/bitrix/.settings.php';
$s = include $path;
$s['routing'] = ['value' => ['config' => ['web.php']], 'readonly' => false];
if (!isset($s['exception_handling']['value']) || !is_array($s['exception_handling']['value'])) {
    $s['exception_handling']['value'] = [];
}
$s['exception_handling']['value']['debug'] = true;
$s['exception_handling']['readonly'] = false;
$tmp = $path . '.tmp-' . getmypid();
file_put_contents($tmp, "<?php\nreturn " . var_export($s, true) . ";\n");
chmod($tmp, 0644);
chown($tmp, (int)fileowner($path));
chgrp($tmp, (int)filegroup($path));
rename($tmp, $path);
echo "settings updated\n";

$dbconn = '/opt/www/bitrix/php_interface/dbconn.php';
$content = file_get_contents($dbconn);
if (strpos($content, 'BX_CRONTAB_SUPPORT') === false) {
    $content .= "\ndefine(\"BX_CRONTAB_SUPPORT\", true);\n";
    file_put_contents($dbconn, $content);
    echo "BX_CRONTAB_SUPPORT added\n";
}
'''
run_compose('exec', '-T', 'php', 'sh', '-c', 'cat > /tmp/stand-settings.php && php /tmp/stand-settings.php && rm -f /tmp/stand-settings.php', input_text=php_settings_code)
print('product finalized')
