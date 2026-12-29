<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\Panel;
use Illuminate\Http\Request;

/**
 * Dosya yöneticisi yükleme/indirme (karar #93). Her iki panelde de aynı sınıf: müşteri portunda NoneCore =
 * CustomerCore olduğundan hesap adı her işlemde zorla oturumdaki hesaptır. Yükleme 8 MB'lık parçalarla
 * panelin ara klasörüne (storage/app/np-spool/up) yazılır, tamamlanınca NoneCore dosyayı hesap
 * kullanıcısı olarak yerine koyar. Ara dosya kimlikleri oturuma bağlıdır; başka oturumun dosyası kullanılamaz.
 */
class FileTransferController
{
    public const CHUNK = 8 * 1024 * 1024;
    public const MAX_UPLOAD = 4 * 1024 * 1024 * 1024;

    /** Ara klasör kökü: müşteri sürecinde NoneCore'un hazırladığı /var/lib/nonepanel/cspool (karar #158) */
    public static function spoolRoot(): string
    {
        return rtrim((string) (config('nonepanel.spool') ?: storage_path('app/np-spool')), '/');
    }

    private function spool(string $sub): string
    {
        $d = self::spoolRoot().'/'.$sub;
        if (! is_dir($d)) {
            @mkdir($d, 0700, true);
        }

        return $d;
    }

    private function account(Request $request): string
    {
        if (Panel::isUser()) {
            return auth('customer')->user()->username;
        }
        $a = (string) $request->input('account', $request->query('account', ''));
        abort_unless(preg_match('/^[a-z0-9_-]{1,32}$/', $a) && Account::where('username', $a)->exists(), 404);

        return $a;
    }

    public function upload(Request $request, NoneCore $core)
    {
        $data = $request->validate([
            'id' => ['nullable', 'regex:/^[a-f0-9]{32}$/'],
            'offset' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:0', 'max:'.self::MAX_UPLOAD],
            'name' => ['required', 'string', 'max:255'],
            'path' => ['nullable', 'string', 'max:4096'],
            'overwrite' => ['nullable', 'boolean'],
            'chunk' => ['nullable', 'file', 'max:'.(self::CHUNK / 1024 + 64)],
        ]);
        $account = $this->account($request);
        $name = $data['name'];
        if ($name === '.' || $name === '..' || str_contains($name, '/') || str_contains($name, "\0")) {
            return response()->json(['ok' => false, 'message' => __('Geçersiz dosya adı.')], 422);
        }
        $ups = session('np-up', []);
        $id = $data['id'] ?? null;
        if ($id === null) {
            if ((int) $data['offset'] !== 0) {
                return response()->json(['ok' => false, 'message' => __('Geçersiz yükleme.')], 422);
            }
            $id = bin2hex(random_bytes(16));
            // en çok 20 yarım yükleme
            $ups = array_slice($ups, -19, null, true);
            $ups[$id] = ['account' => $account, 'path' => (string) ($data['path'] ?? ''), 'name' => $name, 'total' => (int) $data['total'], 'at' => time()];
            session(['np-up' => $ups]);
        }
        $u = $ups[$id] ?? null;
        if (! $u || $u['account'] !== $account || $u['name'] !== $name || $u['total'] !== (int) $data['total']) {
            return response()->json(['ok' => false, 'message' => __('Yükleme bulunamadı; yeniden başlat.')], 404);
        }
        $file = $this->spool('up').'/'.$id;
        clearstatcache(true, $file);
        $have = is_file($file) ? filesize($file) : 0;
        if ((int) $data['offset'] !== $have) {
            return response()->json(['ok' => false, 'message' => __('Yükleme sırası bozuldu; yeniden başlat.'), 'have' => $have], 409);
        }
        if ($request->hasFile('chunk')) {
            $in = fopen($request->file('chunk')->getRealPath(), 'rb');
            $out = fopen($file, 'ab');
            $n = stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            if ($have + $n > $u['total']) {
                @unlink($file);
                $this->forget($id);

                return response()->json(['ok' => false, 'message' => __('Geçersiz yükleme.')], 422);
            }
            $have += $n;
        } elseif ($u['total'] > 0) {
            return response()->json(['ok' => false, 'message' => __('Geçersiz yükleme.')], 422);
        } else {
            touch($file);
        }
        @chmod($file, 0600);
        if ($have < $u['total']) {
            return response()->json(['ok' => true, 'id' => $id, 'have' => $have]);
        }
        $this->forget($id);
        try {
            $r = $core->call('files.upload', ['username' => $account, 'path' => $u['path'], 'name' => $u['name'], 'spool' => $id,
                'overwrite' => (bool) ($data['overwrite'] ?? false)], timeout: 600);
        } catch (NoneCoreException $e) {
            @unlink($file);

            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode], 422);
        }
        @unlink($file);

        return response()->json(['ok' => true, 'done' => true, 'path' => $r['path'] ?? '']);
    }

    private function forget(string $id): void
    {
        $ups = session('np-up', []);
        unset($ups[$id]);
        session(['np-up' => $ups]);
    }

    /** Dosya yöneticisinin hazırladığı tek kullanımlık indirme */
    public function download(string $token)
    {
        $downs = session('np-down', []);
        $d = $downs[$token] ?? null;
        abort_unless($d && preg_match('/^[a-f0-9]{32}$/', $token), 404);
        unset($downs[$token]);
        session(['np-down' => $downs]);
        $file = $this->spool('down').'/'.$token;
        abort_unless(is_file($file) && ! is_link($file), 404);

        return response()->download($file, $d['name'], ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'])
            ->deleteFileAfterSend();
    }

    /** Arka plan temizliği: yarım kalmış yüklemeler (zamanlanmış komuttan da çağrılabilir) */
    public static function sweep(): void
    {
        foreach (glob(self::spoolRoot().'/up/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 6 * 3600) {
                @unlink($f);
            }
        }
    }
}
