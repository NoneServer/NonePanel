<?php

// REST API v1 (karar #100): yalnızca root panelinin portunda (müşteri portunda yüklenmez) — Git webhook'u hariç.
// Kimlik: "Authorization: Bearer np_…" (Ayarlar → API anahtarları). Belgeler panelde aynı sayfada.

use App\Http\Controllers\Api\AccountsApi;
use Illuminate\Support\Facades\Route;

// Git webhook'u (karar #111) her iki portta: müşterinin deposu müşteri portunu çağırır (yönetici portu kısıtlanabilir).
// Adresteki gizli anahtar NoneCore'da sabit zamanlı doğrulanır; dakikada en fazla 30 istek.
Route::post('/hook/git/{user}/{name}/{key}', \App\Http\Controllers\GitHookController::class)->middleware('throttle:30,1')->name('hook.git');

if (\App\Support\Panel::isUser()) {
    return;
}

// MCP sunucusu (karar #114): yapay zekâ istemcileri için; asistanla aynı araçlar. GET/DELETE (eski oturum akışı) 405.
Route::post('/mcp', \App\Http\Controllers\Api\McpController::class)->middleware('api.auth:mcp:read')->name('mcp');
Route::match(['get', 'delete'], '/mcp', fn () => response('', 405)->header('Allow', 'POST'));

Route::prefix('v1')->group(function () {
    Route::get('/accounts', [AccountsApi::class, 'index'])->middleware('api.auth:accounts:read');
    Route::get('/accounts/{username}', [AccountsApi::class, 'show'])->middleware('api.auth:accounts:read');
    Route::post('/accounts', [AccountsApi::class, 'store'])->middleware('api.auth:accounts:write');
    Route::post('/accounts/{username}/suspend', [AccountsApi::class, 'suspend'])->middleware('api.auth:accounts:write');
    Route::post('/accounts/{username}/unsuspend', [AccountsApi::class, 'unsuspend'])->middleware('api.auth:accounts:write');
    Route::post('/accounts/{username}/password', [AccountsApi::class, 'password'])->middleware('api.auth:accounts:write');
    Route::post('/accounts/{username}/package', [AccountsApi::class, 'package'])->middleware('api.auth:accounts:write');
    Route::delete('/accounts/{username}', [AccountsApi::class, 'destroy'])->middleware('api.auth:accounts:delete');
    Route::post('/accounts/{username}/login', [AccountsApi::class, 'login'])->middleware('api.auth:accounts:login');
    Route::get('/packages', [AccountsApi::class, 'packages'])->middleware('api.auth:packages:read');
    Route::get('/server', [AccountsApi::class, 'server'])->middleware('api.auth:server:read');
    Route::fallback(fn () => response()->json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => __('Böyle bir API adresi yok.')]], 404));
});
