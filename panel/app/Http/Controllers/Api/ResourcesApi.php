<?php

namespace App\Http\Controllers\Api;

use App\Livewire\Accounts\Index;
use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Http\Request;

/**
 * REST API v1 ek uçları (0.1.4): alan adları, SSL, DNS, veritabanları, e-posta, yedek, işler.
 * Hesaba bağlı uçlar yalnızca panelde kayıtlı hesaplarda çalışır; doğrulama ve sınırlar NoneCore'da.
 */
class ResourcesApi
{
    public function __construct(private NoneCore $core) {}

    private function ok(mixed $data, int $status = 200)
    {
        return response()->json(['ok' => true, 'data' => $data], $status);
    }

    private function fail(string $code, string $message, int $status = 422)
    {
        return response()->json(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    /** NoneCore çağrısı; hata kodunu HTTP durumuna çevirir */
    private function run(string $op, array $params, int $timeout = 60, ?callable $map = null, int $status = 200)
    {
        try {
            $r = $this->core->call($op, $params, timeout: $timeout);
        } catch (NoneCoreException $e) {
            $st = match ($e->errorCode) { 'not_found' => 404, 'conflict', 'busy', 'exists' => 409, 'forbidden' => 403, 'limit', 'quota' => 403, default => 422 };

            return $this->fail($e->errorCode, $e->getMessage(), $st);
        }

        return $this->ok($map ? $map($r) : $r, $status);
    }

    private function account(string $u): ?Account
    {
        return preg_match('/^[a-z][a-z0-9]{1,31}$/', $u) ? Account::where('username', $u)->first() : null;
    }

    private function noAccount()
    {
        return $this->fail('not_found', __('Hesap bulunamadı.'), 404);
    }

    // ---------------------------------------------------------------- alan adları

    public function domains(string $username)
    {
        return ($a = $this->account($username)) ? $this->run('domain.list', ['username' => $a->username], 30, fn ($r) => $r['accounts'][0]['domains'] ?? []) : $this->noAccount();
    }

    public function domainAdd(Request $r, string $username)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        $kind = (string) $r->input('kind', 'addon');
        if (! in_array($kind, ['addon', 'sub'], true)) {
            return $this->fail('invalid_params', __('kind addon ya da sub olmalı.'));
        }

        return $this->run('domain.add', ['username' => $a->username, 'name' => strtolower(trim((string) $r->input('name'))), 'kind' => $kind,
            'www' => $r->boolean('www', true), 'docroot' => (string) $r->input('docroot', '')], 120, null, 201);
    }

    public function domainRemove(Request $r, string $username, string $name)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        if ($r->input('confirm') !== $name) {
            return $this->fail('invalid_params', __('Kaldırmak için "confirm" alanına alan adını aynen gönder.'));
        }

        return $this->run('domain.remove', ['username' => $a->username, 'name' => $name, 'confirm' => $name, 'delete_files' => $r->boolean('delete_files')], 120);
    }

    // ---------------------------------------------------------------- SSL

    public function ssl(string $username)
    {
        return ($a = $this->account($username)) ? $this->run('ssl.status', [], 60, fn ($r) => collect($r['accounts'] ?? [])->where('username', $a->username)->values()) : $this->noAccount();
    }

    public function sslIssue(Request $r, string $username)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }

        return $this->run('ssl.issue', ['username' => $a->username, 'domain' => strtolower(trim((string) $r->input('domain', $a->domain))),
            'include_www' => $r->boolean('include_www', true), 'wildcard' => $r->boolean('wildcard')], 240);
    }

    // ---------------------------------------------------------------- veritabanları

    public function databases(string $username)
    {
        return ($a = $this->account($username)) ? $this->run('db.list', ['username' => $a->username], 60) : $this->noAccount();
    }

    /** veritabanı açar; "user" verilirse kullanıcısını da açıp tam yetki verir (parola gönderilmezse üretilir) */
    public function databaseCreate(Request $r, string $username)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        try {
            $db = $this->core->call('db.create', ['username' => $a->username, 'name' => (string) $r->input('name')], timeout: 60);
            $out = ['database' => $db];
            if ($user = (string) $r->input('user', '')) {
                $pw = (string) $r->input('password', '') ?: Index::newPassword();
                $u = $this->core->call('db.user.create', ['username' => $a->username, 'user' => $user, 'password' => $pw], timeout: 60);
                $this->core->call('db.grant', ['username' => $a->username, 'db' => $db['name'] ?? $r->input('name'), 'user' => $u['user'] ?? $user, 'level' => 'all'], timeout: 60);
                $out['user'] = ['name' => $u['user'] ?? $user, 'password' => $pw];
            }
        } catch (NoneCoreException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), in_array($e->errorCode, ['conflict', 'exists'], true) ? 409 : 422);
        }

        return $this->ok($out, 201);
    }

    public function databaseDelete(Request $r, string $username, string $name)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        if ($r->input('confirm') !== $name) {
            return $this->fail('invalid_params', __('Silmek için "confirm" alanına veritabanı adını aynen gönder.'));
        }

        return $this->run('db.delete', ['username' => $a->username, 'name' => $name, 'confirm' => $name], 120);
    }

    // ---------------------------------------------------------------- e-posta

    public function mailboxes(string $username)
    {
        return ($a = $this->account($username)) ? $this->run('mail.list', ['username' => $a->username, 'usage' => true], 60, fn ($r) => collect($r['domains'] ?? [])->map(fn ($d) => ['domain' => $d['name'] ?? '', 'boxes' => array_map(fn ($b) => array_intersect_key($b, array_flip(['address', 'quota_mb', 'used_kb', 'messages', 'disabled', 'created'])), $d['boxes'] ?? [])])->values()) : $this->noAccount();
    }

    public function mailboxCreate(Request $r, string $username)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        $pw = (string) $r->input('password', '') ?: Index::newPassword();
        $res = $this->run('mail.box.create', ['username' => $a->username, 'domain' => strtolower((string) $r->input('domain', $a->domain)), 'local' => strtolower((string) $r->input('local')),
            'password' => $pw, 'quota_mb' => (int) $r->input('quota_mb', 0)], 60, fn ($x) => $x, 201);
        if ($res->getStatusCode() === 201) {
            $d = $res->getData(true)['data'];

            return $this->ok(array_diff_key((array) $d, ['hash' => 1]) + ['password' => $pw], 201);
        }

        return $res;
    }

    public function mailboxDelete(Request $r, string $username, string $address)
    {
        if (! $a = $this->account($username)) {
            return $this->noAccount();
        }
        if ($r->input('confirm') !== $address) {
            return $this->fail('invalid_params', __('Silmek için "confirm" alanına adresi aynen gönder.'));
        }

        return $this->run('mail.box.delete', ['username' => $a->username, 'address' => $address, 'confirm' => $address], 60);
    }

    // ---------------------------------------------------------------- DNS

    public function zones()
    {
        return $this->run('dns.zone.list', [], 30, fn ($r) => $r['zones'] ?? []);
    }

    public function zone(string $zone)
    {
        return $this->run('dns.zone.get', ['zone' => strtolower($zone)], 30);
    }

    /** bir kayıt kümesini yazar: name, type, ttl, records (boş liste = sil) */
    public function zoneSet(Request $r, string $zone)
    {
        $recs = $r->input('records', []);
        if (! is_array($recs) || count($recs) > 100) {
            return $this->fail('invalid_params', __('records bir liste olmalı (en fazla 100).'));
        }

        return $this->run('dns.rrset.set', ['zone' => strtolower($zone), 'name' => (string) $r->input('name', '@'), 'type' => strtoupper((string) $r->input('type')),
            'ttl' => (int) $r->input('ttl', 3600), 'records' => array_values(array_map('strval', $recs))], 60);
    }

    // ---------------------------------------------------------------- yedek ve işler

    public function backups()
    {
        try {
            $st = $this->core->call('backup.status', timeout: 30);
            $runs = $this->core->call('backup.runs', timeout: 60);
        } catch (NoneCoreException $e) {
            return $this->fail($e->errorCode, $e->getMessage());
        }

        return $this->ok(['settings' => array_intersect_key($st['settings'] ?? [], array_flip(['local', 'time', 'keep_daily', 'keep_weekly', 'keep_monthly', 'files', 'databases', 'server'])),
            'running' => $st['running'] ?? null, 'jobs' => array_map(fn ($j) => array_intersect_key($j, array_flip(['id', 'kind', 'state', 'started', 'finished', 'account'])), array_slice($st['jobs'] ?? [], 0, 20)),
            'runs' => array_map(fn ($x) => ['id' => $x['id'] ?? null, 'started' => $x['started'] ?? null, 'finished' => $x['finished'] ?? null, 'accounts' => array_keys((array) ($x['accounts'] ?? []))], $runs['runs'] ?? [])]);
    }

    public function backupRun(Request $r)
    {
        $acc = $r->input('accounts');
        if ($acc !== null && (! is_array($acc) || array_filter($acc, fn ($u) => ! is_string($u) || ! preg_match('/^[a-z][a-z0-9]{1,31}$/', $u)))) {
            return $this->fail('invalid_params', __('accounts kullanıcı adlarından oluşan bir liste olmalı.'));
        }

        return $this->run('backup.run', $acc ? ['accounts' => array_values($acc)] : [], 30, null, 202);
    }

    public function jobs()
    {
        return $this->run('jobs.active', [], 20, fn ($r) => $r['jobs'] ?? []);
    }
}
