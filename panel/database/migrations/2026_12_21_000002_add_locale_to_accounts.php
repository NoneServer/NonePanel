<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Müşteri panelinin dil seçimi hesaba kaydedilir (boş = panelin varsayılanı)
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('accounts', 'locale')) {
            Schema::table('accounts', fn (Blueprint $t) => $t->string('locale', 5)->nullable()->after('domain'));
        }
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $t) => $t->dropColumn('locale'));
    }
};
