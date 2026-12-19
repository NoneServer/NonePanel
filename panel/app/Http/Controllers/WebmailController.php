<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\CustomerCore;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Http\Request;

/**
 * Panelden tek tıkla webmail girişi (karar #125): NoneCore tek kullanımlık, 60 saniyelik bir kod verir;
 * tarayıcı https://mail.<alan>/ adresine bu kodla gider. Kutunun parolası panelde bilinmez ve gerekmez.
 */
class WebmailController extends Controller
{
    public function root(Request $request, NoneCore $core)
    {
        $acc = (string) $request->query('hesap', '');
        abort_unless(Account::where('username', $acc)->exists(), 404);

        return $this->go($core, ['username' => $acc, 'address' => (string) $request->query('adres', '')], 'mail.index', ['hesap' => $acc]);
    }

    public function customer(Request $request, CustomerCore $core)
    {
        return $this->go($core, ['address' => (string) $request->query('adres', '')], 'u.mail', []);
    }

    protected function go(NoneCore $core, array $params, string $back, array $backParams)
    {
        try {
            $r = $core->call('mail.sso', $params, timeout: 20);
        } catch (NoneCoreException $e) {
            return redirect()->route($back, $backParams)->with('np-toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return redirect()->away($r['url']);
    }
}
