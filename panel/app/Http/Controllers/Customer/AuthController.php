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
        // geçerli belirteç varsa panele (karar #158: oturumdaki hesap kimliği tek başına yeterli değil)
        if (\App\Services\CustomerTokens::resolve((string) session('np_ct'))) {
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
        // validate oturum açmaz: giriş olayı yalnızca gerçekten oturum açılınca (finish) oluşur (#104)
        if (! Auth::guard('customer')->validate(['username' => $username, 'password' => $data['password']])) {
            RateLimiter::hit($key, 60);
            event(new \Illuminate\Auth\Events\Failed('customer', $acc, ['username' => $username]));

            return back()->withInput($request->only('login'))->withErrors(['login' => __('Kullanıcı adı ya da parola hatalı.')]);
        }
        RateLimiter::clear($key);
        $a = $acc ?? Account::where('username', $username)->firstOrFail();
        if ($a->status !== 'active' && ! $a->canPayWhileSuspended()) {
            return back()->withErrors(['login' => __('Hesap askıda. Ayrıntı için hizmet sağlayıcınla görüş.')]);
        }
        // iki aşamalı doğrulama (karar #95): parola doğruysa oturum açılmaz, kod sorulur
        if ($a->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('np_u2fa', ['id' => $a->id, 'until' => time() + 300]);

            return redirect()->route('u.login.2fa');
        }

        return $this->finish($request, $a);
    }

    private function finish(Request $request, Account $a)
    {
        Auth::guard('customer')->login($a);
        $request->session()->regenerate();
        // müşteri süreci kimliği bu belirteçle kanıtlar (karar #158); süreç kendisi belirteç üretemez
        $request->session()->put('np_ct', \App\Services\CustomerTokens::issue($a, null, (string) $request->ip(), $request->userAgent()));
        $a->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->saveQuietly();

        return redirect()->intended(route('u.dashboard'));
    }

    private function pending(Request $request): ?Account
    {
        $p = $request->session()->get('np_u2fa');
        if (! is_array($p) || ($p['until'] ?? 0) < time()) {
            $request->session()->forget('np_u2fa');

            return null;
        }
        $a = Account::find($p['id'] ?? 0);

        return $a && $a->hasTwoFactor() && ($a->status === 'active' || $a->canPayWhileSuspended()) ? $a : null;
    }

    public function twoFactor(Request $request)
    {
        if (! $this->pending($request)) {
            return redirect()->route('u.login')->with('status', __('Oturumun süresi doldu; yeniden giriş yap.'));
        }

        return view('customer.two-factor');
    }

    public function twoFactorVerify(Request $request)
    {
        $a = $this->pending($request);
        if (! $a) {
            return redirect()->route('u.login')->with('status', __('Oturumun süresi doldu; yeniden giriş yap.'));
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $key = 'u-2fa:'.$a->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => __('Çok fazla deneme. :s saniye sonra yeniden dene.', ['s' => RateLimiter::availableIn($key)])]);
        }
        if (! $a->verifyTwoFactor($data['code'])) {
            RateLimiter::hit($key, 300);
            event(new \Illuminate\Auth\Events\Failed('customer', $a, ['username' => $a->username, '2fa' => true]));

            return back()->withErrors(['code' => __('Kod geçersiz.')]);
        }
        RateLimiter::clear($key);
        $request->session()->forget('np_u2fa');

        return $this->finish($request, $a);
    }

    public function logout(Request $request)
    {
        // müşteri sürecinde: belirteç aracıda iptal edilir (karar #158)
        if (\App\Support\Panel::isCustomerPool()) {
            rescue(fn () => \App\Services\Broker::call('auth.logout', [], 10), null, false);
        } else {
            \App\Services\CustomerTokens::revoke((string) $request->session()->get('np_ct'));
        }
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
        $request->attributes->set('np_impersonating', true); // giriş geçmişine yazılmaz (#104)
        Auth::guard('customer')->login($a);
        $request->session()->regenerate();
        $request->session()->put('np_impersonator', $d['by'] ?? null);
        $request->session()->put('np_ct', \App\Services\CustomerTokens::issue($a, (int) ($d['by'] ?? 0) ?: -1, (string) $request->ip(), $request->userAgent()));

        return redirect()->route('u.dashboard');
    }
}
