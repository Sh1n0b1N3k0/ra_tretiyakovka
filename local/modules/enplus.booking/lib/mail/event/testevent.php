<?php
declare(strict_types=1);

return [
    'EVENT_NAME' => 'ENPLUS_TEST',
    'NAME' => 'Проверка почтового транспорта enplus.booking',
    'DESCRIPTION' => "Служебное событие проверки настроек почты.\n" .
        "#EMAIL_TO# — получатель\n#SUBJECT# — тема\n#MESSAGE# — текст проверки",
    'SUBJECT' => '#SUBJECT#',
    'EMAIL_TO' => '#EMAIL_TO#',
    'MESSAGE' => <<<'HTML'
<!doctype html>
<html lang="ru">
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #0b62d0;">Проверка уведомлений enplus.booking</h2>
  <p>#HTML_MESSAGE#</p>
</body>
</html>
HTML,
];
