<?php

// REST API v1 (karar #100): yalnızca root panelinin portunda (müşteri portunda yüklenmez) — Git webhook'u hariç.
// Kimlik: "Authorization: Bearer np_…" (Ayarlar → API anahtarları). Belgeler panelde aynı sayfada.

use App\Http\Controllers\Api\AccountsApi;
use App\Http\Controllers\Api\ResourcesApi;
use Illuminate\Support\Facades\Route;

// aracıda API yok; müşteri paneli sürecinde de yok (müşteri portundaki Git webhook'unu ön kapı, yani yönetici havuzu işler — karar #158)
if (\App\Support\Panel::isBroker() || \App\Support\Panel::isCustomerPool()) {
    return;
}

// Git webhook'u (karar #111) her iki portta: müşterinin deposu müşteri portunu çağırır (yönetici portu kısıtlanabilir).
// Adresteki gizli anahtar NoneCore'da sabit zamanlı doğrulanır; dakikada en fazla 30 istek.
Route::post('/hook/git/{user}/{name}/{key}', \App\Http\Controllers\GitHookController::class)->middleware('throttle:30,1,hook.git')->name('hook.git');

if (\App\Support\Panel::isUser()) {
    return;
}

// MCP sunucusu (karar #114): yapay zekâ istemcileri için; asistanla aynı araçlar. GET/DELETE (eski oturum akışı) 405.
Route::post('/mcp', \App\Http\Controllers\Api\McpController::class)->middleware('api.auth:mcp:read')->name('mcp');
Route::match(['get', 'delete'], '/mcp', fn () => response('', 405)->header('Allow', 'POST'));

Route::prefix('v1')->group(function () {
    $m = fn (string $ability) => ['api.auth:'.$ability, 'api.idem']; // kimlik + yetki, sonra Idempotency-Key (0.1.4)
    Route::get('/accounts', [AccountsApi::class, 'index'])->middleware($m('accounts:read'));
    Route::get('/accounts/{username}', [AccountsApi::class, 'show'])->middleware($m('accounts:read'));
    Route::post('/accounts', [AccountsApi::class, 'store'])->middleware($m('accounts:write'));
    Route::post('/accounts/{username}/suspend', [AccountsApi::class, 'suspend'])->middleware($m('accounts:write'));
    Route::post('/accounts/{username}/unsuspend', [AccountsApi::class, 'unsuspend'])->middleware($m('accounts:write'));
    Route::post('/accounts/{username}/password', [AccountsApi::class, 'password'])->middleware($m('accounts:write'));
    Route::post('/accounts/{username}/package', [AccountsApi::class, 'package'])->middleware($m('accounts:write'));
    Route::delete('/accounts/{username}', [AccountsApi::class, 'destroy'])->middleware($m('accounts:delete'));
    Route::post('/accounts/{username}/login', [AccountsApi::class, 'login'])->middleware($m('accounts:login'));
    Route::post('/accounts/{username}/activation', [AccountsApi::class, 'activation'])->middleware($m('accounts:write'));
    Route::post('/accounts/{username}/renew', [AccountsApi::class, 'renew'])->middleware($m('accounts:write'));
    Route::get('/orders', [\App\Http\Controllers\Api\OrdersApi::class, 'index'])->middleware($m('orders:read'));
    Route::get('/orders/{number}', [\App\Http\Controllers\Api\OrdersApi::class, 'show'])->where('number', '[A-Z0-9-]{6,24}')->middleware($m('orders:read'));
    Route::post('/orders', [\App\Http\Controllers\Api\OrdersApi::class, 'store'])->middleware($m('orders:write'));
    Route::post('/orders/{number}/paid', [\App\Http\Controllers\Api\OrdersApi::class, 'paid'])->where('number', '[A-Z0-9-]{6,24}')->middleware($m('orders:write'));
    Route::get('/packages', [AccountsApi::class, 'packages'])->middleware($m('packages:read'));
    Route::get('/server', [AccountsApi::class, 'server'])->middleware($m('server:read'));

    // 0.1.4: alan adı, SSL, DNS, veritabanı, e-posta, yedek ve işler
    Route::get('/accounts/{username}/domains', [ResourcesApi::class, 'domains'])->middleware($m('domains:read'));
    Route::post('/accounts/{username}/domains', [ResourcesApi::class, 'domainAdd'])->middleware($m('domains:write'));
    Route::delete('/accounts/{username}/domains/{name}', [ResourcesApi::class, 'domainRemove'])->middleware($m('domains:write'));
    Route::get('/accounts/{username}/ssl', [ResourcesApi::class, 'ssl'])->middleware($m('ssl:read'));
    Route::post('/accounts/{username}/ssl', [ResourcesApi::class, 'sslIssue'])->middleware($m('ssl:write'));
    Route::get('/accounts/{username}/databases', [ResourcesApi::class, 'databases'])->middleware($m('databases:read'));
    Route::post('/accounts/{username}/databases', [ResourcesApi::class, 'databaseCreate'])->middleware($m('databases:write'));
    Route::delete('/accounts/{username}/databases/{name}', [ResourcesApi::class, 'databaseDelete'])->middleware($m('databases:write'));
    Route::get('/accounts/{username}/mailboxes', [ResourcesApi::class, 'mailboxes'])->middleware($m('mail:read'));
    Route::post('/accounts/{username}/mailboxes', [ResourcesApi::class, 'mailboxCreate'])->middleware($m('mail:write'));
    Route::delete('/accounts/{username}/mailboxes/{address}', [ResourcesApi::class, 'mailboxDelete'])->middleware($m('mail:write'));
    Route::get('/dns/zones', [ResourcesApi::class, 'zones'])->middleware($m('dns:read'));
    Route::get('/dns/zones/{zone}', [ResourcesApi::class, 'zone'])->middleware($m('dns:read'));
    Route::put('/dns/zones/{zone}/records', [ResourcesApi::class, 'zoneSet'])->middleware($m('dns:write'));
    Route::get('/backups', [ResourcesApi::class, 'backups'])->middleware($m('backup:read'));
    Route::post('/backups/run', [ResourcesApi::class, 'backupRun'])->middleware($m('backup:write'));
    Route::get('/jobs', [ResourcesApi::class, 'jobs'])->middleware($m('jobs:read'));
    Route::fallback(fn () => response()->json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => __('Böyle bir API adresi yok.')]], 404));
});
