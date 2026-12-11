<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Müşteri paneli girişi (karar #89): kullanıcı adı ya da alan adı + panel parolası (SFTP parolasıyla aynı).
 * Hız sınırı (IP + ad başına dakikada 5) ve otomatik IP engelleme (Failed olayı → autoban.report).
 */
class AuthController extends Controller
{
    public function show()
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('u.dashboard');
        }

        return view('customer.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:253'], 'password' => ['required', 'string', 'max:200']]);
        $login = Str::lower(trim($data['login']));
        $key = 'u-login:'.$request->ip().'|'.$login;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput($request->only('login'))->withErrors(['login' => __('Çok fazla deneme. :s saniye sonra yeniden dene.', ['s' => RateLimiter::availableIn($key)])]);
        }
        $acc = Account::where('username', $login)->orWhere('domain', $login)->first();
        $username = $acc?->username ?? $login;
        if (! Auth::guard('customer')->attempt(['username' => $username, 'password' => $data['password']])) {
            RateLimiter::hit($key, 60);

            return back()->withInput($request->only('login'))->withErrors(['login' => __('Kullanıcı adı ya da parola hatalı.')]);
        }
        RateLimiter::clear($key);
        $a = Auth::guard('customer')->user();
        if ($a->status !== 'active') {
            Auth::guard('customer')->logout();

            return back()->withErrors(['login' => __('Hesap askıda. Ayrıntı için hizmet sağlayıcınla görüş.')]);
        }
        $request->session()->regenerate();
        $a->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->saveQuietly();

        return redirect()->intended(route('u.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('u.login');
    }

    /** Root panelden "müşteri paneline gir" (tek kullanımlık, 60 sn geçerli belirteç) */
    public function impersonate(Request $request, string $token)
    {
        $d = Cache::pull('np-imp:'.hash('sha256', $token));
        abort_unless(is_array($d) && ($a = Account::find($d['account'] ?? 0)), 403);
        Auth::guard('customer')->login($a);
        $request->session()->regenerate();
        $request->session()->put('np_impersonator', $d['by'] ?? null);

        return redirect()->route('u.dashboard');
    }
}
