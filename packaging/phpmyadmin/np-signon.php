<?php
// NonePanel → phpMyAdmin tek kullanımlık giriş (karar #72).
// NoneCore, panelin istediği hesap için geçici bir MariaDB kullanıcısı açar ve bilgilerini
// /var/lib/nonepanel-pma/tokens/<64 hex> dosyasına yazar (60 sn geçerli). Bu betik dosyayı okur,
// HEMEN siler ve phpMyAdmin'in "signon" oturumuna koyar. Erişim nginx'te panel oturumuyla korunur.
declare(strict_types=1);

$en = str_starts_with(strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'en');
function fail(int $code, string $tr, string $en, bool $isEn): never
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $msg = htmlspecialchars($isEn ? $en : $tr, ENT_QUOTES);
    $back = htmlspecialchars($isEn ? 'Back to the panel' : 'Panele dön', ENT_QUOTES);
    echo "<!doctype html><meta charset=utf-8><title>phpMyAdmin</title><body style=\"font-family:system-ui;background:#14121F;color:#F4F3F8;display:grid;place-items:center;height:100vh;margin:0\"><div style=\"text-align:center\"><p>{$msg}</p><p><a style=\"color:#F0353D\" href=\"/veritabanlari/phpmyadmin\">{$back}</a></p></div>";
    exit;
}

$t = $_GET['t'] ?? '';
if (! is_string($t) || ! preg_match('/^[a-f0-9]{64}$/', $t)) {
    fail(400, 'Geçersiz bağlantı.', 'Invalid link.', $en);
}
$file = '/var/lib/nonepanel-pma/tokens/'.$t;
$raw = @file_get_contents($file);
@unlink($file); // tek kullanımlık
$d = is_string($raw) ? json_decode($raw, true) : null;
if (! is_array($d) || ! isset($d['user'], $d['password'], $d['expires']) || (int) $d['expires'] < time()) {
    fail(403, 'Bağlantının süresi doldu. Panelden yeniden aç.', 'This link has expired. Open it again from the panel.', $en);
}

session_set_cookie_params(['lifetime' => 0, 'path' => '/phpmyadmin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_name('NPPMASignon');
session_start();
session_regenerate_id(true);
$_SESSION['PMA_single_signon_user'] = (string) $d['user'];
$_SESSION['PMA_single_signon_password'] = (string) $d['password'];
$_SESSION['PMA_single_signon_host'] = 'localhost';
$_SESSION['np_admin'] = ! empty($d['admin']); // yönetici girişi: sunucu bilgileri kartları (np-config.php)
session_write_close();

header('Cache-Control: no-store');
header('Location: /phpmyadmin/index.php?server=1');
