<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 0.1.8: paket sınırlarında -1 = sınırsız (sütunlar işaretli tam sayı olur) ve siparişlerde
 * hata yerine geçmeyen uyarı notu (ör. "e-posta gönderilemedi": sipariş yine tamamlanmıştır).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->integer('disk_mb')->change();
            $t->integer('inodes')->change();
            $t->integer('cpu_percent')->change();
            $t->integer('memory_mb')->change();
            $t->integer('tasks')->change();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('notice', 500)->nullable()->after('error');
        });
        // 0.1.7'de tamamlanmış siparişlere yazılan uyarılar (ör. "Panelde SMTP ayarlanmamış") hata değil, not
        \Illuminate\Support\Facades\DB::table('orders')->where('status', 'completed')->whereNotNull('error')
            ->update(['notice' => \Illuminate\Support\Facades\DB::raw('error'), 'error' => null]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn('notice');
        });
    }
};
