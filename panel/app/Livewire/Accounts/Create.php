<?php

namespace App\Livewire\Accounts;

use App\Models\Account;
use App\Models\Package;
use App\Models\Setting;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Yeni hesap')]
class Create extends Component
{
    /** NoneCore validate paketiyle aynı (core/internal/validate) */
    public const RESERVED = ['root', 'admin', 'administrator', 'nonepanel', 'nonecore', 'nginx', 'apache', 'mysql', 'mariadb',
        'postfix', 'dovecot', 'named', 'pdns', 'ftp', 'mail', 'www', 'wwwdata', 'nobody', 'daemon', 'bin', 'sys', 'sync',
        'operator', 'games', 'sshd', 'chrony', 'polkitd', 'test', 'demo', 'backup', 'support'];

    public string $domain = '';
    public string $username = '';
    public bool $usernameEdited = false;
    public string $email = '';
    public ?int $packageId = null;
    public bool $custom = false;     // paket yerine hesaba özel sınırlar
    public array $lim = [];          // özel sınırlar (Package::LIMITS)
    public string $php = '';
    public string $password = '';
    public string $ip = '';          // boş = ana IP
    public array $ipChoices = [];    // adres → etiket

    // Kullanım süresi (karar #54)
    public string $cycle = 'none';       // none | monthly | yearly | custom
    public string $expiresAt = '';      // custom için Y-m-d
    public string $onExpire = 'suspend'; // warn | suspend
    public int $graceDays = 3;

    public array $phpVersions = [];      // seçili paketin izin verdiği kurulu sürümler
    public array $phpInstalled = [];
    public ?string $phpError = null;

    /** Oluşturulan hesap: bilgiler bir kez gösterilir */
    public ?array $created = null;

    /** hesap bilgilerinin e-postayla gönderileceği adres (oluşturulduktan sonra) */
    public string $sendTo = '';

    /** hesap açılınca bilgiler e-posta adresine gönderilsin (e-posta ayarlıysa varsayılan açık) */
    public bool $welcome = true;

    public function mount(NoneCore $core): void
    {
        $this->packageId = Package::shared()->where('is_default', true)->value('id') ?? Package::shared()->value('id');
        $base = $this->packageId ? Package::find($this->packageId) : null;
        $this->lim = $base ? $base->limits() : ['disk_mb' => 2048, 'inodes' => 150000, 'cpu_percent' => 100, 'memory_mb' => 1024, 'tasks' => 128, 'io_weight' => 100, 'fpm_children' => 10];
        $this->password = Index::newPassword();
        try {
            $list = $core->call('php.list');
            $this->phpInstalled = collect($list['versions'] ?? [])->where('usable', true)->pluck('version')
                ->sort(fn ($a, $b) => version_compare($b, $a))->values()->all();
        } catch (NoneCoreException $e) {
            $this->phpError = $e->getMessage();
        }
        $this->syncPhp();
        try {
            foreach ($core->call('ip.list')['ips'] ?? [] as $x) {
                if (! $x['managed'] || $x['main'] || ! $x['present'] || ($x['type'] === 'dedicated' && $x['accounts'])) {
                    continue;
                }
                $this->ipChoices[$x['address']] = $x['address'].' · '.($x['type'] === 'dedicated' ? __('özel') : __('paylaşımlı')).(! empty($x['note']) ? ' · '.$x['note'] : '');
            }
        } catch (NoneCoreException) {
        }
    }

    public function updatedDomain(): void
    {
        $this->domain = mb_strtolower(trim(preg_replace('#^(https?://)?(www\.)?#i', '', $this->domain)), 'UTF-8');
        $this->domain = rtrim(explode('/', $this->domain)[0], '.');
        if (! $this->usernameEdited) {
            $this->username = self::suggestUsername($this->domain);
        }
    }

    public function updatedPackageId(): void
    {
        $this->custom = false;
        if ($p = Package::find($this->packageId)) {
            $this->lim = $p->limits(); // "Özel"e geçilirse seçilen paketin değerlerinden başlasın
        }
        $this->syncPhp();
    }

    public function useCustom(): void
    {
        $this->custom = true;
        $this->syncPhp();
    }

    /** PHP seçeneklerini pakete göre süz; varsayılan sürümü (PHP → Sürümler) seç */
    private function syncPhp(): void
    {
        $pkg = $this->custom ? null : ($this->packageId ? Package::find($this->packageId) : null);
        $this->phpVersions = $pkg ? $pkg->allowedPhp($this->phpInstalled) : $this->phpInstalled;
        if (! in_array($this->php, $this->phpVersions, true)) {
            $def = Setting::get('php.default');
            $this->php = in_array($def, $this->phpVersions, true) ? $def : ($this->phpVersions[0] ?? '');
        }
    }

    public function updatedUsername(): void
    {
        $this->usernameEdited = $this->username !== '';
        $this->username = mb_strtolower(trim($this->username));
    }

    public function regeneratePassword(): void
    {
        $this->password = Index::newPassword();
    }

    /** alan-adi.com.tr → alanadi; başka hesap kullanıyorsa sonuna sayı */
    public static function suggestUsername(string $domain): string
    {
        $base = preg_replace('/[^a-z0-9]/', '', strtr(explode('.', $domain)[0] ?? '', ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u']));
        $base = ltrim($base, '0123456789');
        if (strlen($base) < 3) {
            return '';
        }
        $base = substr($base, 0, 12);
        $name = $base;
        for ($i = 2; in_array($name, self::RESERVED, true) || Account::where('username', $name)->exists() || posix_getpwnam($name); $i++) {
            $name = $base.$i;
        }

        return $name;
    }

    protected function rules(): array
    {
        return [
            'domain' => ['required', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$/', Rule::unique('accounts', 'domain')],
            'username' => ['required', 'regex:/^[a-z][a-z0-9]{2,15}$/', Rule::notIn(self::RESERVED), 'not_regex:/^systemd/', Rule::unique('accounts', 'username')],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'packageId' => [Rule::requiredIf(! $this->custom), 'nullable', Rule::exists('packages', 'id')->whereNull('custom_for')],
            'lim.disk_mb' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('disk_mb')],
            'lim.inodes' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('inodes')],
            'lim.cpu_percent' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('cpu_percent')],
            'lim.memory_mb' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('memory_mb')],
            'lim.tasks' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('tasks')],
            'lim.io_weight' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('io_weight')],
            'lim.fpm_children' => ['exclude_unless:custom,true', ...\App\Support\LimitHelp::rule('fpm_children')],
            'php' => ['required', Rule::in($this->phpVersions)],
            'password' => \App\Support\PasswordPolicy::rules('customer', [$this->username, $this->domain, $this->email]), // #105
            'cycle' => ['required', 'in:none,monthly,yearly,custom'],
            'expiresAt' => ['exclude_unless:cycle,custom', 'required', 'date_format:Y-m-d', 'after:today'],
            'onExpire' => ['required', 'in:warn,suspend'],
            'graceDays' => ['integer', 'between:0,60'],
        ];
    }

    protected function messages(): array
    {
        return [
            'domain.regex' => __('Geçerli bir alan adı yaz (ör. ornek.com). Türkçe karakterli alan adları için punycode (xn--) kullan.'),
            'domain.unique' => __('Bu alan adı başka bir hesapta kullanılıyor.'),
            'username.regex' => __('3–16 karakter; küçük harfle başlar, yalnızca a–z ve 0–9.'),
            'username.not_in' => __('Bu kullanıcı adı sistem için ayrılmış.'),
            'username.not_regex' => __('Bu kullanıcı adı sistem için ayrılmış.'),
            'username.unique' => __('Bu kullanıcı adı kullanılıyor.'),
            'password.not_regex' => __('Parola iki nokta (:) ve satır sonu içeremez.'),
            'php.in' => __('Bu PHP sürümü sunucuda kurulu değil.'),
        ];
    }

    protected function validationAttributes(): array
    {
        return ['domain' => __('alan adı'), 'username' => __('kullanıcı adı'), 'email' => __('e-posta'), 'packageId' => __('paket'), 'php' => __('PHP sürümü'), 'password' => 'parola',
            'expiresAt' => __('bitiş tarihi'), 'graceDays' => __('tolerans süresi'),
            'lim.disk_mb' => __('disk'), 'lim.inodes' => __('dosya sayısı'), 'lim.cpu_percent' => 'CPU', 'lim.memory_mb' => 'RAM',
            'lim.tasks' => __('işlem sınırı'), 'lim.io_weight' => __('disk önceliği'), 'lim.fpm_children' => __('PHP işçisi')];
    }

    public function save(NoneCore $core): void
    {
        $this->validate();
        if (posix_getpwnam($this->username)) {
            $this->addError('username', __('Bu ad sunucuda bir sistem kullanıcısı olarak zaten var.'));

            return;
        }
        if ($this->custom) {
            // hesaba özel paket: özellikler (e-posta sınırları, SFTP…) varsayılan paketten kopyalanır,
            // sonradan Paketler sayfasından düzenlenebilir
            $base = Package::shared()->where('is_default', true)->first() ?? Package::shared()->first();
            Package::where('custom_for', $this->username)->whereDoesntHave('accounts')->delete(); // yarım kalmış önceki deneme
            $package = Package::create(array_merge(array_map('intval', $this->lim), [
                'name' => 'custom:'.$this->username, 'custom_for' => $this->username, 'is_default' => false,
                'features' => $base?->features, 'php_versions' => null,
            ]));
        } else {
            $package = Package::findOrFail($this->packageId);
        }

        try {
            $res = $core->call('account.create', [
                'username' => $this->username,
                'domain' => $this->domain,
                'php' => $this->php,
                'password' => $this->password,
                'limits' => $package->limits(),
            ], timeout: 180);
            \App\Support\AutoSsl::ensureEmail($core); // otomatik SSL için ACME adresi
        } catch (NoneCoreException $e) {
            if ($package->isCustom()) {
                $package->delete();
            }
            $field = str_contains($e->getMessage(), __('alan adı')) ? 'domain' : (in_array($e->errorCode, ['conflict'], true) ? 'username' : 'form');
            $this->addError($field, $e->getMessage());

            return;
        }

        Account::create([
            'username' => $res['username'], 'domain' => $res['domain'], 'package_id' => $package->id,
            'email' => $this->email ?: null, 'php' => $res['php'], 'uid' => $res['uid'],
            'status' => $res['status'], 'created_by' => auth()->id(),
            'billing_cycle' => $this->cycle, 'starts_at' => now()->toDateString(), 'expires_at' => $this->computedExpiry(),
            'on_expire' => $this->onExpire, 'grace_days' => $this->graceDays,
        ])->forceFill(['panel_password' => \Illuminate\Support\Facades\Hash::make($this->password)])->save(); // müşteri paneli (karar #89)

        if ($this->ip !== '' && isset($this->ipChoices[$this->ip])) {
            try {
                $core->call('ip.assign', ['username' => $res['username'], 'address' => $this->ip], timeout: 60);
            } catch (NoneCoreException $e) {
                $this->dispatch('toast', type: 'error', message: __('Hesap açıldı ama IP atanamadı (ana IP\'de kaldı): ').$e->getMessage());
            }
        }

        // paketin uygulanan özellikleri (ör. SFTP kapalı, dış veritabanı açık)
        try {
            \App\Services\Features::apply($core, Account::with('package')->where('username', $res['username'])->first());
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: __('Hesap açıldı ama paket özellikleri uygulanamadı: ').$e->getMessage());
        }

        $this->created = [
            'username' => $res['username'],
            'domain' => $res['domain'],
            'password' => $this->password,
            'host' => \App\Support\Panel::publicHost(),
            'package' => $package->label(),
            'php' => $res['php'],
            'email' => $this->email,
        ];
        $this->sendTo = $this->email;
        if ($this->welcome && $this->email !== '' && \App\Services\Alerts::mailConfigured()) {
            if ($err = $this->mailInfo($this->email)) {
                $this->addError('sendTo', $err);
            } else {
                $this->created['mailed'] = $this->email;
            }
        }
        $this->dispatch('toast', type: 'ok', message: __(':domain hazır.', ['domain' => $res['domain']]));
    }

    /** Hesap bilgilerinin düz metni (indirme ve e-posta için) */
    private function infoText(): string
    {
        $c = $this->created;

        return implode("\n", [
            __(':d barındırma hesabı', ['d' => $c['domain']]),
            str_repeat('=', 40),
            __('Paket').': '.$c['package'].' · PHP '.$c['php'],
            __('Müşteri paneli').': '.\App\Support\Panel::userPublicUrl(),
            __('Kullanıcı').': '.$c['username'],
            __('Parola').': '.$c['password'],
            __('SFTP sunucusu').': '.$c['host'],
            'Port: 22',
            '',
            __('Dosyaları public_html klasörüne yükle. İlk girişten sonra parolayı panelden değiştir ve bu dosyayı güvenli bir yerde sakla ya da sil.'),
            '',
            __('Oluşturulma').': '.now()->translatedFormat('j F Y H:i'),
        ])."\n";
    }

    public function downloadInfo()
    {
        abort_unless($this->created, 404);
        $text = $this->infoText();

        return response()->streamDownload(function () use ($text) {
            echo $text;
        }, $this->created['username'].'-hesap-bilgileri.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sendInfo(): void
    {
        abort_unless($this->created, 404);
        $this->validate(['sendTo' => ['required', 'email:rfc', 'max:190']], [], ['sendTo' => __('e-posta')]);
        if (! \App\Services\Alerts::mailConfigured()) {
            $this->addError('sendTo', __('E-posta gönderimi ayarlı değil: Bildirimler → E-posta ayarları.'));

            return;
        }
        if ($err = $this->mailInfo($this->sendTo)) {
            $this->addError('sendTo', $err);

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('Hesap bilgileri :to adresine gönderildi.', ['to' => $this->sendTo]));
    }

    /** Hesap bilgilerini e-postayla gönderir; hata olursa iletisini döner */
    private function mailInfo(string $to): ?string
    {
        $c = $this->created;
        try {
            \App\Services\Alerts::applyMailConfig();
            $r = \App\Support\Locale::using(\App\Support\Locale::default(), fn () => \App\Services\MailTemplates::render('customer_welcome', [
                'alan_adi' => $c['domain'], 'kullanici' => $c['username'], 'parola' => $c['password'], 'sftp_sunucu' => $c['host'], 'sftp_port' => (string) \App\Support\Panel::sftpPort(),
                'panel_adresi' => \App\Support\Panel::userPublicUrl(), 'paket' => $c['package'],
            ], \App\Support\Panel::userPublicUrl()));
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\NpMail($r));

            return null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('hesap bilgileri gönderilemedi: '.$e->getMessage());

            return __('Gönderilemedi: :e', ['e' => \Illuminate\Support\Str::limit($e->getMessage(), 160)]);
        }
    }

    public function computedExpiry(): ?string
    {
        return match ($this->cycle) {
            'monthly' => now()->addMonthNoOverflow()->toDateString(),
            'yearly' => now()->addYearNoOverflow()->toDateString(),
            'custom' => $this->expiresAt ?: null,
            default => null,
        };
    }

    public function another(): void
    {
        if (str_contains($this->ipChoices[$this->ip] ?? '', __('· özel'))) {
            unset($this->ipChoices[$this->ip]); // özel IP artık dolu
        }
        $this->reset('domain', 'username', 'usernameEdited', 'email', 'created', 'ip', 'sendTo');
        if ($this->custom) {
            $this->packageId = Package::shared()->where('is_default', true)->value('id') ?? Package::shared()->value('id');
            $this->custom = false;
            $this->syncPhp();
        }
        $this->password = Index::newPassword();
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.accounts.create', [
            'packages' => Package::shared()->orderBy('disk_mb')->get(),
            'selected' => $this->custom ? null : ($this->packageId ? Package::find($this->packageId) : null),
            'mailReady' => \App\Services\Alerts::mailConfigured(),
        ]);
    }
}
