<?php

namespace App\Services;

use App\Mail\NpMail;
use App\Models\Account;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Support\Panel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Destek talepleri (karar #116): müşteri panelinden sunucu yöneticisine.
 * Durum: open (yönetici yanıtlamalı) → answered (müşteri yanıtlamalı) → closed. Müşteri yazınca open olur (kapalıysa
 * yeniden açılır); yönetici yanıtlayınca answered; iç not durumu değiştirmez ve müşteriye hiçbir yoldan gösterilmez.
 * Ekler panelin depolamasında (public değil), yalnızca talebin sahibi ve yöneticiler indirir.
 */
final class Support
{
    public const MAX_FILES = 3;
    public const MAX_KB = 5120;
    /** uzantı → kabul edilen gerçek MIME türleri (finfo ile içerikten) */
    public const TYPES = [
        'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf'], 'txt' => ['text/plain'], 'log' => ['text/plain'],
    ];
    public const AUTOCLOSE_DAYS = 7;

    public static function disk()
    {
        return Storage::disk('local');
    }

    /** Laravel doğrulama kuralı (Livewire yüklemeleri için) */
    public static function fileRules(): array
    {
        return ['files' => ['array', 'max:'.self::MAX_FILES], 'files.*' => ['file', 'max:'.self::MAX_KB, 'mimes:'.implode(',', array_keys(self::TYPES))]];
    }

    /** Ekleri doğrular ve saklar; içerik türü uzantıyla uyuşmayan dosya reddedilir */
    public static function storeFiles(SupportTicket $t, array $files): array
    {
        $out = [];
        foreach (array_slice($files, 0, self::MAX_FILES) as $f) {
            if (! $f instanceof UploadedFile) {
                continue;
            }
            $ext = strtolower($f->getClientOriginalExtension());
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f->getRealPath()) ?: '';
            if (! isset(self::TYPES[$ext]) || ! in_array($mime, self::TYPES[$ext], true) || $f->getSize() > self::MAX_KB * 1024) {
                throw new \InvalidArgumentException(__(':n kabul edilmedi: yalnızca PNG, JPG, WebP, PDF, TXT ve LOG; en fazla :k MB.', ['n' => Str::limit($f->getClientOriginalName(), 40), 'k' => self::MAX_KB / 1024]));
            }
            $file = Str::random(32).'.'.$ext;
            self::disk()->putFileAs('support/'.$t->id, $f, $file);
            $name = preg_replace('/[^\pL\pN ._()-]+/u', '_', Str::limit($f->getClientOriginalName(), 100, '')) ?: $file;
            $out[] = ['name' => $name, 'file' => $file, 'size' => (int) $f->getSize(), 'mime' => $mime];
        }

        return $out;
    }

    public static function path(SupportTicket $t, string $file): ?string
    {
        if (! preg_match('/^[A-Za-z0-9]{32}\.[a-z]{3,4}$/', $file)) {
            return null;
        }
        $p = 'support/'.$t->id.'/'.$file;

        return self::disk()->exists($p) ? self::disk()->path($p) : null;
    }

    public static function open(Account $a, array $data, array $files): SupportTicket
    {
        return DB::transaction(function () use ($a, $data, $files) {
            $t = SupportTicket::create(['account_id' => $a->id, 'subject' => $data['subject'], 'category' => $data['category'],
                'priority' => $data['priority'], 'domain' => $data['domain'] ?: null, 'status' => 'open', 'last_reply_at' => now(), 'last_reply_by' => 'customer']);
            $m = SupportMessage::create(['ticket_id' => $t->id, 'author_type' => 'customer', 'author_id' => $a->id, 'author_name' => $a->username,
                'body' => $data['body'], 'attachments' => self::storeFiles($t, $files) ?: null]);
            self::afterCommit(fn () => self::notifyAdmins($t, $m, true));

            return $t;
        });
    }

    /**
     * @param  string  $by  customer | admin
     */
    public static function reply(SupportTicket $t, string $by, int $authorId, string $authorName, string $body, array $files, bool $internal = false): SupportMessage
    {
        return DB::transaction(function () use ($t, $by, $authorId, $authorName, $body, $files, $internal) {
            $internal = $internal && $by === 'admin';
            $m = SupportMessage::create(['ticket_id' => $t->id, 'author_type' => $by, 'author_id' => $authorId, 'author_name' => $authorName,
                'body' => $body, 'attachments' => self::storeFiles($t, $files) ?: null, 'internal' => $internal]);
            if (! $internal) {
                $t->status = $by === 'customer' ? 'open' : 'answered';
                $t->closed_at = null;
                $t->last_reply_at = now();
                $t->last_reply_by = $by;
            }
            $t->save();
            if (! $internal) {
                self::afterCommit(fn () => $by === 'customer' ? self::notifyAdmins($t, $m, false) : self::notifyCustomer($t, $m));
            }

            return $m;
        });
    }

    public static function setStatus(SupportTicket $t, string $status, string $by, string $name): void
    {
        if (! isset(SupportTicket::STATUSES[$status]) || $t->status === $status) {
            return;
        }
        $t->status = $status;
        $t->closed_at = $status === 'closed' ? now() : null;
        $t->save();
        $text = match ($status) {
            'closed' => __(':n talebi kapattı.', ['n' => $name]),
            default => __(':n talebi yeniden açtı.', ['n' => $name]),
        };
        SupportMessage::create(['ticket_id' => $t->id, 'author_type' => 'system', 'author_name' => $name, 'body' => $text]);
        self::forgetCount();
    }

    // ------------------------------------------------------------------ bildirimler

    private static function afterCommit(callable $fn): void
    {
        self::forgetCount();
        DB::afterCommit(fn () => \Illuminate\Support\defer(function () use ($fn) {
            try {
                $fn();
            } catch (\Throwable $e) {
                Log::error('destek bildirimi gönderilemedi: '.$e->getMessage());
            }
        }));
    }

    private static function notifyAdmins(SupportTicket $t, SupportMessage $m, bool $new): void
    {
        $acct = $t->account?->username ?? '?';
        Alerts::raise($new ? 'ticket_new' : 'ticket_reply', 'ticket:'.$t->id.':'.$m->id,
            $new ? Alerts::tr('Yeni destek talebi :no: :s', ['no' => $t->number(), 's' => $t->subject])
                : Alerts::tr('Destek talebine yanıt :no: :s', ['no' => $t->number(), 's' => $t->subject]),
            Alerts::tr(':a hesabı yazdı: :m', ['a' => $acct, 'm' => Str::limit(preg_replace('/\s+/', ' ', $m->body), 300)]),
            Panel::rootUrl('/destek?talep='.$t->id)); // müşteri portunda root rotaları yok
    }

    private static function notifyCustomer(SupportTicket $t, SupportMessage $m): void
    {
        $a = $t->account;
        if (! $a || ! filter_var($a->email, FILTER_VALIDATE_EMAIL) || ! Alerts::mailConfigured()) {
            return;
        }
        Alerts::applyMailConfig();
        $r = MailTemplates::render('customer_ticket_reply', ['alan_adi' => $a->domain, 'talep_no' => $t->number(), 'konu' => $t->subject,
            'mesaj' => Str::limit($m->body, 2000)], Panel::userUrl('/destek?talep='.$t->id));
        Mail::to($a->email)->send(new NpMail($r));
    }

    // ------------------------------------------------------------------ sayaç ve bakım

    public static function openCount(): int
    {
        return (int) Cache::remember('np.support.open', 60, fn () => SupportTicket::where('status', 'open')->count());
    }

    public static function forgetCount(): void
    {
        Cache::forget('np.support.open');
    }

    /** Yanıtlanmış ve AUTOCLOSE_DAYS gündür ses çıkmayan talepleri kapatır; silinmiş taleplerin eklerini temizler */
    public static function maintain(): array
    {
        $closed = 0;
        SupportTicket::where('status', 'answered')->where('last_reply_at', '<', now()->subDays(self::AUTOCLOSE_DAYS))->each(function ($t) use (&$closed) {
            $t->status = 'closed';
            $t->closed_at = now();
            $t->save();
            SupportMessage::create(['ticket_id' => $t->id, 'author_type' => 'system', 'author_name' => 'NonePanel',
                'body' => __(':d gündür yanıt gelmediği için talep kendiliğinden kapatıldı. Yazarsan yeniden açılır.', ['d' => self::AUTOCLOSE_DAYS])]);
            $closed++;
        });
        $removed = 0;
        $ids = SupportTicket::pluck('id')->map(fn ($i) => (string) $i)->all();
        foreach (self::disk()->directories('support') as $dir) {
            if (! in_array(basename($dir), $ids, true)) {
                self::disk()->deleteDirectory($dir);
                $removed++;
            }
        }
        self::forgetCount();

        return [$closed, $removed];
    }
}
