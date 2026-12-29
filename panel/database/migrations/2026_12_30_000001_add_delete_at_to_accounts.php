<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Gecikmeli silme (0.1.7): API'den gelen silme isteği hesabı askıya alır, delete_at gelince silinir
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->timestamp('delete_at')->nullable()->after('expired_suspended');
            $t->string('delete_by', 120)->nullable()->after('delete_at');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropColumn(['delete_at', 'delete_by']);
        });
    }
};
