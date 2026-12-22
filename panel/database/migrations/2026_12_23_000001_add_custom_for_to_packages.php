<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hesaba özel sınırlar: paket seçmeden açılan hesabın kendi (listelerde görünmeyen) paketi.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->string('custom_for', 16)->nullable()->index()->after('is_default');
        });
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn('custom_for'));
    }
};
