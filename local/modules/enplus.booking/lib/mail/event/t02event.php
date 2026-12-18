<?php
declare(strict_types=1);

return [
    'EVENT_NAME' => 'ENPLUS_T02',
    'NAME' => 'Напоминание о возврате промо-карт (T-02)',
    'DESCRIPTION' => "Отправляется в день возврата.\n" .
        "#EMAIL# — email владельца\n#USER_NAME# — имя владельца\n" .
        "#RETURN_DATE# — дата возврата\n#RETURN_DEADLINE# — время возврата\n" .
        "#RETURN_LOCATION# — место возврата\n#CARD_QTY# — количество карт\n" .
        "#CONTACT_NAME# — ответственный\n#CONTACT_EMAIL# — контактный email\n" .
        "#BACKUP_EMAIL# — резервный email",
    'SUBJECT' => 'Напоминание: срок возврата сегодня, #RETURN_DATE#',
    'MESSAGE' => <<<'HTML'
<!doctype html>
<html lang="ru">
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #0b62d0;">Напоминание: срок возврата сегодня</h2>
  <p>Уважаемый(ая) <strong>#HTML_USER_NAME#</strong>,</p>
  <p>Сегодня (<strong>#HTML_RETURN_DATE#</strong>) необходимо вернуть промо-карты Третьяковской галереи.</p>
  <table style="border-collapse: collapse; width: 100%; margin: 16px 0;">
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Дата возврата</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_RETURN_DATE#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Время возврата</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_RETURN_DEADLINE#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Место возврата</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_RETURN_LOCATION#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Количество карт</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_CARD_QTY# шт.</td></tr>
  </table>
  <p>Контакт администратора: #HTML_CONTACT_NAME#,<br>
    <a href="mailto:#HTML_CONTACT_EMAIL#">#HTML_CONTACT_EMAIL#</a>.</p>
  <p style="color: #888; font-size: 12px;">Резервный контакт: #HTML_BACKUP_EMAIL#.<br>Это автоматическое уведомление.</p>
</body>
</html>
HTML,
];
