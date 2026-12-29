<?php

namespace App\Services;

use App\Support\Panel;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Müşteri panelinin NoneCore erişimi (karar #89). NoneCore root yetkisiyle çalıştığı için müşteri
 * portunda NoneCore bu sınıfa bağlanır (PanelGate): müşteri portundaki HER bileşen — root
 * bileşeninden türetilmiş olsa bile — yalnızca izin listesindeki işlemleri, yalnızca izinli
 * parametrelerle çağırabilir; hesap adı her zaman oturumdan ZORLA yazılır, bölge (DNS) işlemlerinde
 * bölgenin hesaba ait olduğu denetlenir. İstemciden gelen hesap/bölge yok sayılır ya da reddedilir.
 */
class CustomerCore extends NoneCore
{
    /** işlem → [kapsam, izinli parametreler]. kapsam: username (hesap zorla) | zone (bölge sahipliği) | none */
    public const OPS = [
        'account.list' => ['none', []],              // sonuç yalnızca kendi kaydına süzülür
        'account.password' => ['username', ['password']],
        'account.update' => ['username', ['php']],  // yalnızca PHP sürümü; sınırlar asla
        'php.list' => ['none', []],
        // hesabın PHP eklentileri ve ayarları (karar #138): yalnızca root'un açtığı eklentiler, izin listesindeki ayarlar
        'php.account.get' => ['username', []],
        'php.account.set' => ['username', ['off', 'ini']],
        'php.mail.status' => ['username', []], // PHP mail() sınırı ve son gönderimler (karar #144)
        'db.list' => ['username', []],
        'db.create' => ['username', ['name']],
        'db.delete' => ['username', ['name', 'confirm']],
        'db.user.create' => ['username', ['user', 'password']],
        'db.user.password' => ['username', ['user', 'password']],
        'db.user.delete' => ['username', ['user']],
        'db.grant' => ['username', ['db', 'user', 'level', 'privileges']], // ayrıntılı yetkiler yalnızca kendi veritabanında; GRANT OPTION asla (#135)
        'db.export' => ['username', ['name']],              // ~/backups'a .sql.gz (karar #130)
        'db.import' => ['username', ['name', 'path']],      // hesabın kendi dosyasından, kendi kullanıcısıyla
        'domain.rules.patch' => ['username', ['host', 'deny_ips', 'error_pages']], // IP engeli ve hata sayfaları (karar #130)
        'sftp.keys.list' => ['username', []],
        'sftp.keys.add' => ['username', ['key', 'name']],
        'sftp.keys.remove' => ['username', ['fingerprint']],
        'mysql.pma.token' => ['username', []],      // yalnızca kendi hesabı; "all" asla
        // uzaktan veritabanı erişimi (karar #132): yalnızca belirli IP/ağ, paket sınırı NoneCore'da; "her yerden" asla
        'mysql.remote.list' => ['username', []],
        'mysql.remote.add' => ['username', ['user', 'source', 'note', 'hours']],
        'mysql.remote.remove' => ['username', ['user', 'source']],
        'domain.list' => ['username', []],
        'domain.add' => ['username', ['name', 'kind', 'www', 'docroot']],
        'domain.set' => ['username', ['name', 'www', 'docroot']],
        'domain.remove' => ['username', ['name', 'confirm', 'delete_files']],
        // erişim koruması (karar #106): yalnızca kendi siteleri (NoneCore hesap kaydında denetler)
        'domain.access.get' => ['username', ['host']],
        'domain.hotlink.set' => ['username', ['host', 'enabled', 'search', 'allow']],
        'domain.protect.set' => ['username', ['host', 'path', 'realm', 'users', 'remove']],
        // Git ile yayınlama (karar #111): yalnızca kendi hesabı
        // hazır uygulama kurulumu (karar #149): yalnızca kendi hesabı ve kendi alan adları (NoneCore denetler)
        'webapp.catalog' => ['username', []],
        'webapp.list' => ['username', []],
        'webapp.install' => ['username', ['app', 'host', 'path', 'title', 'admin_user', 'admin_pass', 'admin_mail', 'locale']],
        'webapp.update' => ['username', ['id']],
        'webapp.remove' => ['username', ['id', 'keep_db']],
        'webapp.log' => ['username', ['id']],
        'git.list' => ['username', []],
        'git.save' => ['username', ['name', 'create', 'url', 'branch', 'path', 'app', 'composer']],
        'git.remove' => ['username', ['name']],
        'git.deploy' => ['username', ['name', 'fresh']],
        'git.log' => ['username', ['name']],
        'git.key' => ['username', ['name']],
        'git.hook.rotate' => ['username', ['name']],
        // hesap günlükleri (karar #114): yalnızca kendi hesabının nginx/PHP/Apache günlükleri
        'logs.account' => ['username', ['kind', 'lines', 'grep']],
        // PostgreSQL (karar #113): yalnızca kendi hesabı; adlar NoneCore'da ön ekle denetlenir
        'pg.list' => ['username', []],
        'pg.db.create' => ['username', ['name']],
        'pg.db.delete' => ['username', ['name', 'confirm']],
        'pg.user.create' => ['username', ['user', 'password']],
        'pg.user.password' => ['username', ['user', 'password']],
        'pg.user.delete' => ['username', ['user']],
        'pg.grant' => ['username', ['db', 'user', 'level']],
        // Python uygulamaları (karar #110): yalnızca kendi hesabı
        'app.list' => ['username', []],
        'app.save' => ['username', ['name', 'create', 'host', 'root', 'python', 'kind', 'entry', 'workers', 'static_url', 'static_dir', 'env']],
        'app.remove' => ['username', ['name']],
        'app.control' => ['username', ['name', 'action']],
        'app.install' => ['username', ['name', 'recreate']],
        'app.log' => ['username', ['name', 'kind']],
        // Apache modu (karar #109): yalnızca kendi siteleri; açmak paket özelliği ister
        'domain.apache.get' => ['username', []],
        'domain.apache.set' => ['username', ['host', 'on']],
        'domain.apache.scan' => ['username', ['host']],
        'domain.apache.fix' => ['username', ['host']],
        'domain.apache.template' => ['username', ['host', 'name', 'overwrite']],
        'redirect.add' => ['username', ['host', 'path', 'to', 'code', 'keep_path']],
        'redirect.remove' => ['username', ['id']],
        'ssl.issue' => ['username', ['domain', 'include_www', 'wildcard']],
        'ssl.set' => ['username', ['domain', 'force_https', 'auto_renew']],
        'ssl.remove' => ['username', ['domain']],
        // kendi (ücretli/kurumsal) sertifikası (karar #142): yalnızca kendi alan adları
        'ssl.install' => ['username', ['domain', 'cert', 'key', 'chain']],
        'ssl.csr' => ['username', ['domain', 'www', 'country', 'state', 'city', 'org', 'unit', 'email']],
        'ssl.csr.get' => ['username', ['domain']],
        // e-posta (karar #124): yalnızca kendi alan adları; sınırları NoneCore da denetler
        // ziyaretçi istatistikleri (karar #128): yalnızca kendi siteleri (NoneCore hesap kaydında denetler)
        'stats.site' => ['username', ['host', 'days']],
        'mail.list' => ['username', ['usage']],
        // gönderilemeyen postalar (0.1.4): yalnızca gönderen adresi kendi alan adlarından olan kuyruk iletileri
        'mail.queue.account' => ['username', []],
        'mail.queue.account.action' => ['username', ['action', 'ids']],
        'mail.box.create' => ['username', ['domain', 'local', 'password', 'quota_mb']],
        'mail.box.update' => ['username', ['address', 'password', 'quota_mb', 'disabled', 'forward', 'keep_copy', 'auto_reply', 'allow', 'block', 'spam_action']],
        'mail.domain.set' => ['username', ['domain', 'catch_all']],
        'mail.sso' => ['username', ['address']], // panelden tek tıkla webmail (karar #125)
        'mail.box.delete' => ['username', ['address', 'confirm']],
        'mail.alias.set' => ['username', ['domain', 'local', 'to']],
        'mail.domain.disable' => ['username', ['domain']],
        'mail.external.set' => ['username', ['domain', 'provider', 'mx', 'spf']], // e-postası Google/Microsoft'ta (#157)
        'mail.cert.issue' => ['username', ['domain']],
        'dns.zone.get' => ['zone', ['zone']],
        'dns.check' => ['zone', ['zone']],
        'dns.rrset.set' => ['zone', ['zone', 'name', 'type', 'ttl', 'records']],
        'dns.zone.reset' => ['zone', ['zone']],
        // dosya yöneticisi (karar #93): işlemler NoneCore'da hesap kullanıcısı olarak yapılır
        'files.list' => ['username', ['path']],
        'files.stat' => ['username', ['path']],
        'files.read' => ['username', ['path']],
        'files.write' => ['username', ['path', 'content', 'mtime', 'new']],
        'files.mkdir' => ['username', ['path']],
        'files.rename' => ['username', ['path', 'to']],
        'files.copy' => ['username', ['path', 'to']],
        'files.delete' => ['username', ['paths']],
        'files.chmod' => ['username', ['path', 'mode']],
        'files.extract' => ['username', ['path', 'to', 'overwrite']],
        'files.compress' => ['username', ['paths', 'to', 'format']],
        'files.upload' => ['username', ['path', 'name', 'spool', 'overwrite']],
        'files.download' => ['username', ['path']],
        // FTP hesapları (karar #99)
        'ftp.user.list' => ['username', []],
        'ftp.user.add' => ['username', ['name', 'dir', 'password']],
        'ftp.user.update' => ['username', ['login', 'password', 'dir']],
        'ftp.user.remove' => ['username', ['login']],
        // zamanlanmış görevler (karar #96)
        'acron.list' => ['username', []],
        'acron.add' => ['username', ['schedule', 'command', 'label']],
        'acron.update' => ['username', ['id', 'schedule', 'command', 'label', 'enabled']],
        'acron.remove' => ['username', ['id']],
        'acron.run' => ['username', ['id']],
        // web terminali (karar #94): panel her zaman "user", root kabuğu asla
        'term.open' => ['username', ['cols', 'rows']],
        // yedekler (karar #92): account/owner kapsamı hesap adını zorla yazar
        'backup.status' => ['none', []],              // sonuç süzülür
        'backup.runs' => ['account', []],
        'backup.restore' => ['account', ['run', 'what', 'path', 'db']],
        'backup.download' => ['account', ['run']],
        'backup.dest.key' => ['owner', ['id']],
        'backup.job' => ['owner', ['id']],
        'backup.dest.list' => ['owner', []],
        'backup.dest.auth.start' => ['owner', ['provider']],
        'backup.dest.auth.poll' => ['owner', ['auth_id']],
        'backup.dest.create' => ['owner', ['auth_id', 'folder', 'password', 'name', 'enabled', 'time', 'keep_daily', 'keep_weekly', 'keep_monthly', 'encrypt']],
        'backup.dest.update' => ['owner', ['id', 'name', 'enabled', 'time', 'keep_daily', 'keep_weekly', 'keep_monthly']],
        'backup.dest.delete' => ['owner', ['id']],
        'backup.dest.run' => ['owner', ['id']],
        'backup.dest.snapshots' => ['owner', ['id']],
        'backup.dest.restore' => ['owner', ['id', 'snapshot', 'what', 'path', 'db']],
        // virüs taraması (karar #102): owner kapsamı → yalnızca kendi hesabı, saatte bir tarama (NoneCore zorlar)
        'scan.result' => ['owner', []],
        'scan.start' => ['owner', ['mode']],
        'scan.quarantine' => ['owner', ['id']],
        'scan.ignore' => ['owner', ['id', 'on']],
        'scan.restore' => ['owner', ['id']],
        'scan.qdelete' => ['owner', ['id']],
    ];

    /** Paket özelliğine bağlı işlemler: özellik kapalıysa NoneCore'a hiç gitmez */
    public const FEATURE = [
        'mysql.pma.token' => 'phpmyadmin',
        'mysql.remote.add' => 'remote_db_ips', // listelemek ve kaldırmak her zaman serbest
        'php.account.set' => 'php_selector',
        'ssl.issue' => 'ssl', // yeni sertifika; var olanlar yenilenir, ayar ve kaldırma serbest (karar #136)
        'files.list' => 'file_manager', 'files.stat' => 'file_manager', 'files.read' => 'file_manager', 'files.write' => 'file_manager',
        'files.mkdir' => 'file_manager', 'files.rename' => 'file_manager', 'files.copy' => 'file_manager', 'files.delete' => 'file_manager',
        'files.chmod' => 'file_manager', 'files.extract' => 'file_manager', 'files.compress' => 'file_manager', 'files.upload' => 'file_manager',
        'files.download' => 'file_manager',
        'term.open' => 'terminal',
        'domain.apache.fix' => 'apache_compat', 'domain.apache.template' => 'apache_compat',
        'app.save' => 'python', 'app.install' => 'python',
        'mail.queue.account' => 'mail', 'mail.queue.account.action' => 'mail',
        'webapp.install' => 'webapps', 'webapp.update' => 'webapps', // listelemek ve kaldırmak her zaman serbest
        'git.save' => 'git', 'git.deploy' => 'git', 'git.key' => 'git', 'git.hook.rotate' => 'git', // git.remove her zaman serbest
        'pg.db.create' => 'postgresql', 'pg.user.create' => 'postgresql', 'pg.user.password' => 'postgresql', // silmek ve yetki kaldırmak serbest
        // app.control yalnızca başlatırken (call() içinde); durdurmak ve kaldırmak her zaman serbest
        // domain.apache.set yalnızca açarken (call() içinde); scan salt okunur, nginx'e dönmek her zaman serbest
        'ftp.user.list' => 'ftp', 'ftp.user.add' => 'ftp', 'ftp.user.update' => 'ftp',
        'acron.list' => 'cron', 'acron.add' => 'cron', 'acron.update' => 'cron', 'acron.run' => 'cron',
        // acron.remove bilerek yok: özellik kapatılsa da müşteri görevini silebilmeli (görevler zaten çalışmaz)
        'scan.result' => 'malware_scan', 'scan.start' => 'malware_scan', 'scan.quarantine' => 'malware_scan', 'scan.ignore' => 'malware_scan',
        'scan.restore' => 'malware_scan',
        // scan.qdelete bilerek yok: özellik kapatılsa da müşteri karantinadaki kendi dosyasını silebilmeli
        'backup.restore' => 'backup_restore', 'backup.download' => 'backup_restore', 'backup.dest.key' => 'backup_remote',
        'backup.dest.list' => 'backup_remote', 'backup.dest.auth.start' => 'backup_remote', 'backup.dest.auth.poll' => 'backup_remote',
        'backup.dest.create' => 'backup_remote', 'backup.dest.update' => 'backup_remote', 'backup.dest.run' => 'backup_remote',
        'backup.dest.snapshots' => 'backup_remote', 'backup.dest.restore' => 'backup_remote',
        // backup.dest.delete bilerek yok: özellik kapatılsa da müşteri kendi bağlantısını kaldırabilmeli
    ];

    private ?array $zones = null;

    public function username(): string
    {
        $a = Auth::guard('customer')->user();
        if (! $a) {
            throw new RuntimeException('müşteri oturumu yok');
        }

        return $a->username;
    }

    public function call(string $op, array $params = [], ?string $requestId = null, ?int $timeout = null): array
    {
        if (! array_key_exists($op, self::OPS)) {
            throw new NoneCoreException('forbidden', __('Bu işlem müşteri panelinde yapılamaz.'));
        }
        [$scope, $allowed] = self::OPS[$op];
        $feature = self::FEATURE[$op] ?? match (true) {
            $op === 'domain.apache.set' && ! empty($params['on']) => 'apache_compat',
            $op === 'app.control' && ($params['action'] ?? '') !== 'stop' => 'python',
            $op === 'pg.grant' && ($params['level'] ?? '') !== 'none' => 'postgresql',
            default => null,
        };
        if ($feature && ! Features::effective(Auth::guard('customer')->user(), $feature)) {
            throw new NoneCoreException('forbidden', __('Bu özellik paketinde yok; hizmet sağlayıcınla görüş.'));
        }
        if (in_array($op, ['backup.runs', 'backup.restore', 'backup.download'], true) && $this->backupExcluded()) {
            throw new NoneCoreException('forbidden', __('Hesabın sunucu yedeklemesine dahil değil; hizmet sağlayıcınla görüş.'));
        }
        $params = array_intersect_key($params, array_flip($allowed));
        if ($op === 'term.open') {
            $params['panel'] = 'user';
        }
        if ($op === 'mysql.remote.add') {
            $max = (int) Features::effective(Auth::guard('customer')->user(), 'remote_db_ips');
            $params['customer'] = true;
            if ($max > 0) {
                $params['max'] = $max;
            }
            $h = (int) ($params['hours'] ?? 0);
            if (! in_array($h, [0, 1, 24, 168, 720], true)) {
                throw new NoneCoreException('invalid_params', __('Geçersiz süre.'));
            }
        }
        // müşteri süreci ayrı ara klasör kullanır (karar #158): NoneCore dosyayı oradan, müşteri sürecinin kullanıcısıyla okur/yazar
        if (Panel::isBroker() && in_array($op, ['files.upload', 'files.download', 'backup.download'], true)) {
            $params['cspool'] = true;
        }
        if (in_array($scope, ['username', 'account', 'owner'], true)) {
            $params[$scope] = $this->username();
        } elseif ($scope === 'zone' && ! in_array(mb_strtolower((string) ($params['zone'] ?? '')), $this->ownZones(), true)) {
            throw new NoneCoreException('forbidden', __('Bu DNS bölgesi hesabına ait değil.'));
        }
        $r = parent::call($op, $params, $requestId, $timeout);
        if ($op === 'backup.status') {
            $set = $r['settings'] ?? [];
            $r = ['settings' => array_intersect_key($set, array_flip(['local', 'time', 'keep_daily', 'keep_weekly', 'keep_monthly', 'files', 'databases'])),
                'excluded' => in_array($this->username(), $set['exclude'] ?? [], true)];
        } elseif ($op === 'backup.runs') {
            unset($r['dir']);
        } elseif ($op === 'backup.dest.list') {
            $r['oauth'] = ['configured' => $r['oauth']['configured'] ?? []];
        }
        if ($op === 'mysql.remote.list') {
            $r['rules'] = array_values(array_filter($r['rules'] ?? [], fn ($x) => ($x['account'] ?? '') === $this->username()));
        }
        if ($op === 'account.list') {
            $me = $this->username();
            $r['accounts'] = array_values(array_filter($r['accounts'] ?? [], fn ($a) => ($a['username'] ?? '') === $me));
        }

        return $r;
    }

    private ?bool $excluded = null;

    /** Yönetici bu hesabı sunucu yedeklemesinin dışında bıraktı mı (Yedekleme → Ayarlar → hariç hesaplar) */
    public function backupExcluded(): bool
    {
        return $this->excluded ??= in_array($this->username(), parent::call('backup.status', [], null, 30)['settings']['exclude'] ?? [], true);
    }

    /** Hesabın DNS bölgeleri: birincil ve ek alan adları (alt alan adları üst bölgede) */
    public function ownZones(): array
    {
        if ($this->zones === null) {
            $acc = parent::call('domain.list', ['username' => $this->username()])['accounts'][0] ?? [];
            $this->zones = collect($acc['domains'] ?? [])->whereIn('kind', ['primary', 'addon'])->pluck('name')->map(fn ($n) => mb_strtolower($n))->values()->all();
        }

        return $this->zones;
    }

    /** Oturumdaki hesabın NoneCore kaydı (kullanım bilgileriyle) */
    public function account(): array
    {
        $a = $this->call('account.list', timeout: 30)['accounts'][0] ?? null;
        if (! $a) {
            throw new NoneCoreException('not_found', __('Hesap bulunamadı.'));
        }

        return $a;
    }

    protected function actor(): string
    {
        $a = Auth::guard('customer')->user();
        // aracıda oturum yok: yönetici girişi bilgisi belirteçten (karar #158)
        $imp = app()->bound('np.ctoken') ? app('np.ctoken')->impersonator_id : session('np_impersonator');
        $by = $imp ? 'root#'.$imp.' → ' : '';

        return $by.'customer:'.($a?->username ?? '?').' · '.request()->ip(); // dilden bağımsız kaydedilir; audit sayfası çevirir
    }
}
