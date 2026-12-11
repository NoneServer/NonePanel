<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Alerts;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Kullanım süresi dolup tolerans süresi de geçen hesapları askıya alır (karar #54).
 * Zamanlayıcı saatte bir çalıştırır; süre uzatılınca panel hesabı kendisi açar.
 */
class ExpireAccounts extends Command
{
    protected $signature = 'accounts:expire {--dry-run : Yalnızca listele, askıya alma}';

    protected $description = 'Süresi dolan hesapları askıya alır';

    public function handle(NoneCore $core): int
    {
        $today = now()->startOfDay();
        $due = Account::query()
            ->where('status', 'active')->where('on_expire', 'suspend')->whereNotNull('expires_at')
            ->get()->filter(fn (Account $a) => $a->expires_at->copy()->addDays($a->grace_days)->lt($today));

        foreach ($due as $a) {
            $reason = __('Kullanım süresi doldu (:d)', ['d' => $a->expires_at->format('d.m.Y')]);
            if ($this->option('dry-run')) {
                $this->line("{$a->username}: {$reason}");

                continue;
            }
            try {
                $core->call('account.suspend', ['username' => $a->username, 'reason' => $reason], timeout: 120);
                $a->update(['status' => 'suspended', 'suspend_reason' => $reason, 'expired_suspended' => true]);
                Log::info("hesap süresi doldu, askıya alındı: {$a->username}");
                \App\Services\Alerts::raise('account_expired', "expired:{$a->username}:{$a->expires_at->toDateString()}",
                    Alerts::tr(':domain askıya alındı: kullanım süresi doldu', ['domain' => $a->domain]), Alerts::tr('Bitiş: :date, tolerans: :grace_days gün. Süreyi uzatınca hesap kendiliğinden açılır.', ['date' => Alerts::date($a->expires_at), 'grace_days' => $a->grace_days]), route('accounts.index', ['durum' => 'expiring']));
                $this->info(__(':username askıya alındı', ['username' => $a->username]));
            } catch (NoneCoreException $e) {
                Log::error("süresi dolan hesap askıya alınamadı: {$a->username}: {$e->getMessage()}");
                $this->error("{$a->username}: {$e->getMessage()}");
            }
        }
        $this->line(__(':n hesap işlendi', ['n' => $due->count()]));

        return self::SUCCESS;
    }
}
