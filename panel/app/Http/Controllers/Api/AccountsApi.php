<?php

namespace App\Http\Controllers\Api;

use App\Livewire\Accounts\Create;
use App\Livewire\Accounts\Index;
use App\Models\Account;
use App\Models\Package;
use App\Models\Setting;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\Panel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * REST API v1 (karar #100): faturalama/otomasyon sistemleri (WHMCS, kendi betiklerin) için hesap yönetimi.
 * Yanıt: {"ok": true, "data": …} ya da {"ok": false, "error": {"code", "message", "fields"?}}.
 */
class AccountsApi
{
    private function ok(mixed $data, int $status = 200)
    {
        return response()->json(['ok' => true, 'data' => $data], $status);
    }

    private function fail(string $code, string $message, int $status = 422, array $fields = [])
    {
        return response()->json(['ok' => false, 'error' => array_filter(['code' => $code, 'message' => $message, 'fields' => $fields ?: null])], $status);
    }

    private function core(NoneCoreException $e)
    {
        $st = match ($e->errorCode) { 'not_found' => 404, 'conflict' => 409, 'forbidden' => 403, 'busy' => 409, default => 422 };

        return $this->fail($e->errorCode, $e->getMessage(), $st);
    }

    private function view(Account $a, array $core = []): array
    {
        return [
            'username' => $a->username, 'domain' => $a->domain, 'status' => $a->status, 'suspend_reason' => $a->suspend_reason,
            'package' => $a->package ? ['id' => $a->package->id, 'name' => $a->package->name] : null,
            'php' => $a->php, 'email' => $a->email, 'created_at' => $a->created_at?->toIso8601String(),
            'expires_at' => $a->expires_at?->toDateString(), 'two_factor' => $a->hasTwoFactor(),
        ] + ($core ? ['usage' => array_intersect_key($core, array_flip(['disk_mb', 'disk_used_mb', 'memory_mb', 'tasks', 'ip', 'domains']))] : []);
    }

    private function find(string $u): ?Account
    {
        return preg_match('/^[a-z][a-z0-9]{1,31}$/', $u) ? Account::with('package')->where('username', $u)->first() : null;
    }

    public function index(Request $r)
    {
        $q = Account::with('package')->orderBy('username');
        if ($s = $r->query('status')) {
            $q->where('status', $s);
        }
        if ($d = $r->query('domain')) {
            $q->where('domain', strtolower((string) $d));
        }

        return $this->ok($q->get()->map(fn ($a) => $this->view($a))->values());
    }

    public function show(NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $row = [];
        try {
            $row = collect($core->call('account.list', timeout: 30)['accounts'] ?? [])->firstWhere('username', $a->username) ?? [];
        } catch (NoneCoreException) {
        }

        return $this->ok($this->view($a, $row));
    }

    public function store(Request $r, NoneCore $core)
    {
        $in = $r->all();
        $in['domain'] = rtrim(strtolower(trim(preg_replace('#^(https?://)?(www\.)?#i', '', (string) ($in['domain'] ?? '')))), '/.');
        $v = Validator::make($in, [
            'domain' => ['required', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$/', 'unique:accounts,domain'],
            'username' => ['nullable', 'regex:/^[a-z][a-z0-9]{2,15}$/', 'not_in:'.implode(',', Create::RESERVED), 'unique:accounts,username'],
            'package' => ['required'],
            'php' => ['nullable', 'regex:/^\d\.\d$/'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'password' => \App\Support\PasswordPolicy::rules('customer', [(string) $r->input('username'), (string) $r->input('domain'), (string) $r->input('email')], false),
            'notify' => ['nullable', 'in:none,activation,password'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'billing_cycle' => ['nullable', 'in:none,monthly,yearly,custom'],
        ]);
        $cycle = $in['billing_cycle'] ?? (! empty($in['expires_at']) ? 'custom' : 'none');
        $expires = $in['expires_at'] ?? match ($cycle) { 'monthly' => now()->addMonthNoOverflow()->toDateString(), 'yearly' => now()->addYearNoOverflow()->toDateString(), default => null };
        if ($cycle === 'custom' && ! $expires) {
            return $this->fail('invalid_params', __('billing_cycle custom için expires_at gerekli.'));
        }
        $notify = $in['notify'] ?? 'none';
        if ($notify !== 'none' && empty($in['email'])) {
            return $this->fail('invalid_params', __('notify için email gerekli.'), 422, ['email' => [__('notify için email gerekli.')]]);
        }
        if ($v->fails()) {
            return $this->fail('invalid_params', $v->errors()->first(), 422, $v->errors()->toArray());
        }
        $pkg = Package::shared()->where(fn ($q) => $q->where('id', $in['package'])->orWhere('name', $in['package']))->first();
        if (! $pkg) {
            return $this->fail('invalid_params', __('Paket bulunamadı.'), 422, ['package' => [__('Paket bulunamadı.')]]);
        }
        $username = $in['username'] ?? Create::suggestUsername($in['domain']);
        if ($username === '' || posix_getpwnam($username)) {
            return $this->fail('invalid_params', __('Alan adından kullanıcı adı üretilemedi; username gönder.'), 422);
        }
        try {
            $installed = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')->all();
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
        $allowed = $pkg->allowedPhp($installed);
        $php = $in['php'] ?? (in_array(Setting::get('php.default'), $allowed, true) ? Setting::get('php.default') : ($allowed[0] ?? null));
        if (! $php || ! in_array($php, $allowed, true)) {
            return $this->fail('invalid_params', __('Bu paket için PHP :v kullanılamaz.', ['v' => $php ?? '?']), 422);
        }
        $password = $in['password'] ?? Index::newPassword();
        try {
            $res = $core->call('account.create', ['username' => $username, 'domain' => $in['domain'], 'php' => $php,
                'password' => $password, 'limits' => $pkg->limits()], timeout: 180);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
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
            $err = \App\Services\Activation::mail($a->fresh('package'), $in['email']);
            $err ? $warn[] = $err : $notified = 'activation';
        } elseif ($notify === 'password') {
            $err = self::mailWelcome($a->fresh('package'), $in['email'], $password);
            $err ? $warn[] = $err : $notified = 'password';
        }
        $out = $this->view($a->fresh('package')) + ['customer_panel' => Panel::userUrl('/giris'), 'notified' => $notified, 'warnings' => $warn];
        // parola yalnızca çağıran gönderdiyse ya da etkinleştirme e-postası gitmediyse döner (otomasyonda gereksiz yere saklanmasın)
        if ($notified !== 'activation') {
            $out['password'] = $password;
        }

        return $this->ok($out, 201);
    }

    /** hesap bilgilerini (parolayla) hoş geldin şablonuyla gönderir; hata olursa iletisini döner */
    private static function mailWelcome(Account $a, string $to, string $password): ?string
    {
        try {
            if (! \App\Services\Alerts::mailConfigured()) {
                return __('Panelde SMTP ayarlanmamış.');
            }
            \App\Services\Alerts::applyMailConfig();
            $r = \App\Support\Locale::using(\App\Support\Locale::default(), fn () => \App\Services\MailTemplates::render('customer_welcome', [
                'alan_adi' => $a->domain, 'kullanici' => $a->username, 'parola' => $password, 'sftp_sunucu' => Panel::publicHost(), 'sftp_port' => '22',
                'panel_adresi' => Panel::userPublicUrl(), 'paket' => $a->package?->label() ?? '',
            ], Panel::userPublicUrl()));
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\NpMail($r));

            return null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('hesap bilgileri gönderilemedi: '.$e->getMessage());

            return __('Gönderilemedi: :e', ['e' => Str::limit($e->getMessage(), 160)]);
        }
    }

    /**
     * süre uzatma (ödeme sonrası yenileme): expires_at verilirse o tarihe, yoksa hesabın dönemine göre
     * (aylık/yıllık) bugünden ya da mevcut bitişten (hangisi ileriyse) uzatır. Süre dolduğu için askıya
     * alınmış hesap askıdan çıkarılır; yönetici başka bir nedenle askıya aldıysa dokunulmaz.
     */
    public function renew(Request $r, NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $v = Validator::make($r->all(), ['expires_at' => ['nullable', 'date_format:Y-m-d', 'after:today'], 'period' => ['nullable', 'in:monthly,yearly']]);
        if ($v->fails()) {
            return $this->fail('invalid_params', $v->errors()->first(), 422, $v->errors()->toArray());
        }
        $period = $r->input('period') ?: (in_array($a->billing_cycle, ['monthly', 'yearly'], true) ? $a->billing_cycle : null);
        if (! $r->input('expires_at') && ! $period) {
            return $this->fail('invalid_params', __('Hesabın dönemi yok; expires_at ya da period (monthly | yearly) gönder.'));
        }
        $from = $a->expires_at && $a->expires_at->isFuture() ? $a->expires_at->copy() : now();
        $new = $r->input('expires_at') ?: ($period === 'yearly' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow())->toDateString();
        $a->update(['expires_at' => $new, 'billing_cycle' => $period ?: ($a->billing_cycle === 'none' ? 'custom' : $a->billing_cycle)]);
        $unsuspended = false;
        if ($a->status === 'suspended' && $a->expired_suspended) {
            try {
                $core->call('account.unsuspend', ['username' => $a->username], timeout: 120);
                $a->update(['status' => 'active', 'suspend_reason' => null, 'expired_suspended' => false]);
                $unsuspended = true;
            } catch (NoneCoreException $e) {
                return $this->core($e);
            }
        }

        return $this->ok($this->view($a->fresh('package')) + ['unsuspended' => $unsuspended]);
    }

    /** yeni etkinleştirme (parola belirleme) bağlantısı gönderir; öncekini geçersiz kılar */
    public function activation(Request $r, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $to = (string) ($r->input('email') ?: $a->email);
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('invalid_params', $r->filled('email') ? __('Geçersiz e-posta adresi.') : __('Hesapta e-posta yok; email gönder.'));
        }
        if ($err = \App\Services\Activation::mail($a, $to)) {
            return $this->fail('mail_failed', $err, 502);
        }

        return $this->ok(['username' => $a->username, 'sent_to' => $to, 'expires_in_hours' => \App\Services\Activation::HOURS]);
    }

    public function suspend(Request $r, NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $reason = mb_substr(trim((string) $r->input('reason', '')), 0, 200);
        try {
            $core->call('account.suspend', ['username' => $a->username, 'reason' => $reason], timeout: 120);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
        $a->update(['status' => 'suspended', 'suspend_reason' => $reason ?: null]);

        return $this->ok($this->view($a->fresh('package')));
    }

    public function unsuspend(NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        try {
            $core->call('account.unsuspend', ['username' => $a->username], timeout: 120);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
        $a->update(['status' => 'active', 'suspend_reason' => null, 'expired_suspended' => false]);

        return $this->ok($this->view($a->fresh('package')));
    }

    public function password(Request $r, NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $v = Validator::make($r->all(), ['password' => \App\Support\PasswordPolicy::rules('customer', [$a->username, $a->domain, (string) $a->email], false)]);
        if ($v->fails()) {
            return $this->fail('invalid_params', $v->errors()->first(), 422, $v->errors()->toArray());
        }
        $password = $r->input('password') ?: Index::newPassword();
        try {
            $core->call('account.password', ['username' => $a->username, 'password' => $password], timeout: 60);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
        $a->forceFill(['panel_password' => Hash::make($password)])->save();

        return $this->ok(['username' => $a->username, 'password' => $password]);
    }

    public function package(Request $r, NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        $pkg = Package::shared()->where(fn ($q) => $q->where('id', $r->input('package'))->orWhere('name', (string) $r->input('package')))->first();
        if (! $pkg) {
            return $this->fail('invalid_params', __('Paket bulunamadı.'), 422);
        }
        try {
            $core->call('account.update', ['username' => $a->username, 'limits' => $pkg->limits()], timeout: 120);
            $a->update(['package_id' => $pkg->id]);
            Features::apply($core, $a->fresh('package'));
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }

        return $this->ok($this->view($a->fresh('package')));
    }

    public function destroy(Request $r, NoneCore $core, string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        if ($r->input('confirm') !== $a->username) {
            return $this->fail('invalid_params', __('Silmek için "confirm" alanına kullanıcı adını aynen gönder.'), 422);
        }
        try {
            $res = $core->call('account.delete', ['username' => $a->username, 'confirm' => $a->username], timeout: 180);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }
        $a->delete();
        Package::where('custom_for', $a->username)->whereDoesntHave('accounts')->delete();

        return $this->ok(['username' => $username, 'deleted' => true, 'warnings' => $res['warnings'] ?? []]);
    }

    /** müşteri paneline tek kullanımlık giriş adresi (60 sn) */
    public function login(string $username)
    {
        $a = $this->find($username);
        if (! $a) {
            return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
        }
        if ($a->status !== 'active') {
            return $this->fail('forbidden', __('Hesap askıda.'), 403);
        }
        $token = Str::random(64);
        Cache::put('np-imp:'.hash('sha256', $token), ['account' => $a->id, 'by' => null, 'api' => request()->attributes->get('np_api')?->id], 60);

        return $this->ok(['url' => Panel::userUrl('/_np/gir/'.$token), 'expires_in' => 60]);
    }

    public function packages()
    {
        return $this->ok(Package::shared()->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'label' => $p->label(), 'limits' => $p->limits()])->values());
    }

    public function server(NoneCore $core)
    {
        try {
            $i = $core->call('system.info', timeout: 30);
        } catch (NoneCoreException $e) {
            return $this->core($e);
        }

        return $this->ok(['hostname' => $i['hostname'] ?? gethostname(), 'nonecore_version' => $i['nonecore_version'] ?? null, 'os' => $i['os'] ?? null,
            'uptime_seconds' => $i['uptime_seconds'] ?? null, 'resources' => $i['resources'] ?? null, 'usage' => $i['usage'] ?? null,
            'accounts' => Account::count(), 'suspended' => Account::where('status', 'suspended')->count()]);
    }
}
