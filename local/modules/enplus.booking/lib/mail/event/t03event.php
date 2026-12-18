<?php
declare(strict_types=1);

return [
    'EVENT_NAME' => 'ENPLUS_T03',
    'NAME' => 'Просрочка возврата промо-карт (T-03)',
    'DESCRIPTION' => "Отправляется после наступления просрочки.\n" .
        "#EMAIL# — email владельца\n#USER_NAME# — имя владельца\n" .
        "#BOOKING_ID# — ID брони\n#RETURN_DATE# — срок возврата\n" .
        "#OVERDUE_DATE# — дата наступления просрочки\n" .
        "#CONTACT_NAME# — ответственный\n#CONTACT_EMAIL# — контактный email\n" .
        "#ADMIN_EMAIL# — email администратора\n#BACKUP_EMAIL# — резервный email",
    'SUBJECT' => 'Просрочен возврат промо-карт по брони № #BOOKING_ID#',
    'MESSAGE' => <<<'HTML'
<!doctype html>
<html lang="ru">
<body style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
  <h2 style="color: #b42318;">Просрочен возврат промо-карт</h2>
  <p>Уважаемый(ая) <strong>#HTML_USER_NAME#</strong>,</p>
  <p>Срок возврата промо-карт по брони № <strong>#HTML_BOOKING_ID#</strong> истёк.</p>
  <table style="border-collapse: collapse; width: 100%; margin: 16px 0;">
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Установленный срок возврата</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_RETURN_DATE#</td></tr>
    <tr><td style="padding: 8px; border: 1px solid #dee2e6;"><strong>Дата наступления просрочки</strong></td><td style="padding: 8px; border: 1px solid #dee2e6;">#HTML_OVERDUE_DATE#</td></tr>
  </table>
  <p>Пожалуйста, свяжитесь с администратором и согласуйте возврат.</p>
  <p>Контакт администратора: #HTML_CONTACT_NAME#,<br>
    <a href="mailto:#HTML_CONTACT_EMAIL#">#HTML_CONTACT_EMAIL#</a>.</p>
  <p style="color: #888; font-size: 12px;">Дополнительный контакт: #HTML_ADMIN_EMAIL#.<br>Резервный контакт: #HTML_BACKUP_EMAIL#.</p>
</body>
</html>
HTML,
];
