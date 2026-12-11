<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Support\Panel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Root → "müşteri paneline gir" (karar #89): 60 sn geçerli, tek kullanımlık belirteçle müşteri portuna. */
class CustomerPanelController extends Controller
{
    public function __invoke(string $username)
    {
        $a = Account::where('username', $username)->firstOrFail();
        $token = Str::random(64);
        Cache::put('np-imp:'.hash('sha256', $token), ['account' => $a->id, 'by' => auth()->id()], 60);
        Log::info('müşteri paneline yönetici girişi', ['account' => $a->username, 'by' => auth()->user()->email, 'ip' => request()->ip()]);

        // CSP form-action 'self' başka porta yönlendirmeyi engeller: geçiş sayfası belirteçli adrese götürür
        return response()->view('customer.handoff', ['url' => Panel::userUrl('/_np/gir/'.$token), 'account' => $a])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
