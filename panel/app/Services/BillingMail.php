<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Faturalama e-postaları (0.1.7): şablonlar Bildirimler → E-posta şablonlarında düzenlenir */
class BillingMail
{
    private static function send(Order $o, string $key, array $vars, ?string $url): void
    {
        $to = (string) ($o->customer['email'] ?? '');
        if ($to === '' || ! Alerts::mailConfigured()) {
            return;
        }
        try {
            Alerts::applyMailConfig();
            $vars += ['siparis_no' => $o->number, 'tutar' => Billing::money($o->total, $o->currency), 'paket' => $o->package_name,
                'alan_adi' => (string) ($o->domain ?? $o->account?->domain ?? ''), 'siparis_baglantisi' => Billing::orderUrl($o)];
            $r = \App\Support\Locale::using($o->account?->locale ?: \App\Support\Locale::default(), fn () => MailTemplates::render($key, $vars, $url));
            Mail::to($to)->send(new \App\Mail\NpMail($r));
        } catch (\Throwable $e) {
            Log::error("faturalama e-postası gönderilemedi ({$key}, {$o->number}): ".$e->getMessage());
        }
    }

    /** Sipariş alındı: sipariş bağlantısı (ödemeye devam, havale bilgileri) */
    public static function orderCreated(Order $o): void
    {
        self::send($o, 'customer_order', [], Billing::orderUrl($o));
    }

    /** Ödeme alındı: makbuz bağlantısı */
    public static function paymentReceived(Order $o): void
    {
        self::send($o, 'customer_payment', ['makbuz' => \App\Support\Panel::userPublicUrl('/satin-al/siparis/'.$o->token.'/makbuz')], Billing::orderUrl($o));
    }
}
