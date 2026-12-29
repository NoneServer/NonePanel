<?php

namespace App\Http\Controllers;

use App\Ai\Assistant as Engine;
use App\Ai\Tools;
use App\Models\Account;
use App\Models\AiConversation;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Services\CustomerCore;
use App\Services\CustomerTokens;
use App\Services\MenuOrder;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Services\Support as Desk;
use App\Support\Locale;
use App\Support\Panel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Aracı (karar #158): müşteri paneli sürecinin yönetici tarafına tek kapısı. Yalnızca 127.0.0.1:7445'te, yönetici
 * havuzunda çalışır. Kimlik: X-NP-Token (ön kapının ürettiği müşteri belirteci). Hesap HER ZAMAN belirteçten gelir;
 * müşteri sürecinin gönderdiği hesap/kimlik bilgisi yok sayılır. NoneCore işlemleri CustomerCore'dan geçer (izin listesi,
 * paket özellikleri, hesap adı zorla). Müşteri süreci ele geçirilse bile buradan yönetici işlemi yapılamaz, başka hesaba
 * (belirteci olmadan) dokunulamaz, yönetici tabloları okunamaz.
 */
class BrokerController
{
    /** Müşteri sürecine verilen hesap alanları (parola özeti, 2FA sırları, yapay zekâ anahtarı yok) */
    public const ACCOUNT_FIELDS = ['id', 'username', 'domain', 'locale', 'package_id', 'email', 'php', 'uid', 'status', 'billing_cycle',
        'starts_at', 'expires_at', 'on_expire', 'grace_days', 'expired_suspended', 'features', 'suspend_reason', 'created_at', 'updated_at',
        'last_login_at', 'last_login_ip', 'two_factor_confirmed_at', 'delete_at'];

    private object $token;

    private Account $account;

    public function __invoke(Request $r, string $action): JsonResponse
    {
        abort_unless(Panel::isBroker(), 404);
        // istemci bilgisi yalnızca denetim kaydı içindir (müşteri süreci bildirir; kimlik kararı buna dayanmaz)
        $ip = filter_var((string) $r->header('X-NP-Client-IP'), FILTER_VALIDATE_IP) ?: '0.0.0.0';
        $r->server->set('REMOTE_ADDR', $ip);
        $r->headers->remove('X-Forwarded-For');
        $r->headers->set('User-Agent', mb_substr((string) $r->header('X-NP-Client-UA'), 0, 300));
        $loc = (string) $r->header('X-NP-Locale');
        if (array_key_exists($loc, Locale::SUPPORTED)) {
            app()->setLocale($loc);
        }
        if ($action === 'meta') {
            return $this->ok(['tz' => rescue(fn () => \Illuminate\Support\Facades\Cache::get('np.server_tz'), null, false), 'public_root' => Panel::publicRoot()]);
        }
        $t = CustomerTokens::resolve((string) $r->header('X-NP-Token'));
        if (! $t) {
            return $this->err('unauthenticated', __('Oturumun süresi doldu; yeniden giriş yap.'), status: 401);
        }
        $this->token = $t;
        $this->account = $t->account;
        app()->instance('np.ctoken', $t);
        Auth::guard('customer')->setUser($this->account);
        app()->singleton(NoneCore::class, fn () => new CustomerCore);
        app()->singleton(CustomerCore::class, fn ($app) => $app->make(NoneCore::class));
        // süresi dolduğu için askıdaki hesap ödeme yapıp açılabilsin (0.1.7)
        $payOk = in_array($action, ['billing.list', 'billing.renew'], true) && $this->account->expired_suspended && ! $this->account->delete_at;
        if ($this->account->status !== 'active' && ! $t->impersonator_id && ! $payOk && ! in_array($action, ['me', 'auth.logout'], true)) {
            return $this->err('suspended', __('Hesap askıda. Ayrıntı için hizmet sağlayıcınla görüş.'), status: 403);
        }
        $in = (array) $r->json()->all();
        $method = 'a'.str_replace(' ', '', ucwords(str_replace(['.', '_'], ' ', $action)));
        if (! method_exists($this, $method)) {
            return $this->err('not_found', 'bilinmeyen işlem', status: 404);
        }
        try {
            return $this->ok($this->{$method}($in));
        } catch (ValidationException $e) {
            return $this->err('validation', collect($e->errors())->flatten()->first() ?? __('Geçersiz değer.'), $e->errors(), 422);
        } catch (NoneCoreException $e) {
            return $this->err($e->errorCode, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->err('invalid_params', $e->getMessage(), status: 422);
        } catch (\Throwable $e) {
            Log::error('aracı: '.$action.': '.$e->getMessage(), ['account' => $this->account->username, 'at' => $e->getFile().':'.$e->getLine()]);

            return $this->err('failed', __('İşlem yapılamadı.'), status: 500);
        }
    }

    private function ok(array $result): JsonResponse
    {
        return response()->json(['ok' => true, 'result' => (object) $result]);
    }

    private function err(string $code, string $msg, array $fields = [], int $status = 400): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => ['code' => $code, 'message' => $msg, 'fields' => (object) $fields]], $status);
    }

    private function imp(): bool
    {
        return (bool) $this->token->impersonator_id;
    }

    // ------------------------------------------------------------------ faturalama (0.1.7)

    /** Hesabın siparişleri ve süre uzatma seçenekleri (tutarlar sunucuda hesaplanır) */
    private function aBillingList(array $in): array
    {
        $a = $this->account->loadMissing('package');
        $on = \App\Services\Billing::enabled();
        $opts = [];
        if ($on && $a->package?->for_sale) {
            foreach (['monthly', 'yearly'] as $per) {
                if (($price = \App\Services\Billing::price($a->package, $per)) !== null) {
                    $opts[$per] = \App\Services\Billing::quote($price);
                }
            }
        }
        $orders = \App\Models\Order::where('account_id', $a->id)->latest('id')->limit(30)->get()->map(fn ($o) => [
            'number' => $o->number, 'kind' => $o->kind, 'period' => $o->period, 'package' => $o->package_name, 'total' => $o->total, 'net' => $o->net, 'vat' => $o->vat,
            'currency' => $o->currency, 'status' => $o->status, 'method' => $o->method, 'created_at' => $o->created_at?->toIso8601String(), 'paid_at' => $o->paid_at?->toIso8601String(),
            'url' => \App\Services\Billing::orderUrl($o), 'receipt' => in_array($o->status, ['paid', 'completed'], true) ? \App\Support\Panel::userPublicUrl('/satin-al/siparis/'.$o->token.'/makbuz') : null,
        ])->all();

        return ['enabled' => $on && $opts && \App\Services\Billing::methods(), 'options' => $opts, 'orders' => $orders, 'package' => $a->package?->label(),
            'expires_at' => $a->expires_at?->toDateString(), 'vat_rate' => \App\Services\Billing::settings()['vat_rate'], 'currency' => \App\Services\Billing::settings()['currency']];
    }

    /** Süre uzatma siparişi → sipariş (ödeme) sayfası adresi */
    private function aBillingRenew(array $in): array
    {
        $per = ($in['period'] ?? '') === 'yearly' ? 'yearly' : 'monthly';
        $a = $this->account->loadMissing('package');
        if (! \App\Services\Billing::enabled() || ! $a->package || ! \App\Services\Billing::methods()) {
            throw new \InvalidArgumentException(__('Çevrimiçi ödeme şu anda kullanılamıyor.'));
        }
        $key = 'np-renew:'.$a->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw new \InvalidArgumentException(__('Çok fazla deneme; biraz sonra yeniden dene.'));
        }
        RateLimiter::hit($key, 600);
        // açık bir yenileme siparişi varsa onu kullan
        $o = \App\Models\Order::where('account_id', $a->id)->where('kind', 'renew')->where('period', $per)->where('status', 'pending')->where('created_at', '>', now()->subDay())->latest('id')->first();
        if (! $o) {
            $last = \App\Models\Order::where('account_id', $a->id)->whereNotNull('paid_at')->latest('id')->value('customer');
            $c = is_array($last) ? $last : (json_decode((string) $last, true) ?: []);
            $c = array_merge(['name' => $a->domain, 'email' => (string) $a->email, 'phone' => '', 'address' => '', 'city' => '', 'country' => 'Türkiye'], $c, ['email' => $a->email ?: ($c['email'] ?? '')]);
            if (($c['email'] ?? '') === '') {
                throw new \InvalidArgumentException(__('Hesapta e-posta adresi yok; hizmet sağlayıcınla görüş.'));
            }
            $o = \App\Services\Billing::createOrder('renew', $a->package, $per, $c, $a->domain, $a, (string) request()->ip(), 'panel');
            \App\Services\BillingMail::orderCreated($o);
        }

        return ['url' => \App\Services\Billing::orderUrl($o)];
    }

    // ------------------------------------------------------------------ hesap ve NoneCore

    private function aMe(array $in): array
    {
        $a = $this->account;

        return [
            'account' => array_intersect_key($a->getAttributes(), array_flip(self::ACCOUNT_FIELDS)),
            'package' => $a->package?->getAttributes(),
            'impersonator' => $this->token->impersonator_id,
            'support_unread' => SupportTicket::where('account_id', $a->id)->unreadByCustomer()->count(),
        ];
    }

    private function aCoreCall(array $in): array
    {
        $op = (string) ($in['op'] ?? '');
        // parola yalnızca security.password ile (mevcut parola sorulur); doğrudan değiştirilemez
        if (in_array($op, ['account.password'], true)) {
            throw new NoneCoreException('forbidden', __('Bu işlem müşteri panelinde yapılamaz.'));
        }
        $timeout = max(5, min(900, (int) ($in['timeout'] ?? 30)));
        NoneCore::$via = ($in['via'] ?? null) === 'AI' ? 'AI' : null;
        $params = is_array($in['params'] ?? null) ? $in['params'] : [];
        $r = app(CustomerCore::class)->call($op, $params, null, $timeout);
        // PHP sürümü panel kaydında da tutulur
        if ($op === 'account.update' && isset($params['php']) && is_string($params['php']) && preg_match('/^\d\.\d$/', $params['php'])) {
            $this->account->forceFill(['php' => $params['php']])->save();
        }

        return $r;
    }

    private function aCoreZones(array $in): array
    {
        return ['zones' => app(CustomerCore::class)->ownZones()];
    }

    private function aCoreExcluded(array $in): array
    {
        return ['excluded' => app(CustomerCore::class)->backupExcluded()];
    }

    private function aAuthLogout(array $in): array
    {
        CustomerTokens::revoke((string) request()->header('X-NP-Token'));

        return [];
    }

    // ------------------------------------------------------------------ tercihler

    private function aPrefsSet(array $in): array
    {
        $id = $this->account->id;
        $v = $in['value'] ?? null;
        switch ((string) ($in['key'] ?? '')) {
            case 'dash.layout':
                $ids = \App\Livewire\Customer\Dashboard::WIDGETS;
                $clean = fn ($a) => array_values(array_unique(array_filter((array) $a, fn ($x) => is_string($x) && in_array($x, $ids, true))));
                $v = (array) $v;
                Setting::put('dash.layout.c'.$id, ['order' => $clean($v['order'] ?? []), 'hidden' => $clean($v['hidden'] ?? []), 'collapsed' => $clean($v['collapsed'] ?? [])]);
                break;
            case 'dash.snooze':
                $all = [];
                foreach ((array) $v as $k => $ts) {
                    if (is_string($k) && preg_match('/^[a-z0-9:._\/-]{1,120}$/', $k) && is_int($ts) && $ts > time() && $ts < time() + 8 * 86400) {
                        $all[$k] = $ts;
                    }
                }
                Setting::put('dash.snooze.c'.$id, array_slice($all, 0, 200, true));
                break;
            case 'menu':
                MenuOrder::put('customer', $id, $v === null ? null : MenuOrder::clean(config('menu-user'), $v));
                break;
            default:
                throw new \InvalidArgumentException('bilinmeyen tercih');
        }

        return [];
    }

    // ------------------------------------------------------------------ parola, 2FA, oturumlar

    private function aSecurityState(array $in): array
    {
        $me = $this->account->fresh();
        $setup = $me->two_factor_secret && ! $me->two_factor_confirmed_at;

        return [
            'tfaOn' => $me->hasTwoFactor(),
            'tfaSetup' => (bool) $setup,
            'qr' => $setup ? $me->twoFactorQrSvg() : null,
            'secret' => $setup ? decrypt($me->two_factor_secret) : null,
            'left' => $me->hasTwoFactor() ? count($me->recoveryCodes()) : 0,
            'impersonating' => $this->imp(),
            'sessions' => CustomerTokens::active($me->id)->limit(20)->get()->map(fn ($s) => ['current' => $s->id === $this->token->id, 'ip' => $s->ip,
                'device' => \App\Support\UserAgent::describe((string) $s->user_agent), 'last' => \Illuminate\Support\Carbon::parse($s->last_used_at)->getTimestamp(),
                'admin' => (bool) $s->impersonator_id])->all(),
            'logins' => \Illuminate\Support\Facades\DB::table('login_events')->where(['panel' => 'user', 'user_id' => $me->id])->orderByDesc('id')->limit(10)->get()
                ->map(fn ($e) => ['at' => $e->created_at, 'ip' => $e->ip, 'device' => \App\Support\UserAgent::describe($e->user_agent), 'result' => $e->result, 'new' => (bool) $e->new_device])->all(),
        ];
    }

    private function aSecurityPassword(array $in): array
    {
        $me = $this->account;
        $imp = $this->imp();
        Validator::make($in, [
            'current' => $imp ? ['nullable'] : ['required', 'string'],
            'password' => array_merge(\App\Support\PasswordPolicy::rules('customer', [$me->username, $me->domain, (string) $me->email]), ['confirmed']),
        ], [
            'password.not_regex' => __('Parola iki nokta (:) ve satır sonu içeremez.'),
            'password.regex' => __('Parola en az bir harf ve bir rakam içermeli.'),
        ], ['current' => __('mevcut parola'), 'password' => __('yeni parola')])->validate();
        $key = 'u-pass:'.$me->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['current' => __('Çok fazla deneme. Bir dakika sonra yeniden dene.')]);
        }
        if (! $imp && (! $me->panel_password || ! Hash::check((string) $in['current'], $me->panel_password))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['current' => __('Mevcut parola hatalı.')]);
        }
        try {
            app(CustomerCore::class)->call('account.password', ['password' => (string) $in['password']], null, 60);
        } catch (NoneCoreException $e) {
            throw ValidationException::withMessages(['password' => $e->getMessage()]);
        }
        $me->forceFill(['panel_password' => Hash::make((string) $in['password'])])->save();
        // diğer oturumlar kapanır (yönetici girişleri hariç)
        CustomerTokens::revokeAccount($me->id, $this->token->id, true);

        return [];
    }

    private function aSessionsCloseOthers(array $in): array
    {
        return ['closed' => CustomerTokens::revokeAccount($this->account->id, $this->token->id, true)];
    }

    private function no2fa(): void
    {
        if ($this->imp()) {
            throw new NoneCoreException('forbidden', __('Yönetici olarak girildiğinde iki aşamalı doğrulama değiştirilemez; müşteri kendisi yapmalı.'));
        }
    }

    private function aTfaStart(array $in): array
    {
        $this->no2fa();
        $me = $this->account;
        if (! $me->hasTwoFactor()) {
            $secret = app(\Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider::class)->generateSecretKey();
            $me->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        }

        return [];
    }

    private function aTfaCancel(array $in): array
    {
        $me = $this->account;
        if (! $me->hasTwoFactor()) {
            $me->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null])->save();
        }

        return [];
    }

    private function codeLimit(string $what): void
    {
        $key = 'u-2fa-'.$what.':'.$this->account->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['code' => __('Çok fazla deneme. Bir dakika sonra yeniden dene.')]);
        }
        RateLimiter::hit($key, 60);
    }

    private function aTfaConfirm(array $in): array
    {
        $this->no2fa();
        $me = $this->account;
        if (! $me->two_factor_secret || $me->hasTwoFactor()) {
            return [];
        }
        $this->codeLimit('setup');
        $digits = preg_replace('/\D/', '', (string) ($in['code'] ?? ''));
        if (strlen($digits) !== 6 || ! $me->verifyTwoFactor($digits)) {
            throw ValidationException::withMessages(['code' => __('Kod doğrulanamadı. Telefonunun saatinin doğru olduğundan emin ol.')]);
        }
        $codes = Account::newRecoveryCodes();
        $me->forceFill(['two_factor_recovery_codes' => encrypt(json_encode($codes)), 'two_factor_confirmed_at' => now()])->save();

        return ['codes' => $codes];
    }

    private function aTfaDisable(array $in): array
    {
        $this->no2fa();
        $me = $this->account;
        if (! $me->hasTwoFactor()) {
            return [];
        }
        $this->codeLimit('off');
        if (! $me->verifyTwoFactor((string) ($in['code'] ?? ''))) {
            throw ValidationException::withMessages(['code' => __('Kod geçersiz.')]);
        }
        $me->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        return [];
    }

    private function aTfaRegen(array $in): array
    {
        $this->no2fa();
        $me = $this->account;
        if (! $me->hasTwoFactor()) {
            return [];
        }
        $this->codeLimit('regen');
        if (! $me->verifyTwoFactor((string) ($in['code'] ?? ''))) {
            throw ValidationException::withMessages(['code' => __('Kod geçersiz.')]);
        }
        $codes = Account::newRecoveryCodes();
        $me->forceFill(['two_factor_recovery_codes' => encrypt(json_encode($codes))])->save();

        return ['codes' => $codes];
    }

    // ------------------------------------------------------------------ destek talepleri

    private function ticket(int $id): SupportTicket
    {
        $t = SupportTicket::where('account_id', $this->account->id)->find($id);
        if (! $t) {
            throw new NoneCoreException('not_found', __('Talep bulunamadı.'));
        }

        return $t;
    }

    private function aSupportList(array $in): array
    {
        $q = SupportTicket::where('account_id', $this->account->id);
        $f = (string) ($in['filter'] ?? 'active');
        $list = (clone $q)->when($f === 'active', fn ($x) => $x->where('status', '!=', 'closed'))
            ->when($f === 'closed', fn ($x) => $x->where('status', 'closed'))
            ->orderByRaw("status = 'closed'")->orderByDesc('last_reply_at')->limit(100)->get();

        return ['list' => $list->map->getAttributes()->all(),
            'counts' => ['active' => (clone $q)->where('status', '!=', 'closed')->count(), 'closed' => (clone $q)->where('status', 'closed')->count()]];
    }

    private function aSupportGet(array $in): array
    {
        $t = $this->ticket((int) ($in['id'] ?? 0));
        if (! empty($in['seen']) && $t->isUnreadByCustomer()) {
            SupportTicket::whereKey($t->id)->toBase()->update(['customer_seen_at' => now()]);
            $t->customer_seen_at = now();
        }

        return ['ticket' => $t->getAttributes(), 'messages' => $t->publicMessages()->get()->map->getAttributes()->all()];
    }

    /** Aracıya base64 gelen ekler → geçici UploadedFile (Desk::storeFiles türü ve boyutu yeniden denetler) */
    private function files(array $raw): array
    {
        $out = [];
        foreach (array_slice($raw, 0, Desk::MAX_FILES) as $f) {
            $data = base64_decode((string) ($f['data'] ?? ''), true);
            $name = (string) ($f['name'] ?? '');
            if ($data === false || $name === '' || strlen($data) > Desk::MAX_KB * 1024) {
                throw new \InvalidArgumentException(__('Ek kabul edilmedi.'));
            }
            $tmp = tempnam(sys_get_temp_dir(), 'npsup');
            file_put_contents($tmp, $data);
            $out[] = new UploadedFile($tmp, mb_substr(basename($name), 0, 150), null, null, true);
        }

        return $out;
    }

    private function aSupportCreate(array $in): array
    {
        $me = $this->account;
        Validator::make($in, [
            'subject' => ['required', 'string', 'min:4', 'max:150'],
            'category' => ['required', 'in:'.implode(',', array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', 'in:'.implode(',', array_keys(SupportTicket::PRIORITIES))],
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^[a-z0-9.-]*$/'],
            'body' => ['required', 'string', 'min:10', 'max:10000'],
        ], [], ['subject' => __('konu'), 'body' => __('mesaj')])->validate();
        if (($d = (string) ($in['domain'] ?? '')) !== '') {
            $own = collect(app(CustomerCore::class)->call('domain.list', [], null, 30)['accounts'] ?? [])->flatMap(fn ($x) => $x['domains'] ?? [])->pluck('name')->all();
            if (! in_array($d, $own, true)) {
                throw ValidationException::withMessages(['domain' => __('Bu alan adı hesabına ait değil.')]);
            }
        }
        $key = 'support-new:'.$me->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['subject' => __('Çok fazla yeni talep: bir saat içinde en fazla 5. Var olan talebine yazabilirsin.')]);
        }
        $t = Desk::open($me, ['subject' => trim((string) $in['subject']), 'category' => $in['category'], 'priority' => $in['priority'],
            'domain' => (string) ($in['domain'] ?? ''), 'body' => trim((string) $in['body'])], $this->files((array) ($in['files'] ?? [])));
        RateLimiter::hit($key, 3600);

        return ['id' => $t->id, 'number' => $t->number()];
    }

    private function aSupportReply(array $in): array
    {
        $t = $this->ticket((int) ($in['id'] ?? 0));
        Validator::make($in, ['body' => ['required', 'string', 'min:2', 'max:10000']], [], ['body' => __('mesaj')])->validate();
        $key = 'support-reply:'.$this->account->id;
        if (RateLimiter::tooManyAttempts($key, 20)) {
            throw ValidationException::withMessages(['reply' => __('Çok hızlı; birkaç dakika sonra tekrar dene.')]);
        }
        $was = $t->status === 'closed';
        Desk::reply($t, 'customer', $this->account->id, $this->account->username, trim((string) $in['body']), $this->files((array) ($in['files'] ?? [])));
        RateLimiter::hit($key, 600);

        return ['reopened' => $was];
    }

    private function aSupportClose(array $in): array
    {
        Desk::setStatus($this->ticket((int) ($in['id'] ?? 0)), 'closed', 'customer', $this->account->username);

        return [];
    }

    // ------------------------------------------------------------------ asistan (BYOK anahtarı yönetici anahtarıyla şifreli kalır)

    private function aAiSettingsGet(array $in): array
    {
        return ['settings' => Engine::settings(Tools::CUSTOMER, $this->account)];
    }

    private function aAiSettingsSet(array $in): array
    {
        $s = $in['settings'] ?? null;
        if ($s !== null) {
            if (! is_array($s) || empty($s['provider']) || empty($s['key']) || ! is_string($s['key'])) {
                throw new \InvalidArgumentException(__('Geçersiz ayar.'));
            }
            $s = array_intersect_key($s, array_flip(['provider', 'model', 'fallback', 'key', 'base_url', 'write']));
        }
        $this->account->ai = $s ? json_encode(Engine::pack($s)) : null;
        $this->account->save();

        return [];
    }

    private function convQ()
    {
        return AiConversation::ownedBy('customer', $this->account->id);
    }

    private function aAiConvList(array $in): array
    {
        $this->convQ()->where('updated_at', '<', now()->subDays(90))->delete();

        return ['list' => $this->convQ()->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'updated_at'])->map->getAttributes()->all()];
    }

    private function aAiConvGet(array $in): array
    {
        $c = $this->convQ()->find((int) ($in['id'] ?? 0));

        return ['conv' => $c?->getAttributes()];
    }

    private function aAiConvSave(array $in): array
    {
        $attrs = array_intersect_key((array) ($in['attrs'] ?? []), array_flip(['title', 'provider', 'model', 'messages', 'pending', 'steps', 'tokens_in', 'tokens_out']));
        $id = (int) ($in['id'] ?? 0);
        $c = $id ? $this->convQ()->find($id) : new AiConversation(['owner_type' => 'customer', 'owner_id' => $this->account->id, 'messages' => []]);
        if (! $c) {
            throw new NoneCoreException('not_found', __('Sohbet bulunamadı.'));
        }
        // ham öznitelikler (dizi alanları JSON metni olarak gelir)
        $raw = $c->getAttributes();
        foreach ($attrs as $k => $v) {
            $raw[$k] = is_array($v) ? json_encode($v) : $v;
        }
        $c->setRawAttributes($raw);
        if (strlen((string) ($raw['messages'] ?? '')) > 4 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('Sohbet çok uzun; yeni bir sohbet başlat.'));
        }
        $c->owner_type = 'customer';
        $c->owner_id = $this->account->id;
        $c->save();

        return ['conv' => $c->fresh()->getAttributes()];
    }

    private function aAiConvDelete(array $in): array
    {
        $this->convQ()->whereKey((int) ($in['id'] ?? 0))->delete();

        return [];
    }
}
