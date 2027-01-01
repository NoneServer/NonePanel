<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Faturalama e-postaları (0.1.7): şablonlar Bildirimler → E-posta şablonlarında düzenlenir */
class BillingMail
{
    /** Gönderir; gönderilemezse siparişe yazılacak kısa notu döner (null = gitti ya da gönderilecek adres yok) */
    private static function send(Order $o, string $key, array $vars, ?string $url): ?string
    {
        $to = (string) ($o->customer['email'] ?? '');
        if ($to === '') {
            return null;
        }
        if (! Alerts::mailConfigured()) {
            return __('Müşteriye e-posta gönderilmedi: panelde SMTP ayarlı değil (Bildirimler → E-posta).');
        }
        try {
            Alerts::applyMailConfig();
            $vars += ['siparis_no' => $o->number, 'tutar' => Billing::money($o->total, $o->currency), 'paket' => $o->package_name,
                'alan_adi' => (string) ($o->domain ?? $o->account?->domain ?? ''), 'siparis_baglantisi' => Billing::orderUrl($o)];
            $r = \App\Support\Locale::using($o->account?->locale ?: \App\Support\Locale::default(), fn () => MailTemplates::render($key, $vars, $url));
            Mail::to($to)->send(new \App\Mail\NpMail($r));

            return null;
        } catch (\Throwable $e) {
            Log::error("faturalama e-postası gönderilemedi ({$key}, {$o->number}): ".$e->getMessage());

            return __('Müşteriye e-posta gönderilemedi: :e', ['e' => mb_substr($e->getMessage(), 0, 160)]);
        }
    }

    /** Sipariş alındı: sipariş bağlantısı (ödemeye devam, havale bilgileri) */
    public static function orderCreated(Order $o): void
    {
        Billing::note($o, self::send($o, 'customer_order', [], Billing::orderUrl($o)));
    }

    /** Ödeme alındı: makbuz bağlantısı */
    public static function paymentReceived(Order $o): ?string
    {
        return self::send($o, 'customer_payment', ['makbuz' => \App\Support\Panel::userPublicUrl('/satin-al/siparis/'.$o->token.'/makbuz')], Billing::orderUrl($o));
    }
}
