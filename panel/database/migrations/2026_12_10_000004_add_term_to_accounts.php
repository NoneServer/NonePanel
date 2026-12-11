<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kullanım süresi (karar #54)
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('billing_cycle', 10)->default('none')->after('status');   // none | monthly | yearly | custom
            $table->date('starts_at')->nullable()->after('billing_cycle');
            $table->date('expires_at')->nullable()->index()->after('starts_at');
            $table->string('on_expire', 10)->default('suspend')->after('expires_at'); // warn | suspend
            $table->unsignedTinyInteger('grace_days')->default(3)->after('on_expire');
            $table->boolean('expired_suspended')->default(false)->after('grace_days'); // süre yüzünden askıya alındı: uzatılınca açılır
        });
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $t) => $t->dropColumn(['billing_cycle', 'starts_at', 'expires_at', 'on_expire', 'grace_days', 'expired_suspended']));
    }
};
