<?php

use App\Livewire\Accounts;
use App\Livewire\Dashboard;
use App\Livewire\Mysql;
use App\Livewire\Security;
use App\Livewire\Dns;
use App\Livewire\Php;
use App\Livewire\Server;
use App\Livewire\TwoFactorSetup;
use Illuminate\Support\Facades\Route;
use App\Support\Locale;

// aracı (karar #158): web rotası yok; /_b/* bootstrap/app.php'de, ara katmansız
if (\App\Support\Panel::isBroker()) {
    return;
}

// müşteri paneli (4644) kendi rota dosyasını kullanır (karar #89)
if (\App\Support\Panel::isUser()) {
    require __DIR__.'/user.php';

    return;
}

// Görünüm: yüklenen logo (karar #101)
Route::get('/_np/marka/{file}', \App\Http\Controllers\BrandLogoController::class)->where('file', 'logo-[a-f0-9]{16}\.(png|jpg|webp)')->name('np.brand.logo');
// nginx auth_request (phpMyAdmin): oturum yoksa 401, yönlendirme yok
Route::get('/_np/pma-auth', [\App\Http\Controllers\PhpMyAdminController::class, 'auth'])->name('np.pma-auth');

Route::middleware('auth')->group(function () {
    Route::get('/guvenlik/iki-adimli-dogrulama', TwoFactorSetup::class)->name('security.two-factor');

    Route::middleware('2fa')->group(function () {
        Route::get('/', Dashboard::class)->name('dashboard');
        Route::get('/profil', \App\Livewire\Profile::class)->name('profile');
        Route::get('/bildirimler', \App\Livewire\Notifications::class)->name('notifications');
        Route::get('/bildirimler/eposta', \App\Livewire\Notifications::class)->name('notifications.settings');
        Route::get('/bildirimler/sablonlar', \App\Livewire\MailTemplates::class)->name('notifications.templates');
        Route::get('/bildirimler/tema', \App\Livewire\MailTheme::class)->name('notifications.theme');
        Route::get('/hesaplar', Accounts\Index::class)->name('accounts.index');
        Route::get('/hesaplar/yeni', Accounts\Create::class)->name('accounts.create');
        Route::post('/hesaplar/{username}/musteri-paneli', \App\Http\Controllers\CustomerPanelController::class)->where('username', '[a-z][a-z0-9]{0,15}')->middleware('throttle:20,1,accounts.customer-panel')->name('accounts.customer-panel');
        Route::get('/hesaplar/paketler', Accounts\Packages::class)->name('accounts.packages');
        Route::get('/hesaplar/ozellikler', Accounts\Features::class)->name('accounts.features');
        Route::get('/hesaplar/tasima', Accounts\Migrate::class)->name('accounts.migrate');
        Route::get('/izleme', \App\Livewire\Monitoring::class)->name('monitoring.index');
        Route::get('/e-posta', \App\Livewire\Mail\Index::class)->name('mail.index');
        Route::get('/e-posta/webmail', [\App\Http\Controllers\WebmailController::class, 'root'])->middleware('throttle:30,1,mail.webmail')->name('mail.webmail');
        Route::get('/e-posta/ayar-dosyasi', [\App\Http\Controllers\WebmailController::class, 'profileRoot'])->name('mail.profile');
        Route::get('/php/surumler', Php\Versions::class)->name('php.versions');
        Route::get('/php/eklentiler', Php\Extensions::class)->name('php.extensions');
        Route::get('/php/ayarlar', Php\Ini::class)->name('php.ini');
        Route::get('/php/bilgi', Php\Info::class)->name('php.info');
        Route::get('/alan-adlari', \App\Livewire\Domains\Index::class)->name('domains.index');
        Route::get('/alan-adlari/alt-alan-adlari', \App\Livewire\Domains\Index::class)->name('domains.subs')->defaults('tab', 'subs');
        Route::get('/alan-adlari/yonlendirmeler', \App\Livewire\Domains\Redirects::class)->name('domains.redirects');
        Route::get('/alan-adlari/kurallar', \App\Livewire\Domains\Rules::class)->name('domains.rules');
        Route::get('/alan-adlari/erisim-korumasi', \App\Livewire\Domains\Access::class)->name('domains.access');
        Route::get('/alan-adlari/apache', \App\Livewire\Domains\Apache::class)->name('domains.apache');
        Route::get('/uygulama-kurulumu', \App\Livewire\WebApps\Index::class)->name('webapps.index');
        Route::get('/uygulamalar', \App\Livewire\Apps\Index::class)->name('apps.index');
        Route::get('/git', \App\Livewire\Git\Index::class)->name('git.index');
        Route::get('/alan-adlari/ssl', \App\Livewire\Domains\Ssl::class)->name('domains.ssl');
        Route::get('/servisler', \App\Livewire\Services::class)->name('services.index');
        Route::get('/servisler/bilesenler', \App\Livewire\Services\Components::class)->name('services.components');
        Route::get('/servisler/ftp', \App\Livewire\Ftp\Accounts::class)->name('services.ftp');
        Route::get('/guncellemeler', \App\Livewire\Updates::class)->name('updates.index');
        Route::get('/guncellemeler/nonepanel-durum', [\App\Http\Controllers\PanelUpdateController::class, 'status'])->name('updates.np-status');
        Route::get('/audit', \App\Livewire\Audit::class)->name('audit.index');
        Route::get('/ip-adresleri', \App\Livewire\Ips\Index::class)->name('ips.index');
        Route::get('/veritabanlari', Mysql\Databases::class)->name('mysql.databases');
        Route::get('/veritabanlari/kullanicilar', Mysql\Databases::class)->defaults('tab', 'users')->name('mysql.users');
        Route::get('/veritabanlari/surecler', Mysql\Processes::class)->name('mysql.processes');
        Route::get('/veritabanlari/uzaktan-erisim', Mysql\Remote::class)->name('mysql.remote');
        Route::get('/veritabanlari/ayarlar', Mysql\Settings::class)->name('mysql.settings');
        Route::get('/veritabanlari/phpmyadmin', Mysql\PhpMyAdmin::class)->name('mysql.phpmyadmin');
        Route::get('/postgresql', \App\Livewire\Pg\Index::class)->name('pg.index');
        Route::get('/asistan', \App\Livewire\Ai\Index::class)->name('ai.index');
        Route::get('/destek', \App\Livewire\Support\Index::class)->name('support.index');
        Route::get('/yardim/{slug?}', \App\Livewire\Help::class)->where('slug', '[a-z0-9-]+')->name('help');
        Route::get('/destek/ek/{message}/{file}', \App\Http\Controllers\SupportFileController::class)->whereNumber('message')->where('file', '[A-Za-z0-9]{32}\.[a-z]{3,4}')->name('support.file');
        Route::get('/dosya-yoneticisi', \App\Livewire\Files\Manager::class)->name('files.index');
        Route::get('/terminal', \App\Livewire\Terminal\Console::class)->name('terminal.index');
        Route::get('/api-anahtarlari', \App\Livewire\Api\Keys::class)->name('api.keys');
        Route::get('/faturalama/siparisler', \App\Livewire\Billing\Orders::class)->name('billing.orders');
        Route::get('/faturalama/ayarlar', \App\Livewire\Billing\Settings::class)->name('billing.settings');
        Route::get('/gorunum', \App\Livewire\Appearance::class)->name('appearance');
        Route::post('/dosya-yoneticisi/yukle', [\App\Http\Controllers\FileTransferController::class, 'upload'])->middleware('throttle:900,1,files.upload')->name('files.upload');
        Route::get('/dosya-yoneticisi/indir/{token}', [\App\Http\Controllers\FileTransferController::class, 'download'])->where('token', '[a-f0-9]{32}')->name('files.download');
        Route::get('/guvenlik/guvenlik-duvari', Security\Firewall::class)->name('security.firewall');
        Route::get('/guvenlik/kara-liste', Security\Lists::class)->defaults('kind', 'block')->name('security.block');
        Route::get('/guvenlik/beyaz-liste', Security\Lists::class)->defaults('kind', 'allow')->name('security.allow');
        Route::get('/guvenlik/ssh', Security\Ssh::class)->name('security.ssh');
        Route::get('/guvenlik/otomatik-engelleme', Security\Autoban::class)->name('security.autoban');
        Route::get('/guvenlik/ulke-engelleme', Security\Geo::class)->name('security.geo');
        Route::get('/guvenlik/zararli-yazilim', Security\Malware::class)->name('security.malware');
        Route::get('/guvenlik/waf', Security\Waf::class)->name('security.waf');
        Route::get('/guvenlik/oturumlar', Security\Sessions::class)->name('security.sessions');
        Route::get('/guvenlik/parola-politikasi', Security\Passwords::class)->name('security.passwords');
        Route::get('/yedekleme', \App\Livewire\Backup\Index::class)->name('backup.index');
        Route::get('/yedekleme/ayarlar', \App\Livewire\Backup\Settings::class)->name('backup.settings');
        Route::get('/yedekleme/dis-hedefler', \App\Livewire\Backup\Remote::class)->name('backup.remote');
        Route::get('/yedekleme/uygulama-kayitlari', \App\Livewire\Backup\Apps::class)->name('backup.apps');
        Route::get('/dns', Dns\Zones::class)->name('dns.zones');
        Route::get('/dns/bolge/{zone}', Dns\Zone::class)->where('zone', '[a-z0-9.-]+')->name('dns.zone');
        Route::get('/dns/nameserver', Dns\Settings::class)->defaults('tab', 'ns')->name('dns.nameservers');
        Route::get('/dns/sablon', Dns\Settings::class)->defaults('tab', 'template')->name('dns.templates');
        Route::get('/dns/dnssec', Dns\Dnssec::class)->name('dns.dnssec');
        Route::get('/dns/ikincil', Dns\Secondary::class)->name('dns.secondary');
        Route::get('/dns/ters', Dns\Ptr::class)->name('dns.ptr');
        Route::get('/dns/cloudflare', Dns\Cloudflare::class)->name('dns.cloudflare');
        Route::post('/veritabanlari/phpmyadmin/ac', [\App\Http\Controllers\PhpMyAdminController::class, 'open'])->middleware('throttle:20,1,mysql.phpmyadmin.open')->name('mysql.phpmyadmin.open');
        Route::get('/sunucu/guc', Server\Power::class)->name('server.power');
        Route::get('/sunucu/araclar', Server\Tools::class)->name('server.tools');
        Route::get('/sunucu/saat', Server\Time::class)->name('server.time');
        Route::get('/sunucu/ad', Server\Hostname::class)->name('server.hostname');
        Route::get('/sunucu/sayfalar', Server\Pages::class)->name('server.pages');
        Route::get('/nonepanel-destek', \App\Livewire\VendorSupport::class)->name('vendor.support');
        Route::get('/sunucu/gorevler', Server\Cron::class)->name('server.cron');
        Route::get('/sunucu/gunlukler', Server\Logs::class)->name('server.logs');
        Route::get('/sunucu/tutarlilik', Server\Reconcile::class)->name('server.reconcile');
        Route::get('/sunucu/karantina', Server\Quarantine::class)->name('server.quarantine');
    });
});

// Dil seçimi (giriş ekranında da). Girişliyse kullanıcıya kaydedilir.
Route::post('/dil', function (Illuminate\Http\Request $r) {
    $l = $r->input('locale');
    abort_unless(isset(Locale::SUPPORTED[$l]), 422);
    if ($r->user()) {
        $r->user()->forceFill(['locale' => $l])->save();
    }

    return back()->withCookie(cookie()->forever('np_locale', $l, null, null, true, true, false, 'lax'));
})->middleware('throttle:30,1,locale.set')->name('locale.set');

