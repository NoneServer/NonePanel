<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Setting;
use App\Services\Alerts;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Bildirim taraması (karar #53): olayları bulur, Alerts aynı olayı ikinci kez bildirmez. */
class ScanAlerts extends Command
{
    protected $signature = 'panel:scan';

    protected $description = 'Bildirim gerektiren durumları tarar';

    public function handle(NoneCore $core): int
    {
        $today = now()->toDateString();
        $n = 0;

        // 1. Hesap süreleri
        foreach (Account::whereNotNull('expires_at')->get() as $a) {
            $d = $a->daysLeft();
            $date = $a->expires_at->translatedFormat('j F Y');
            if (in_array($d, [15, 7, 3, 1, 0], true)) {
                $when = $d === 0 ? Alerts::tr('bugün') : Alerts::tr(':d gün sonra', ['d' => $d]);
                $then = $a->on_expire === 'suspend' ? ($a->grace_days ? Alerts::tr(':grace_days gün tolerans sonunda askıya alınacak.', ['grace_days' => $a->grace_days]) : Alerts::tr('Süre dolunca askıya alınacak.')) : Alerts::tr('Süre dolunca yalnızca uyarı verilecek.');
                if (Alerts::raise('account_expiring', "expiring:{$a->username}:{$a->expires_at->toDateString()}:{$d}",
                    Alerts::tr(':domain: kullanım süresi :when doluyor', ['domain' => $a->domain, 'when' => $when]), Alerts::tr('Bitiş: :date. :then', ['date' => Alerts::date($a->expires_at), 'then' => $then]), route('accounts.index', ['durum' => 'expiring']))) {
                    $n++;
                    $this->mailCustomer($a, $d, $date);
                }
            }
            if ($d < 0 && $a->on_expire === 'warn') {
                $n += (int) Alerts::raise('account_expired', "expired:{$a->username}:{$a->expires_at->toDateString()}",
                    Alerts::tr(':domain: kullanım süresi doldu', ['domain' => $a->domain]), Alerts::tr('Bitiş: :date. Hesap ayarı "yalnızca uyar" olduğu için açık kalıyor.', ['date' => Alerts::date($a->expires_at)]), route('accounts.index', ['durum' => 'expiring']));
            }
        }

        // 1a. Otomatik engelleme: son bir saatte engellenen IP'ler (saatte en fazla bir bildirim)
        try {
            $ev = collect($core->call('autoban.status', ['since' => now()->subHour()->toIso8601String()], timeout: 30)['events'] ?? [])
                ->filter(fn ($e) => empty($e['skipped']));
            if ($ev->isNotEmpty()) {
                $hour = now()->format('Y-m-d-H');
                $n += (int) Alerts::raise('ip_banned', "banned:{$hour}",
                    Alerts::tr(':n IP adresi otomatik engellendi', ['n' => $ev->pluck('ip')->unique()->count()]),
                    Alerts::tr('Son bir saatte art arda yanlış parola deneyen adresler: :list', ['list' => $ev->pluck('ip')->unique()->take(10)->implode(', ')]),
                    route('security.autoban'));
            }
        } catch (NoneCoreException) {
        }

        // 1c. Yedekleme: son iki saatte biten başarısız ya da uyarılı işler (iş başına bir bildirim)
        try {
            foreach ($core->call('backup.status', timeout: 30)['jobs'] ?? [] as $j) {
                if (! in_array($j['state'] ?? '', ['failed', 'partial'], true) || empty($j['finished']) || \Illuminate\Support\Carbon::parse($j['finished'])->lt(now()->subHours(2))) {
                    continue;
                }
                $n += (int) Alerts::raise('backup_failed', "backup:{$j['id']}",
                    $j['state'] === 'failed' ? Alerts::tr(':t başarısız oldu', ['t' => $j['title']]) : Alerts::tr(':t uyarılarla bitti', ['t' => $j['title']]),
                    implode("\n", $j['log'] ?? []), route('backup.index'));
            }
        } catch (NoneCoreException) {
        }

        // 1b. SSL: yenilenemeyen ya da bitmek üzere olan sertifikalar
        try {
            foreach ($core->call('ssl.status', timeout: 30)['accounts'] ?? [] as $r) {
                $s = $r['ssl'] ?? null;
                if (! $s || ! $r['active']) {
                    continue;
                }
                if (! empty($s['last_error'])) {
                    $n += (int) Alerts::raise('ssl_renew_failed', "sslfail:{$r['username']}:{$today}",
                        Alerts::tr(':domain: SSL sertifikası yenilenemedi', ['domain' => $r['domain']]), Alerts::tr(':error — NonePanel 6 saat sonra yeniden dener.', ['error' => $s['last_error']]), route('domains.ssl', ['ara' => $r['domain']]));
                }
                $d = $r['days_left'];
                if (in_array($d, [14, 7, 3, 1, 0], true) || $d < 0) {
                    $n += (int) Alerts::raise('ssl_expiring', "sslexp:{$r['username']}:".substr($s['not_after'], 0, 10).':'.max($d, -1),
                        $d < 0 ? Alerts::tr(':domain: SSL sertifikasının süresi doldu', ['domain' => $r['domain']]) : Alerts::tr(':domain: SSL sertifikası :d gün içinde doluyor', ['domain' => $r['domain'], 'd' => $d]),
                        ($s['type'] === 'acme' ? Alerts::tr('Otomatik yenileme başarısız olmuş olabilir; SSL sayfasından "Yenile" ile elle dene. Süresi dolunca ziyaretçiler güvenlik uyarısı görür.') : Alerts::tr('Özel sertifika: sağlayıcından yenisini alıp yükle. Süresi dolunca ziyaretçiler güvenlik uyarısı görür.')),
                        route('domains.ssl', ['ara' => $r['domain']]));
                }
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: ssl.status alınamadı: '.$e->getMessage());
        }

        // 1c. Tutarlılık denetimi: kritik farklar bildirilir, sonuç ana sayfa için saklanır
        try {
            $issues = $core->call('system.reconcile', timeout: 90)['issues'] ?? [];
            \App\Models\Setting::put('reconcile.last', ['at' => now()->toIso8601String(), 'critical' => collect($issues)->where('severity', 'critical')->count(), 'total' => count($issues)]);
            foreach (collect($issues)->where('severity', 'critical') as $i) {
                $n += (int) Alerts::raise('reconcile', "rc:{$i['id']}:{$today}",
                    ($i['account'] ?? null ? "{$i['account']}: " : '').$i['message'], $i['hint'] ?? ($i['fixable'] ? __('Tutarlılık denetimi sayfasından "Onar" ile düzeltilebilir.') : __('Elle incelenmeli.')), route('server.reconcile'));
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: system.reconcile alınamadı: '.$e->getMessage());
        }

        // 2. Hesap disk kotaları ve PHP sürümü
        try {
            foreach ($core->call('account.list', timeout: 60)['accounts'] ?? [] as $a) {
                $max = $a['limits']['disk_mb'] ?? 0;
                if ($max > 0 && $a['disk_used_mb'] / $max >= 0.9) {
                    $pct = round($a['disk_used_mb'] / $max * 100);
                    $n += (int) Alerts::raise('account_disk', "disk:{$a['username']}:{$today}",
                        Alerts::tr(':domain: disk kotasının %:pct\'i dolu', ['domain' => $a['domain'], 'pct' => $pct]), Alerts::tr(':disk_used_mb MB / :max MB. Kota dolunca site yeni dosya yazamaz (yüklemeler, önbellek).', ['disk_used_mb' => $a['disk_used_mb'], 'max' => $max]), route('accounts.index', ['ara' => $a['username']]));
                }
                if (! empty($a['php_missing'])) {
                    $n += (int) Alerts::raise('php_missing', "phpmissing:{$a['php']}:{$today}",
                        Alerts::tr('PHP :v sunucuda yok', ['v' => $a['php']]), Alerts::tr('Bu sürümü kullanan hesapların siteleri PHP çalıştıramıyor. Yeniden kur ya da hesapları başka sürüme taşı.'), route('php.versions'));
                }
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: account.list alınamadı: '.$e->getMessage());
        }

        // 3. Sunucu diski
        try {
            $u = $core->call('system.info')['usage'] ?? [];
            foreach (['disk_root' => '/', 'disk_home' => '/home'] as $k => $mount) {
                if (($u[$k]['percent'] ?? 0) >= 90) {
                    $n += (int) Alerts::raise('server_disk', "srvdisk:{$k}:{$today}",
                        Alerts::tr('Sunucu diski dolmak üzere (:mount %:pct)', ['mount' => $mount, 'pct' => round($u[$k]['percent'])]), Alerts::tr(':used_gb GB / :total_gb GB kullanılıyor. Dolarsa veritabanı ve siteler durabilir.', ['used_gb' => $u[$k]['used_gb'], 'total_gb' => $u[$k]['total_gb']]), route('dashboard'));
                }
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: system.info alınamadı: '.$e->getMessage());
        }

        // 4. Servisler: açılışta başlaması gereken ama çalışmayan
        try {
            foreach ($core->call('service.list') as $s) {
                if (($s['installed'] ?? false) && $s['state'] !== 'active' && ($s['state'] === 'failed' || $s['enabled'] === 'enabled')) {
                    $n += (int) Alerts::raise('service_failed', "svc:{$s['unit']}:{$today}",
                        Alerts::tr(':title çalışmıyor', ['title' => $s['title']]), Alerts::tr('Servis durumu: :state. Ana sayfadaki servisler kartından başlatabilir, ayrıntıyı Sistem günlüklerinde görebilirsin.', ['state' => $s['state']]), route('server.logs', ['birim' => $s['unit'].'.service']));
                }
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: service.list alınamadı: '.$e->getMessage());
        }

        // 5. Güncellemeler (NoneCore 30 dk önbellekten verir)
        try {
            $up = $core->call('system.updates.check', [], timeout: 120);
            if (($up['security'] ?? 0) > 0) {
                $n += (int) Alerts::raise('security_updates', "secupd:{$today}", Alerts::tr(':security güvenlik güncellemesi bekliyor', ['security' => $up['security']]), Alerts::tr('Ana sayfadaki Güncellemeler kartından "Yalnızca güvenlik" ile kurabilirsin.'), route('dashboard'));
            }
            if (! empty($up['reboot_needed'])) {
                $n += (int) Alerts::raise('reboot_required', "reboot:{$today}", Alerts::tr('Güncellemeler için yeniden başlatma gerekiyor'), Alerts::tr('Çekirdek ya da temel kütüphaneler güncellendi. Uygun bir saate yeniden başlatma planla.'), route('server.power'));
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: güncellemeler alınamadı: '.$e->getMessage());
        }

        // 5b. Bekçi (0.1.4): son taramadan beri yeniden başlatılan ya da vazgeçilen servisler
        try {
            $wd = $core->call('watchdog.status', timeout: 30);
            foreach ($wd['events'] ?? [] as $ev) {
                $at = \Illuminate\Support\Carbon::parse($ev['at'] ?? 'now');
                if ($at->lt(now()->subMinutes(30)) || ! in_array($ev['action'] ?? '', ['restarted', 'gave_up'], true)) {
                    continue;
                }
                $name = $ev['title'] ?: $ev['unit'];
                if ($ev['action'] === 'gave_up') {
                    $n += (int) Alerts::raise('watchdog_gave_up', "wd:gu:{$ev['unit']}:{$at->format('YmdHi')}",
                        Alerts::tr(':s ayağa kalkmıyor', ['s' => $name]),
                        Alerts::tr('Bekçi bir saatte 3 kez yeniden başlatmayı denedi, olmadı. Servis elle düzeltilene kadar yeniden denenmeyecek. Ayrıntı: :d', ['d' => $ev['detail'] ?? '']), route('server.logs', ['birim' => $ev['unit'].'.service']));
                } else {
                    $n += (int) Alerts::raise('watchdog_restart', "wd:rs:{$ev['unit']}:{$at->format('YmdHi')}",
                        Alerts::tr(':s çöktü, Bekçi yeniden başlattı', ['s' => $name]),
                        Alerts::tr('Servis beklenmedik şekilde durmuştu; yeniden başlatıldı ve şu an çalışıyor. Sık tekrarlarsa günlüklere bak.'), route('server.logs', ['birim' => $ev['unit'].'.service']));
                }
            }
        } catch (NoneCoreException) {
        }

        // 6. NonePanel'in kendi güncellemesi (karar #126): yeni sürüm ve sonuçlanan iş
        try {
            $np = $core->call('panel.update.status', timeout: 60);
            if (! empty($np['available']) && ! empty($np['latest']['version'])) {
                $v = $np['latest']['version'];
                $n += (int) Alerts::raise('panel_update', "npupd:{$v}",
                    ! empty($np['latest']['security']) ? Alerts::tr('NonePanel :v çıktı (güvenlik düzeltmesi)', ['v' => $v]) : Alerts::tr('NonePanel :v çıktı', ['v' => $v]),
                    Alerts::tr('Güncellemeler sayfasından tek tıkla kurabilirsin; sorun çıkarsa kendiliğinden geri döner.'), route('updates.index'));
            }
            $j = $np['job'] ?? null;
            if ($j && in_array($j['status'] ?? '', ['failed', 'rolled_back'], true)) {
                $n += (int) Alerts::raise('panel_update_failed', "npjob:{$j['id']}",
                    ($j['status'] === 'rolled_back') ? Alerts::tr('NonePanel güncellemesi geri alındı') : Alerts::tr('NonePanel güncellemesi tamamlanamadı'),
                    (string) ($j['error'] ?? ''), route('updates.index'));
            }
        } catch (NoneCoreException $e) {
            Log::warning('tarama: NonePanel sürüm bilgisi alınamadı: '.$e->getMessage());
        }

        $this->line(__(':n yeni bildirim', ['n' => $n]));

        return self::SUCCESS;
    }

    /** İsteğe bağlı: müşteriye "süreniz doluyor" e-postası */
    private function mailCustomer(Account $a, int $days, string $date): void
    {
        // faturalama açıksa ve paket satıştaysa hatırlatma her zaman gider (müşteri panelinden ödeyip süreyi uzatır)
        $billing = \App\Services\Billing::enabled() && $a->package?->for_sale && \App\Services\Billing::price($a->package, $a->billing_cycle === 'yearly' ? 'yearly' : 'monthly') !== null;
        if ((! Setting::get('notify.customer_expiry', false) && ! $billing) || ! $a->email || ! Alerts::mailConfigured()) {
            return;
        }
        try {
            Alerts::applyMailConfig();
            // müşteri e-postası panelin varsayılan dilinde (hesaplarda dil seçimi Faz 2'de müşteri paneliyle)
            $pay = $billing ? \App\Support\Panel::userPublicUrl('/odemeler') : null;
            $r = \App\Support\Locale::using($a->locale ?: \App\Support\Locale::default(), fn () => \App\Services\MailTemplates::render('customer_expiring', [
                'alan_adi' => $a->domain, 'kalan' => $days === 0 ? __('bugün') : __(':days gün sonra', ['days' => $days]), 'bitis_tarihi' => $a->expires_at->translatedFormat('j F Y'),
                'odeme_baglantisi' => $pay ?? '',
            ], $pay));
            Mail::to($a->email)->send(new \App\Mail\NpMail($r));
        } catch (\Throwable $e) {
            Log::error("müşteri bildirimi gönderilemedi ({$a->email}): ".$e->getMessage());
        }
    }
}
