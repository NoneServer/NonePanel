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
        if (Auth::guard('customer')->check() && ! Auth::guard('web')->check()) {
            abort_if($m->internal || $m->ticket->account_id !== Auth::guard('customer')->id(), 404);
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
