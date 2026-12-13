<?php

namespace App\Console\Commands;

use App\Services\Support;
use Illuminate\Console\Command;

/** Destek talepleri bakımı (karar #116): uzun süredir yanıtsız "yanıtlandı" talepleri kapatır, artık ekleri siler */
class SupportMaintain extends Command
{
    protected $signature = 'support:maintain';

    protected $description = 'Destek taleplerini kendiliğinden kapatır ve silinmiş taleplerin eklerini temizler';

    public function handle(): int
    {
        [$closed, $removed] = Support::maintain();
        $this->info("kapatılan: {$closed}, temizlenen ek klasörü: {$removed}");

        return self::SUCCESS;
    }
}
