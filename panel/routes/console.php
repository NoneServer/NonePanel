<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// NonePanel zamanlanmış işleri (systemd: nonepanel-scheduler.timer her dakika schedule:run çalıştırır)
Illuminate\Support\Facades\Schedule::command('accounts:expire')->hourly()->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('panel:scan')->everyTenMinutes()->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('support:maintain')->dailyAt('04:20')->withoutOverlapping(); // destek talepleri (#116)
Illuminate\Support\Facades\Schedule::command('webhooks:deliver')->everyMinute()->withoutOverlapping(10); // webhook yeniden denemeleri (0.1.4)
Illuminate\Support\Facades\Schedule::command('monitor:run')->everyMinute()->withoutOverlapping(5); // izleme (#123)
Illuminate\Support\Facades\Schedule::command('vendor-support:sync')->everyThirtyMinutes()->withoutOverlapping(); // NonePanel ürün desteği (#145)
