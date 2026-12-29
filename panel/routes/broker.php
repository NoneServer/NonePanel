<?php

// Aracı (karar #158): müşteri paneli süreci (nonepanel-c) yönetici havuzuna yalnızca buradan ulaşır.
// nginx 127.0.0.1:7445 → panel havuzu, fastcgi_param NP_BROKER 1. Oturum, çerez ve CSRF yok; her işlem
// X-NP-Token başlığındaki müşteri belirteciyle (customer_tokens) hesaba bağlanır.

use App\Http\Controllers\BrokerController;
use Illuminate\Support\Facades\Route;

Route::post('/_b/{action}', BrokerController::class)->where('action', '[a-z0-9._]{2,40}')->name('b.action');
