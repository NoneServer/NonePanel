<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
use App\Services\Support;
use Illuminate\Support\Facades\Auth;

/**
 * Destek talebi eki (karar #116). Yönetici her eki; müşteri yalnızca kendi talebinin, iç not olmayan mesajının ekini indirir.
 * Resimler tarayıcıda açılır (sandbox CSP, nosniff); diğerleri indirilir.
 */
class SupportFileController extends Controller
{
    public function __invoke(int $message, string $file)
    {
        $m = SupportMessage::with('ticket')->findOrFail($message);
        // müşteri portu (ön kapı, karar #158): hesap oturumdaki belirteçten; yönetici portunda rota zaten yönetici girişli
        if (\App\Support\Panel::isUser()) {
            $t = \App\Services\CustomerTokens::resolve((string) session('np_ct'));
            abort_if(! $t || $m->internal || $m->ticket->account_id !== $t->account_id, 404);
        } elseif (! Auth::guard('web')->check()) {
            abort(404);
        }
        $meta = collect($m->attachments ?? [])->firstWhere('file', $file);
        $path = $meta ? Support::path($m->ticket, $file) : null;
        abort_unless($path, 404);
        $image = in_array($meta['mime'], ['image/png', 'image/jpeg', 'image/webp'], true);
        $headers = ['Content-Type' => $image ? $meta['mime'] : 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox", 'Cache-Control' => 'private, no-store'];

        return $image ? response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="'.addcslashes($meta['name'], '"\\').'"'])
            : response()->download($path, $meta['name'], $headers);
    }
}
