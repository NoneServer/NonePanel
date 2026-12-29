<?php

namespace App\Http\Controllers\Customer;

use App\Services\Activation;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\PasswordPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/** Etkinleştirme bağlantısı (0.1.4): müşteri ilk parolasını kendisi belirler; bağlantı tek kullanımlık */
class ActivationController
{
    public function show(string $token)
    {
        $a = Activation::account($token);

        return response()->view('customer.activate', ['account' => $a, 'token' => $token])
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }

    public function store(Request $r, NoneCore $core, string $token)
    {
        $a = Activation::account($token);
        if (! $a) {
            return redirect()->route('u.activate', $token);
        }
        $r->validate(['password' => array_merge(PasswordPolicy::rules('customer', [$a->username, $a->domain, (string) $a->email]), ['confirmed'])],
            [], ['password' => __('parola')]);
        if ($a->status !== 'active') {
            return back()->withErrors(['password' => __('Hesap askıda; hizmet sağlayıcınla görüş.')]);
        }
        // müşteri panelinin NoneCore bağlantısı yalnızca oturumdaki hesabın adına çalışır: önce oturum aç
        Auth::guard('customer')->login($a);
        try {
            $core->call('account.password', ['password' => (string) $r->input('password')], timeout: 60);
        } catch (NoneCoreException $e) {
            Auth::guard('customer')->logout();

            return back()->withErrors(['password' => $e->getMessage()]);
        }
        $a->forceFill(['panel_password' => Hash::make((string) $r->input('password')), 'last_login_at' => now(), 'last_login_ip' => $r->ip()])->save();
        Activation::consume($token);
        $r->session()->regenerate();
        // müşteri süreci için oturum belirteci (karar #158)
        $r->session()->put('np_ct', \App\Services\CustomerTokens::issue($a, null, (string) $r->ip(), $r->userAgent()));
        Log::info('hesap etkinleştirildi (parola belirlendi)', ['username' => $a->username, 'ip' => $r->ip()]);

        return redirect()->route('u.dashboard');
    }
}
