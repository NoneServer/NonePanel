<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Package;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * API'den silinmek üzere işaretlenen hesapları bekleme süresi dolunca siler (0.1.7).
 * Bekleme süresince yönetici hesabı listeden geri alabilir; dosyalar silinince de karantinada tutulur.
 */
class PurgeScheduledAccounts extends Command
{
    protected $signature = 'accounts:purge-scheduled {--dry-run : Yalnızca listele, silme}';

    protected $description = 'Bekleme süresi dolan, silinmek üzere işaretli hesapları siler';

    public function handle(NoneCore $core): int
    {
        $due = Account::whereNotNull('delete_at')->where('delete_at', '<=', now())->get();
        foreach ($due as $a) {
            if ($this->option('dry-run')) {
                $this->line("{$a->username}: {$a->delete_at}");

                continue;
            }
            try {
                $core->call('account.delete', ['username' => $a->username, 'confirm' => $a->username], timeout: 180);
                $a->delete();
                Package::where('custom_for', $a->username)->whereDoesntHave('accounts')->delete();
                Log::info("silinmek üzere işaretli hesap silindi: {$a->username} ({$a->delete_by})");
            } catch (NoneCoreException $e) {
                Log::error("işaretli hesap silinemedi: {$a->username}: {$e->getMessage()}");
                $this->error("{$a->username}: {$e->getMessage()}");
            }
        }
        $this->line(__(':n hesap işlendi', ['n' => $due->count()]));

        return self::SUCCESS;
    }
}
