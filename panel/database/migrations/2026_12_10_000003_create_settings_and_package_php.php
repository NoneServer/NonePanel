<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Panel ayarları (anahtar → JSON değer): varsayılan PHP sürümü, ileride görünüm vb.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Paketin müşteriye açtığı PHP sürümleri. null = sunucuda kurulu tüm sürümler (karar #31)
        Schema::table('packages', function (Blueprint $table) {
            $table->json('php_versions')->nullable()->after('fpm_children');
        });
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn('php_versions'));
        Schema::dropIfExists('settings');
    }
};
