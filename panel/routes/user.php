<?php

// Müşteri paneli rotaları (4644, karar #89). Tüm adlar "u." ile başlar (PanelGate yalnızca bunlara izin verir).

use App\Http\Controllers\Customer\AuthController;
use App\Livewire\Customer;
use Illuminate\Support\Facades\Route;

Route::get('/giris', [AuthController::class, 'show'])->name('u.login');
Route::post('/giris', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('u.login.post');
Route::get('/_np/gir/{token}', [AuthController::class, 'impersonate'])->where('token', '[A-Za-z0-9]{40,80}')->name('u.impersonate');
Route::post('/dil', function (\Illuminate\Http\Request $r) {
    $l = $r->input('locale');
    abort_unless(array_key_exists($l, \App\Support\Locale::SUPPORTED), 422);

    return back()->withCookie(cookie()->forever('np_locale', $l, null, null, true, true, false, 'lax'));
})->middleware('throttle:30,1')->name('u.locale.set');

Route::middleware('customer')->group(function () {
    Route::post('/cikis', [AuthController::class, 'logout'])->name('u.logout');
    Route::get('/', Customer\Dashboard::class)->name('u.dashboard');
    Route::get('/veritabanlari', Customer\Databases::class)->name('u.databases');
    Route::get('/parola', Customer\Password::class)->name('u.password');
    Route::get('/alan-adlari', Customer\Domains::class)->name('u.domains');
    Route::get('/yonlendirmeler', Customer\Redirects::class)->name('u.redirects');
    Route::get('/dns', Customer\Dns::class)->name('u.dns');
    Route::get('/dns/{zone}', Customer\DnsZone::class)->where('zone', '[a-z0-9.-]+')->name('u.dns.zone');
    Route::get('/php', Customer\Php::class)->name('u.php');
});
