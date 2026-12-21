<?php

namespace App\Console\Commands;

use App\Models\VendorTicket;
use App\Services\Alerts;
use App\Services\VendorSupport;
use Illuminate\Console\Command;

/** Açık NonePanel destek taleplerinin yanıtlarını çeker; yeni yanıt gelince yöneticilere bildirim (karar #145) */
class VendorSupportSync extends Command
{
    protected $signature = 'vendor-support:sync';

    protected $description = 'NonePanel ürün desteği yanıtlarını eşitler';

    public function handle(): int
    {
        foreach (VendorTicket::where('status', '!=', 'closed')->get() as $t) {
            try {
                if (VendorSupport::sync($t)) {
                    Alerts::raise('vendor_reply', 'vendor:'.$t->id.':'.count($t->messages ?? []), Alerts::tr('NonePanel desteğinden yanıt: :s', ['s' => $t->subject]),
                        Alerts::tr('NonePanel ekibi destek talebini yanıtladı.'), \App\Support\Panel::rootUrl('/nonepanel-destek?talep='.$t->id));
                }
            } catch (\Throwable $e) {
                $this->warn($t->remote_id.': '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
