<?php

namespace App\Services;

use App\Livewire\Accounts\Create;
use App\Livewire\Accounts\Index;
use App\Models\Account;
use App\Models\Package;
use App\Models\Setting;
use App\Support\Panel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Hesap açma (0.1.7): REST API ve faturalama (ödeme sonrası) aynı yolu kullanır.
 * Hata olursa ProvisionException (kod, ileti, alan hataları) atar.
 */
class Provisioner
{
    /** @return array{account: Account, password: string, notified: ?string, warnings: array} */
    public static function create(array $in, NoneCore $core): array
    {
        $in['domain'] = rtrim(strtolower(trim(preg_replace('#^(https?://)?(www\.)?#i', '', (string) ($in['domain'] ?? '')))), '/.');
        $v = Validator::make($in, [
            'domain' => ['required', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$/', 'unique:accounts,domain'],
            'username' => ['nullable', 'regex:/^[a-z][a-z0-9]{2,15}$/', 'not_in:'.implode(',', Create::RESERVED), 'unique:accounts,username'],
            'package' => ['required'],
            'php' => ['nullable', 'regex:/^\d\.\d$/'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'password' => \App\Support\PasswordPolicy::rules('customer', [(string) ($in['username'] ?? ''), (string) $in['domain'], (string) ($in['email'] ?? '')], false),
            'notify' => ['nullable', 'in:none,activation,password'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'billing_cycle' => ['nullable', 'in:none,monthly,yearly,custom'],
        ]);
        $cycle = $in['billing_cycle'] ?? (! empty($in['expires_at']) ? 'custom' : 'none');
        $expires = $in['expires_at'] ?? match ($cycle) { 'monthly' => now()->addMonthNoOverflow()->toDateString(), 'yearly' => now()->addYearNoOverflow()->toDateString(), default => null };
        if ($cycle === 'custom' && ! $expires) {
            throw new ProvisionException('invalid_params', __('billing_cycle custom için expires_at gerekli.'));
        }
        $notify = $in['notify'] ?? 'none';
        if ($notify !== 'none' && empty($in['email'])) {
            throw new ProvisionException('invalid_params', __('notify için email gerekli.'), ['email' => [__('notify için email gerekli.')]]);
        }
        if ($v->fails()) {
            throw new ProvisionException('invalid_params', $v->errors()->first(), $v->errors()->toArray());
        }
        $pkg = $in['package'] instanceof Package ? $in['package']
            : Package::shared()->where(fn ($q) => $q->where('id', $in['package'])->orWhere('name', $in['package']))->first();
        if (! $pkg) {
            throw new ProvisionException('invalid_params', __('Paket bulunamadı.'), ['package' => [__('Paket bulunamadı.')]]);
        }
        $username = $in['username'] ?? Create::suggestUsername($in['domain']);
        if ($username === '' || posix_getpwnam($username)) {
            throw new ProvisionException('invalid_params', __('Alan adından kullanıcı adı üretilemedi; username gönder.'));
        }
        $installed = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')->all();
        $allowed = $pkg->allowedPhp($installed);
        $php = $in['php'] ?? (in_array(Setting::get('php.default'), $allowed, true) ? Setting::get('php.default') : ($allowed[0] ?? null));
        if (! $php || ! in_array($php, $allowed, true)) {
            throw new ProvisionException('invalid_params', __('Bu paket için PHP :v kullanılamaz.', ['v' => $php ?? '?']));
        }
        $password = $in['password'] ?? Index::newPassword();
        $res = $core->call('account.create', ['username' => $username, 'domain' => $in['domain'], 'php' => $php,
            'password' => $password, 'limits' => $pkg->limits()], timeout: 180);
        $a = Account::create(['username' => $res['username'], 'domain' => $res['domain'], 'package_id' => $pkg->id, 'email' => $in['email'] ?? null,
            'php' => $res['php'], 'uid' => $res['uid'], 'status' => $res['status'], 'billing_cycle' => $cycle, 'starts_at' => now()->toDateString(),
            'expires_at' => $expires]);
        $a->forceFill(['panel_password' => Hash::make($password)])->save();
        $warn = [];
        try {
            Features::apply($core, $a->fresh('package'));
        } catch (NoneCoreException $e) {
            $warn[] = $e->getMessage();
        }
        // hesap bilgilerini müşteriye bildir: "activation" (önerilen) parola yerine tek kullanımlık parola belirleme bağlantısı yollar
        $notified = null;
        if ($notify === 'activation') {
            $err = Activation::mail($a->fresh('package'), $in['email']);
            $err ? $warn[] = $err : $notified = 'activation';
        } elseif ($notify === 'password') {
            $err = self::mailWelcome($a->fresh('package'), $in['email'], $password);
            $err ? $warn[] = $err : $notified = 'password';
        }

        return ['account' => $a->fresh('package'), 'password' => $password, 'notified' => $notified, 'warnings' => $warn];
    }

    /** Müşteriye gösterilecek bağlantı bilgileri (satıcının "hesabınız hazır" sayfası için); parola içermez */
    public static function connection(Account $a): array
    {
        $c = ['customer_panel' => Panel::userPublicUrl('/giris'),
            'sftp' => ['host' => Panel::publicHost(), 'port' => Panel::sftpPort(), 'username' => $a->username, 'directory' => 'public_html'],
            'nameservers' => \App\Livewire\Dashboard::nameservers()];
        if (Panel::mailInstalled() && Features::effective($a, 'mail')) {
            $h = 'mail.'.$a->domain;
            $c['mail'] = ['webmail' => 'https://'.$h.'/', 'imap' => ['host' => $h, 'port' => 993, 'security' => 'ssl'], 'pop3' => ['host' => $h, 'port' => 995, 'security' => 'ssl'],
                'smtp' => ['host' => $h, 'port' => 465, 'security' => 'ssl'], 'smtp_starttls' => ['host' => $h, 'port' => 587, 'security' => 'starttls']];
        }

        return $c;
    }

    /** hesap bilgilerini (parolayla) hoş geldin şablonuyla gönderir; hata olursa iletisini döner */
    public static function mailWelcome(Account $a, string $to, string $password): ?string
    {
        try {
            if (! Alerts::mailConfigured()) {
                return __('Panelde SMTP ayarlanmamış.');
            }
            Alerts::applyMailConfig();
            $r = \App\Support\Locale::using(\App\Support\Locale::default(), fn () => MailTemplates::render('customer_welcome', [
                'alan_adi' => $a->domain, 'kullanici' => $a->username, 'parola' => $password, 'sftp_sunucu' => Panel::publicHost(), 'sftp_port' => (string) \App\Support\Panel::sftpPort(),
                'panel_adresi' => Panel::userPublicUrl(), 'paket' => $a->package?->label() ?? '',
            ], Panel::userPublicUrl()));
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\NpMail($r));

            return null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('hesap bilgileri gönderilemedi: '.$e->getMessage());

            return __('Gönderilemedi: :e', ['e' => Str::limit($e->getMessage(), 160)]);
        }
    }
}
