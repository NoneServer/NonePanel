<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Http\Request;

/** phpMyAdmin erişimi (karar #72). */
class PhpMyAdminController
{
    /** nginx auth_request: yalnızca giriş yapmış ve 2FA'sı kurulu yönetici */
    public function auth(Request $request)
    {
        $u = $request->user();

        return response('', $u && $u->two_factor_confirmed_at ? 204 : 401)->header('Cache-Control', 'no-store');
    }

    /** Hesap için geçici kullanıcı + tek kullanımlık token → phpMyAdmin */
    public function open(Request $request, NoneCore $core)
    {
        $data = $request->validate(['account' => ['required', 'string'], 'nonce' => ['nullable', 'string', 'max:64']]);
        $data['nonce'] = (string) ($request->query('nonce') ?: ($data['nonce'] ?? ''));
        if ($data['account'] === '*') {
            // Tüm veritabanları: son 2 dakika içinde 2FA kodu doğrulanmış olmalı (tek kullanımlık onay)
            $ok = preg_match('/^[a-f0-9]{48}$/', (string) ($data['nonce'] ?? ''))
                && \Illuminate\Support\Facades\Cache::pull('pma-root:'.$request->user()->id.':'.$data['nonce']) === true;
            if (! $ok) {
                return redirect()->route('mysql.phpmyadmin')->with('np-toast', ['type' => 'error', 'message' => __('Önce doğrulama kodunu gir.')]);
            }
            $params = ['all' => true];
        } else {
            abort_unless(Account::where('username', $data['account'])->exists(), 404);
            $params = ['username' => $data['account']];
        }
        try {
            $r = $core->call('mysql.pma.token', $params, timeout: 60);
        } catch (NoneCoreException $e) {
            return redirect()->route('mysql.phpmyadmin')->with('np-toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect('/phpmyadmin/np-signon.php?t='.$r['token'])->header('Cache-Control', 'no-store');
    }
}
