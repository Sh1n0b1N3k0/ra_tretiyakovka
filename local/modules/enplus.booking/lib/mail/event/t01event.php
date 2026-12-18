<?php
declare(strict_types=1);

return [
    'EVENT_NAME' => 'ENPLUS_T01',
    'NAME' => 'Напоминание о выдаче промо-карт (T-01)',
    'DESCRIPTION' => "Отправляется в день начала бронирования.\n" .
        "#EMAIL# — email владельца\n#USER_NAME# — имя владельца\n" .
        "#DATE_FROM# — дата начала\n#RETURN_DATE# — дата возврата\n" .
        "#CARD_QTY# — количество карт\n#ISSUE_LOCATION# — место выдачи\n" .
        "#ISSUE_WINDOW# — окно выдачи\n#CONTACT_NAME# — ответственный\n" .
        "#CONTACT_EMAIL# — контактный email\n#BACKUP_EMAIL# — резервный email",
    'SUBJECT' => 'Напоминание: карты выдаются сегодня, #DATE_FROM#',
    'MESSAGE' => <<<'HTML'
<!doctype html>
<html lang="ru">
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #0b62d0;">Напоминание: карты выдаются сегодня</h2>
  <p>Уважаемый(ая) <strong>#HTML_USER_NAME#</strong>,</p>
  <p>Сегодня (<strong>#HTML_DATE_FROM#</strong>) начинается ваше бронирование промо-карт Третьяковской галереи.</p>
  <table style="border-collapse: collapse; width: 100%; margin: 16px 0;">
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Дата получения</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_DATE_FROM#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Количество карт</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_CARD_QTY# шт.</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Место выдачи</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_ISSUE_LOCATION#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Время выдачи</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_ISSUE_WINDOW#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Срок возврата</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_RETURN_DATE#, #HTML_RETURN_DEADLINE#</td></tr>
  </table>
  <p>По вопросам обращайтесь к ответственному: #HTML_CONTACT_NAME#,<br>
    <a href="mailto:#HTML_CONTACT_EMAIL#">#HTML_CONTACT_EMAIL#</a>.</p>
  <p style="color: #888; font-size: 12px;">Резервный контакт: #HTML_BACKUP_EMAIL#.<br>Это автоматическое уведомление.</p>
</body>
</html>
HTML,
];
