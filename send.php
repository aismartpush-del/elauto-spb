<?php
/*
 * Обработчик формы заявки сайта Эль-Авто.
 * Отправляет заявку письмом через SMTP-сервер mail.nic.ru (как рекомендует nic.ru).
 * Логин и пароль почтового ящика хранятся в config.php — этого файла нет в GitHub,
 * его создают один раз прямо на хостинге (образец: config.example.php).
 */

header('Content-Type: application/json; charset=utf-8');

function reply($ok, $message, $code = 200) {
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(false, 'Метод не поддерживается', 405);
}

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    reply(false, 'Онлайн-заявки временно не принимаются', 503);
}
$config = require $configFile;

// Ловушка для ботов: скрытое поле должно остаться пустым.
if (!empty($_POST['website'])) {
    reply(true, 'ok');
}

function field($name, $max = 300) {
    $v = isset($_POST[$name]) ? (string)$_POST[$name] : '';
    $v = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v));
    return mb_substr($v, 0, $max, 'UTF-8');
}

$model   = field('model');
$task    = field('task', 1000);
$phone   = field('phone', 40);
$consent = !empty($_POST['consent']);
$source  = field('source', 40);

$digits = preg_replace('/\D+/', '', $phone);
if (strlen($digits) < 10) {
    reply(false, 'Проверьте номер телефона', 422);
}
if (!$consent) {
    reply(false, 'Нужно согласие на обработку персональных данных', 422);
}

// Простая защита от повторной отправки: не чаще раза в 30 секунд с одного адреса.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$lockFile = sys_get_temp_dir() . '/elauto_' . md5($ip);
if (is_file($lockFile) && time() - filemtime($lockFile) < 30) {
    reply(false, 'Заявка уже отправлена, подождите немного', 429);
}
@touch($lockFile);

$when = (new DateTime('now', new DateTimeZone('Europe/Moscow')))->format('d.m.Y H:i');
$lines = [
    'Новая заявка с сайта elauto.spb.ru',
    '',
    'Телефон: ' . $phone,
    'Автомобиль: ' . ($model !== '' ? $model : '—'),
    'Что установлено / что беспокоит: ' . ($task !== '' ? $task : '—'),
    'Форма: ' . ($source === 'top' ? 'первый экран' : 'внизу страницы'),
    'Время (МСК): ' . $when,
    'Согласие на обработку ПДн: да',
];
$body = implode("\r\n", $lines);
$subject = 'Заявка с сайта: ' . $phone;

try {
    smtp_send($config, $config['to'], $subject, $body);
    reply(true, 'ok');
} catch (Exception $e) {
    error_log('elauto send.php: ' . $e->getMessage());
    reply(false, 'Не удалось отправить заявку', 500);
}

/* ---------- минимальный SMTP-клиент (SSL, порт 465, AUTH LOGIN) ---------- */

function smtp_send($cfg, $to, $subject, $body) {
    $host = $cfg['smtp_host'] ?? 'mail.nic.ru';
    $port = (int)($cfg['smtp_port'] ?? 465);
    $user = $cfg['smtp_user'];
    $pass = $cfg['smtp_pass'];
    $from = $cfg['from'] ?? $user;

    $scheme = $cfg['smtp_secure'] ?? 'ssl'; // ssl — порт 465
    $fp = @stream_socket_client("$scheme://$host:$port", $errno, $errstr, 15);
    if (!$fp) {
        throw new Exception("connect: $errstr ($errno)");
    }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function ($line, $expect) use ($fp, $read) {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $resp = $read();
        if ((int)substr($resp, 0, 3) !== $expect) {
            throw new Exception('SMTP: ' . trim($resp));
        }
        return $resp;
    };

    $cmd(null, 220);
    $cmd('EHLO elauto.spb.ru', 250);
    $cmd('AUTH LOGIN', 334);
    $cmd(base64_encode($user), 334);
    $cmd(base64_encode($pass), 235);
    $cmd("MAIL FROM:<$from>", 250);
    foreach ((array)$to as $rcpt) {
        $cmd("RCPT TO:<$rcpt>", 250);
    }
    $cmd('DATA', 354);

    $headers = [
        'From: =?UTF-8?B?' . base64_encode('Сайт Эль-Авто') . "?= <$from>",
        'To: ' . implode(', ', (array)$to),
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Date: ' . date('r'),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body));
    fwrite($fp, $message . "\r\n.\r\n");
    $cmd(null, 250);
    $cmd('QUIT', 221);
    fclose($fp);
}
