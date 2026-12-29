<?php

// Müşteri paneli rotaları (4644, karar #89). Tüm adlar "u." ile başlar (PanelGate yalnızca bunlara izin verir).

use App\Http\Controllers\Customer\AuthController;
use App\Http\Controllers\Customer\PhpMyAdminController as CustomerPma;
use App\Livewire\Customer;
use Illuminate\Support\Facades\Route;

Route::get('/giris', [AuthController::class, 'show'])->name('u.login');
Route::get('/_np/marka/{file}', \App\Http\Controllers\BrandLogoController::class)->where('file', 'logo-[a-f0-9]{16}\.(png|jpg|webp)')->name('u.brand.logo');
Route::post('/giris', [AuthController::class, 'login'])->middleware('throttle:20,1,u.login.post')->name('u.login.post');
Route::get('/giris/dogrulama', [AuthController::class, 'twoFactor'])->name('u.login.2fa');
Route::post('/giris/dogrulama', [AuthController::class, 'twoFactorVerify'])->middleware('throttle:20,1,u.login.2fa.post')->name('u.login.2fa.post');
Route::get('/_np/gir/{token}', [AuthController::class, 'impersonate'])->where('token', '[A-Za-z0-9]{40,80}')->name('u.impersonate');
// hesap etkinleştirme (0.1.4): tek kullanımlık parola belirleme bağlantısı
Route::get('/_np/parola/{token}', [\App\Http\Controllers\Customer\ActivationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1,u.activate')->name('u.activate');
Route::post('/_np/parola/{token}', [\App\Http\Controllers\Customer\ActivationController::class, 'store'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1,u.activate.post')->name('u.activate.post');
// faturalama (0.1.7): herkese açık sipariş sayfası ve ödeme dönüşleri (ön kapı, yönetici sürecinde)
Route::get('/satin-al', [\App\Http\Controllers\Customer\ShopController::class, 'index'])->middleware('throttle:60,1,u.shop')->name('u.shop');
Route::get('/satin-al/siparis-ver', [\App\Http\Controllers\Customer\ShopController::class, 'form'])->middleware('throttle:60,1,u.shop.form')->name('u.shop.form');
Route::post('/satin-al', [\App\Http\Controllers\Customer\ShopController::class, 'store'])->middleware('throttle:6,10,u.shop.store')->name('u.shop.store');
Route::get('/satin-al/siparis/{token}', [\App\Http\Controllers\Customer\ShopController::class, 'order'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1,u.shop.order')->name('u.shop.order');
Route::get('/satin-al/siparis/{token}/ode/{method}', [\App\Http\Controllers\Customer\ShopController::class, 'pay'])->where(['token' => '[A-Za-z0-9]{48}', 'method' => 'iyzico|paytr|stripe|bank'])->middleware('throttle:10,5,u.shop.pay')->name('u.shop.pay');
Route::get('/satin-al/siparis/{token}/makbuz', [\App\Http\Controllers\Customer\ShopController::class, 'receipt'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1,u.shop.receipt')->name('u.shop.receipt');
Route::get('/satin-al/sozlesme/{kind}', [\App\Http\Controllers\Customer\ShopController::class, 'terms'])->middleware('throttle:60,1,u.shop.terms')->name('u.shop.terms');
Route::post('/_np/odeme/iyzico/{token}', [\App\Http\Controllers\Customer\ShopController::class, 'iyzico'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1,u.pay.iyzico')->name('u.pay.iyzico');
Route::get('/_np/odeme/stripe/{token}', [\App\Http\Controllers\Customer\ShopController::class, 'stripe'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1,u.pay.stripe')->name('u.pay.stripe');
Route::post('/_np/odeme/stripe-webhook', [\App\Http\Controllers\Customer\ShopController::class, 'stripeHook'])->middleware('throttle:120,1,u.pay.stripe.hook')->name('u.pay.stripe.hook');
Route::post('/_np/odeme/paytr', [\App\Http\Controllers\Customer\ShopController::class, 'paytr'])->middleware('throttle:120,1,u.pay.paytr')->name('u.pay.paytr');

Route::post('/dil', function (\Illuminate\Http\Request $r) {
    $l = $r->input('locale');
    abort_unless(array_key_exists($l, \App\Support\Locale::SUPPORTED), 422);
    // girişli müşteri: seçim hesaba kaydedilir (yönetici hesabın panelini görüntülerken yalnızca çerez).
    // Ön kapıda çalışır (karar #158): hesap oturumdaki belirteçten, oturumdaki hesap kimliğinden değil
    $t = \App\Services\CustomerTokens::resolve((string) session('np_ct'));
    if ($t && ! $t->impersonator_id) {
        $t->account->forceFill(['locale' => $l])->save();
    }

    // aynı sayfaya dön: sipariş sayfaları yönlendiren adresi göndermez (no-referrer); yalnızca bu sitedeki yol kabul edilir
    $to = (string) $r->input('to');
    $resp = preg_match('#^/(?![/\\\\])[^\s]*$#', $to) ? redirect($to) : back();

    return $resp->withCookie(cookie()->forever('np_locale', $l, null, null, true, true, false, 'lax'));
})->middleware('throttle:30,1,u.locale.set')->name('u.locale.set');

// nginx auth_request (phpMyAdmin, karar #91): oturum yoksa 401, yönlendirme yok
Route::get('/_np/pma-auth', [CustomerPma::class, 'auth'])->name('u.pma-auth');

Route::middleware('customer')->group(function () {
    Route::post('/cikis', [AuthController::class, 'logout'])->name('u.logout');
    Route::get('/', Customer\Dashboard::class)->name('u.dashboard');
    Route::get('/istatistikler', Customer\Stats::class)->name('u.stats');
    Route::get('/ip-engelleme', Customer\SiteTools::class)->name('u.sitetools');
    Route::get('/veritabanlari', Customer\Databases::class)->name('u.databases');
    Route::get('/parola', Customer\Password::class)->name('u.password');
    Route::get('/menu-sirasi', Customer\MenuSettings::class)->name('u.menu');
    Route::get('/alan-adlari', Customer\Domains::class)->name('u.domains');
    Route::get('/yonlendirmeler', Customer\Redirects::class)->name('u.redirects');
    Route::get('/erisim-korumasi', Customer\Access::class)->name('u.access');
    Route::get('/apache', Customer\Apache::class)->name('u.apache');
    Route::get('/uygulama-kurulumu', Customer\WebApps::class)->name('u.webapps');
    Route::get('/uygulamalar', Customer\Apps::class)->name('u.apps');
    Route::get('/git', Customer\Git::class)->name('u.git');
    Route::get('/postgresql', Customer\Postgres::class)->name('u.pg');
    Route::get('/asistan', Customer\Assistant::class)->name('u.ai');
    Route::get('/destek', Customer\Support::class)->name('u.support');
    Route::get('/odemeler', Customer\Payments::class)->name('u.payments');
    Route::get('/yardim/{slug?}', Customer\Help::class)->where('slug', '[a-z0-9-]+')->name('u.help');
    Route::get('/destek/ek/{message}/{file}', \App\Http\Controllers\SupportFileController::class)->whereNumber('message')->where('file', '[A-Za-z0-9]{32}\.[a-z]{3,4}')->name('u.support.file');
    Route::get('/dns', Customer\Dns::class)->name('u.dns');
    Route::get('/dns/{zone}', Customer\DnsZone::class)->where('zone', '[a-z0-9.-]+')->name('u.dns.zone');
    Route::get('/php', Customer\Php::class)->name('u.php');
    Route::get('/dosyalar', Customer\Files::class)->name('u.files');
    Route::get('/terminal', Customer\Terminal::class)->name('u.terminal');
    Route::get('/zamanlanmis-gorevler', Customer\Cron::class)->name('u.cron');
    Route::get('/virus-taramasi', Customer\Malware::class)->name('u.malware');
    Route::get('/ftp', Customer\Ftp::class)->name('u.ftp');
    Route::get('/e-posta', Customer\Mail::class)->name('u.mail');
    Route::get('/e-posta/webmail', [\App\Http\Controllers\WebmailController::class, 'customer'])->middleware('throttle:30,1,u.mail.webmail')->name('u.mail.webmail');
    Route::get('/e-posta/ayar-dosyasi', [\App\Http\Controllers\WebmailController::class, 'profileCustomer'])->name('u.mail.profile');
    Route::post('/dosyalar/yukle', [\App\Http\Controllers\FileTransferController::class, 'upload'])->middleware('throttle:900,1,u.files.upload')->name('u.files.upload');
    Route::get('/dosyalar/indir/{token}', [\App\Http\Controllers\FileTransferController::class, 'download'])->where('token', '[a-f0-9]{32}')->name('u.files.download');
    Route::get('/yedekler', Customer\Backups::class)->name('u.backups');
    Route::get('/yedekler/bulut', Customer\BackupRemote::class)->name('u.backups.remote');
    Route::get('/veritabanlari/phpmyadmin', [CustomerPma::class, 'back'])->name('u.pma');
    Route::post('/veritabanlari/phpmyadmin/ac', [CustomerPma::class, 'open'])->middleware('throttle:20,1,u.pma.open')->name('u.pma.open');
});
