<?php

namespace App\Http\Controllers\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Illuminate\Http\Request;

/** Müşteri paneli phpMyAdmin (karar #73, #91): yalnızca kendi hesabının veritabanları, geçici MariaDB kullanıcısıyla. */
class PhpMyAdminController
{
    /** nginx auth_request: müşteri oturumu açık, hesap askıda değil ve özellik açıksa 204 */
    public function auth(Request $request)
    {
        $a = auth('customer')->user();
        $ok = $a && $a->status !== 'suspended' && Features::effective($a, 'phpmyadmin');

        return response('', $ok ? 204 : 401)->header('Cache-Control', 'no-store');
    }

    /** phpMyAdmin'in giriş/çıkış adresi: veritabanları sayfasına dön */
    public function back()
    {
        return redirect()->route('u.databases');
    }

    public function open(CustomerCore $core)
    {
        $a = auth('customer')->user();
        if (! Features::effective($a, 'phpmyadmin')) {
            return redirect()->route('u.databases')->with('np-toast', ['type' => 'error', 'message' => __('Paketinde phpMyAdmin yok; hizmet sağlayıcınla görüş.')]);
        }
        try {
            $r = $core->call('mysql.pma.token', [], timeout: 60);
        } catch (NoneCoreException $e) {
            return redirect()->route('u.databases')->with('np-toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect('/phpmyadmin/np-signon.php?t='.$r['token'])->header('Cache-Control', 'no-store');
    }
}
