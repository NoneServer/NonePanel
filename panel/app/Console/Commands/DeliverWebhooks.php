<?php

namespace App\Console\Commands;

use App\Models\WebhookDelivery;
use App\Services\Webhooks;
use Illuminate\Console\Command;

/** webhooks:deliver — vakti gelen teslimleri yeniden dener, 30 günden eski kayıtları temizler (0.1.4) */
class DeliverWebhooks extends Command
{
    protected $signature = 'webhooks:deliver';

    protected $description = 'Bekleyen webhook teslimlerini dener';

    public function handle(): int
    {
        $n = 0;
        foreach (WebhookDelivery::with('webhook')->where('state', 'pending')->where('next_at', '<=', now())->orderBy('id')->limit(100)->get() as $d) {
            $n += (int) Webhooks::deliver($d);
        }
        WebhookDelivery::where('created_at', '<', now()->subDays(30))->delete();
        $this->line($n.' teslim');

        return self::SUCCESS;
    }
}
