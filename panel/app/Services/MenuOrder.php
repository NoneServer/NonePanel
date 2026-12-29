<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Menü sırası (karar #134): yönetici ve müşteri kendi menüsünü sıralar; yönetici müşteri menüsünün varsayılan sırasını belirler.
 * Sıra ['top' => [anahtar...], 'sub' => [grup anahtarı => [alt öğe kimliği...]]]. Listede olmayan (yeni eklenmiş) öğeler
 * yapılandırmadaki yerlerine göre sona eklenir; artık olmayan anahtarlar yok sayılır.
 */
class MenuOrder
{
    public static function childId(array|string $c): string
    {
        return is_array($c) ? ($c['route'] ?? $c['label']) : $c;
    }

    public static function key(string $scope, ?int $id = null): string
    {
        return match ($scope) {
            'root' => 'menu_order.root.'.$id,
            'customer' => 'menu_order.customer.'.$id,
            default => 'menu_order.customer_default',
        };
    }

    /** Kayıtlı sıra (yoksa null) */
    public static function get(string $scope, ?int $id = null): ?array
    {
        $v = Setting::get(self::key($scope, $id));

        return is_array($v) ? $v : null;
    }

    public static function put(string $scope, ?int $id, ?array $order): void
    {
        // müşteri sürecinde (karar #158): yalnızca kendi menüsü, aracı üzerinden
        if (\App\Support\Panel::isCustomerPool()) {
            if ($scope === 'customer') {
                Broker::call('prefs.set', ['key' => 'menu', 'value' => $order], 15);
            }

            return;
        }
        if ($order === null) {
            Setting::where('key', self::key($scope, $id))->delete();
            \Illuminate\Support\Facades\Cache::forget('setting.'.self::key($scope, $id));

            return;
        }
        Setting::put(self::key($scope, $id), $order);
    }

    public static function apply(array $menu, ?array $order): array
    {
        if (! $order) {
            return $menu;
        }
        $pos = array_flip(array_values(array_filter((array) ($order['top'] ?? []), 'is_string')));
        $sorted = self::sortBy($menu, fn ($i) => $i['key'], $pos);
        foreach ($sorted as &$item) {
            if (! empty($item['children']) && isset($order['sub'][$item['key']]) && is_array($order['sub'][$item['key']])) {
                $cp = array_flip(array_values(array_filter($order['sub'][$item['key']], 'is_string')));
                $item['children'] = self::sortBy($item['children'], fn ($c) => self::childId($c), $cp);
            }
        }

        return $sorted;
    }

    private static function sortBy(array $list, callable $id, array $pos): array
    {
        $n = count($pos);
        $idx = [];
        foreach (array_values($list) as $i => $it) {
            $idx[] = [$pos[$id($it)] ?? ($n + $i), $i, $it];
        }
        usort($idx, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn ($x) => $x[2], $idx);
    }

    /** Yönetici menüsü (giriş yapan yöneticinin sırası) */
    public static function root(): array
    {
        return self::apply(config('menu'), self::get('root', auth('web')->id()));
    }

    /** Müşteri menüsü: kendi sırası, yoksa yöneticinin varsayılanı */
    public static function customer(?int $accountId): array
    {
        return self::apply(config('menu-user'), self::get('customer', $accountId) ?? self::get('customer_default'));
    }

    /** Sıralama düzenleyicisi için düz liste */
    public static function editable(array $menu): array
    {
        return array_values(array_map(fn ($i) => [
            'key' => $i['key'], 'label' => __($i['label']), 'icon' => $i['icon'] ?? 'list',
            'children' => array_values(array_map(fn ($c) => ['id' => self::childId($c), 'label' => __(is_array($c) ? $c['label'] : $c)], $i['children'] ?? [])),
        ], $menu));
    }

    /** Panelden gelen sırayı doğrular (yalnızca bilinen anahtarlar) */
    public static function clean(array $menu, mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $keys = array_column($menu, 'key');
        $top = array_values(array_unique(array_filter((array) ($raw['top'] ?? []), fn ($k) => is_string($k) && in_array($k, $keys, true))));
        $sub = [];
        foreach ($menu as $i) {
            if (empty($i['children']) || ! isset($raw['sub'][$i['key']]) || ! is_array($raw['sub'][$i['key']])) {
                continue;
            }
            $ids = array_map(fn ($c) => self::childId($c), $i['children']);
            $sub[$i['key']] = array_values(array_unique(array_filter($raw['sub'][$i['key']], fn ($k) => is_string($k) && in_array($k, $ids, true))));
        }

        return ['top' => $top, 'sub' => $sub];
    }
}
