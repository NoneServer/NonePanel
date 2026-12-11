<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // karar #24: paket varsayılanı + hesap bazında ezme (yalnızca farklı olan anahtarlar saklanır)
        Schema::table('packages', fn (Blueprint $t) => $t->json('features')->nullable()->after('php_versions'));
        Schema::table('accounts', fn (Blueprint $t) => $t->json('features')->nullable()->after('expired_suspended'));
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn('features'));
        Schema::table('accounts', fn (Blueprint $t) => $t->dropColumn('features'));
    }
};
