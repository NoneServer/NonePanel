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

    /** iPhone / iPad / Mac için e-posta ayar dosyası (.mobileconfig, karar #129); parola içermez */
    public function profileRoot(Request $request, NoneCore $core)
    {
        $acc = (string) $request->query('hesap', '');
        abort_unless(Account::where('username', $acc)->exists(), 404);

        return $this->profile($core, ['username' => $acc], (string) $request->query('adres', ''));
    }

    public function profileCustomer(Request $request, CustomerCore $core)
    {
        return $this->profile($core, [], (string) $request->query('adres', ''));
    }

    protected function profile(NoneCore $core, array $u, string $addr)
    {
        $addr = strtolower(trim($addr));
        $found = false;
        foreach ($core->call('mail.list', $u, timeout: 30)['domains'] ?? [] as $d) {
            foreach ($d['boxes'] ?? [] as $b) {
                $found = $found || $b['address'] === $addr;
            }
        }
        abort_unless($found && str_contains($addr, '@'), 404);
        $dom = substr(strrchr($addr, '@'), 1);
        $host = 'mail.'.$dom;
        $uuid = fn () => strtoupper((string) \Illuminate\Support\Str::uuid());
        $e = fn ($s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>PayloadContent</key><array><dict>
<key>EmailAccountDescription</key><string>'.$e($addr).'</string>
<key>EmailAccountName</key><string>'.$e($addr).'</string>
<key>EmailAccountType</key><string>EmailTypeIMAP</string>
<key>EmailAddress</key><string>'.$e($addr).'</string>
<key>IncomingMailServerAuthentication</key><string>EmailAuthPassword</string>
<key>IncomingMailServerHostName</key><string>'.$e($host).'</string>
<key>IncomingMailServerPortNumber</key><integer>993</integer>
<key>IncomingMailServerUseSSL</key><true/>
<key>IncomingMailServerUsername</key><string>'.$e($addr).'</string>
<key>OutgoingMailServerAuthentication</key><string>EmailAuthPassword</string>
<key>OutgoingMailServerHostName</key><string>'.$e($host).'</string>
<key>OutgoingMailServerPortNumber</key><integer>465</integer>
<key>OutgoingMailServerUseSSL</key><true/>
<key>OutgoingMailServerUsername</key><string>'.$e($addr).'</string>
<key>OutgoingPasswordSameAsIncomingPassword</key><true/>
<key>PayloadDisplayName</key><string>'.$e($addr).'</string>
<key>PayloadIdentifier</key><string>'.$e('mail.'.$dom.'.'.str_replace(['@', '.'], '-', $addr)).'</string>
<key>PayloadType</key><string>com.apple.mail.managed</string>
<key>PayloadUUID</key><string>'.$uuid().'</string>
<key>PayloadVersion</key><integer>1</integer>
</dict></array>
<key>PayloadDisplayName</key><string>'.$e($addr).' e-posta</string>
<key>PayloadIdentifier</key><string>'.$e('profile.'.$dom.'.'.str_replace(['@', '.'], '-', $addr)).'</string>
<key>PayloadRemovalDisallowed</key><false/>
<key>PayloadType</key><string>Configuration</string>
<key>PayloadUUID</key><string>'.$uuid().'</string>
<key>PayloadVersion</key><integer>1</integer>
</dict></plist>
';

        return response($xml, 200, [
            'Content-Type' => 'application/x-apple-aspen-config',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^a-z0-9._-]/', '-', $addr).'.mobileconfig"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
