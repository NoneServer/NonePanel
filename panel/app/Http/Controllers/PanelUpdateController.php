<?php

namespace App\Http\Controllers;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Http\JsonResponse;

/**
 * NonePanel güncellemesi sürerken sayfanın yokladığı hafif durum (karar #126). Panel bu sırada yeniden
 * kurulduğu için Livewire yerine düz istek kullanılır; hata ya da bakım yanıtı "sürüyor" sayılır.
 */
class PanelUpdateController extends Controller
{
    public function status(NoneCore $core): JsonResponse
    {
        try {
            $r = $core->call('panel.update.job', timeout: 20);
        } catch (NoneCoreException) {
            return response()->json(['running' => true], 200, ['Cache-Control' => 'no-store']);
        }
        $j = $r['job'] ?? [];

        return response()->json([
            'running' => (bool) ($r['running'] ?? false),
            'phase' => $j['phase'] ?? '',
            'status' => $j['status'] ?? '',
            'kind' => $j['kind'] ?? '',
            'id' => $j['id'] ?? '',
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
