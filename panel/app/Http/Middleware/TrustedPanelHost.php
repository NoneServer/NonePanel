<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Host başlığı denetimi (saldırı testi bulgusu): panel yönlendirme ve bağlantıları istekteki Host'tan
 * üretir; sahte Host ile kullanıcı başka bir adrese yönlendirilebilirdi. Yalnızca sunucunun kendi
 * adları ve IP'leri kabul edilir. Ek adlar: .env PANEL_HOSTS=panel.ornek.com,yonetim.ornek.com
 */
class TrustedPanelHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower(trim($request->getHost(), '[]'));
        if (! in_array($host, self::allowed(), true)) {
            abort(421, 'Misdirected Request');
        }

        return $next($request);
    }

    public static function allowed(): array
    {
        static $list = null;
        if ($list !== null) {
            return $list;
        }
        $list = ['localhost', '127.0.0.1', '::1'];
        if ($h = gethostname()) {
            $list[] = strtolower($h);
        }
        foreach (array_filter(array_map('trim', explode(',', (string) config('app.panel_hosts', '')))) as $h) {
            $list[] = strtolower($h);
        }
        foreach (@net_get_interfaces() ?: [] as $if) {
            foreach ($if['unicast'] ?? [] as $a) {
                if (! empty($a['address'])) {
                    $list[] = strtolower(explode('%', $a['address'])[0]);
                }
            }
        }

        return $list = array_values(array_unique($list));
    }
}
