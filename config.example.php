<?php
/*
 * Образец настроек формы. На хостинге скопируйте этот файл под именем config.php
 * и впишите пароль почтового ящика. config.php не хранится в GitHub.
 */
return [
    'smtp_host' => 'mail.nic.ru',
    'smtp_port' => 465,
    'smtp_secure' => 'ssl',
    'smtp_user' => 'zayavki@elauto.spb.ru',   // ящик на домене, с которого уходят письма
    'smtp_pass' => 'ПАРОЛЬ_ЯЩИКА',            // впишите пароль этого ящика
    'from'      => 'zayavki@elauto.spb.ru',
    'to'        => ['el-auto@yandex.ru'],     // куда приходят заявки
];
