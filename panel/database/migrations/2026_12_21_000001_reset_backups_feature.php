<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "Yedek tutma (gün)" özelliği (karar #136) önceden uygulanmıyordu ve paketlere varsayılan 7 yazılmıştı. Artık
// uygulandığı için o değer genel saklama kuralını (haftalık/aylık yedekler) beklenmedik biçimde kısaltırdı:
// kayıtlı değerler 0'a (yalnızca genel kural) çekilir; yönetici isterse paketten yeniden belirler.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['packages', 'accounts'] as $t) {
            foreach (DB::table($t)->whereNotNull('features')->get(['id', 'features']) as $r) {
                $f = json_decode((string) $r->features, true);
                if (is_array($f) && array_key_exists('backups', $f)) {
                    if ($t === 'packages') {
                        $f['backups'] = 0;
                    } else {
                        unset($f['backups']);
                    }
                    DB::table($t)->where('id', $r->id)->update(['features' => json_encode($f)]);
                }
            }
        }
    }

    public function down(): void {}
};
