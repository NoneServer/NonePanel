<?php
// NonePanel — phpMyAdmin'e her istekte eklenen ayarlar (config.inc.php sonundan require edilir).
// Paketle güncellenir; config.inc.php'ye dokunmadan davranış değiştirilebilsin diye ayrı dosya.
declare(strict_types=1);

// Yapılandırma depolaması (phpmyadmin veritabanı) kullanılmıyor: girişler geçici kullanıcılarla
// yapıldığı için kişisel ayar saklanamaz; uyarıyı gizle (karar #75)
$cfg['PmaNoRelation_DisableWarning'] = true;
$cfg['ShowPhpInfo'] = false;

// "Veritabanı sunucusu" ve "Web sunucusu" kartları: phpMyAdmin'e yalnızca panele giriş yapmış
// yöneticiler ulaşabildiği için varsayılan açık. Yalnızca panelden bir HESAP için açılan oturumda
// (geçici hesap kullanıcısı) gizlenir; o oturum ileride müşteriye de açılacak. np-signon.php
// oturuma np_admin işaretini koyar; oturum dosyası sunucuda, çerez yalnızca kimliği taşır.
$npAdmin = false;
$npAccount = false;
$npSid = $_COOKIE['NPPMASignon'] ?? '';
if (is_string($npSid) && preg_match('/^[A-Za-z0-9,-]{22,128}$/', $npSid)) {
    $npRaw = @file_get_contents('/var/lib/nonepanel-pma/sessions/sess_'.$npSid);
    if (is_string($npRaw) && str_contains($npRaw, 'PMA_single_signon_user')) {
        $npAdmin = str_contains($npRaw, 'np_admin|b:1;');
        $npAccount = ! $npAdmin;
    }
}
// kullanıcı adı/parola ile giriş (sunucu 2) hesap oturumu sayılmaz
$npServer = (int) ($_REQUEST['server'] ?? 0);
if ($npServer === 2) {
    $npAccount = false;
}
$cfg['ShowServerInfo'] = ! $npAccount;
if ($npAdmin && isset($cfg['Servers'][1])) {
    $cfg['Servers'][1]['verbose'] = 'NonePanel (yönetici)';
}
unset($npAdmin, $npAccount, $npSid, $npRaw, $npServer);
