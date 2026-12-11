<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Paketin İngilizce adı ve açıklaması (boşsa Türkçesi gösterilir).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->string('name_en', 64)->nullable()->after('name');
            $t->string('description_en', 200)->nullable()->after('description');
        });

        // kurulumla gelen varsayılan paketler (adı/açıklaması değiştirilmemişse)
        foreach ([
            ['Başlangıç', 'Tek site, küçük trafik', 'Starter', 'Single site, low traffic'],
            ['Profesyonel', 'E-ticaret ve orta trafik', 'Professional', 'E-commerce and medium traffic'],
            ['Kurumsal', 'Yoğun trafik, büyük veritabanı', 'Enterprise', 'Heavy traffic, large database'],
        ] as [$tr, $trd, $en, $end]) {
            DB::table('packages')->where('name', $tr)->whereNull('name_en')->update(['name_en' => $en]);
            DB::table('packages')->where('description', $trd)->whereNull('description_en')->update(['description_en' => $end]);
        }
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn(['name_en', 'description_en']));
    }
};
