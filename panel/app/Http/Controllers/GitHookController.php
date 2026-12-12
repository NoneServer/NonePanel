<?php

namespace App\Http\Controllers;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Http\JsonResponse;

/**
 * Git webhook'u (karar #111): GitHub, GitLab, Bitbucket, Gitea… push olayında bu adresi çağırır.
 * Doğrulama NoneCore'da: adresteki gizli anahtar sabit zamanlı karşılaştırılır. Gövde okunmaz (sağlayıcıdan bağımsız).
 * Hatalı anahtar ile var olmayan yayın aynı yanıtı alır (ad sızdırılmaz).
 */
class GitHookController extends Controller
{
    public function __invoke(NoneCore $core, string $user, string $name, string $key): JsonResponse
    {
        if (! preg_match('/^[a-z][a-z0-9]{2,15}$/', $user) || ! preg_match('/^[a-z][a-z0-9-]{1,29}$/', $name) || ! preg_match('/^[a-f0-9]{48}$/', $key)) {
            return response()->json(['ok' => false], 404);
        }
        try {
            $r = $core->call('git.hook', ['username' => $user, 'name' => $name, 'key' => $key], timeout: 30);

            return response()->json(['ok' => true, 'status' => $r['status'] ?? 'started'], 202);
        } catch (NoneCoreException $e) {
            return response()->json(['ok' => false], $e->errorCode === 'not_found' ? 404 : 409);
        }
    }
}
