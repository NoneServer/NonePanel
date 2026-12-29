<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Müşteri paneli ayrımı (karar #158).
 *  - customer_tokens: müşteri oturum belirteçleri. Ön kapı (giriş/2FA) üretir, aracı her istekte doğrular.
 *    Ham belirteç yalnızca müşteri oturumunda durur; burada SHA-256 özeti. Müşteri sürecinin bu tabloya erişimi yoktur.
 *  - customer_cache(_locks): müşteri sürecinin kendi önbelleği (hız sınırları vb.); yönetici önbelleğine erişemez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_tokens')) {
            Schema::create('customer_tokens', function (Blueprint $t) {
                $t->id();
                $t->char('hash', 64)->unique();
                $t->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
                $t->unsignedBigInteger('impersonator_id')->nullable(); // yönetici "müşteri paneline gir"
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 300)->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('last_used_at')->nullable()->index();
                $t->timestamp('expires_at')->index();
            });
        }
        if (! Schema::hasTable('customer_cache')) {
            Schema::create('customer_cache', function (Blueprint $t) {
                $t->string('key')->primary();
                $t->mediumText('value');
                $t->bigInteger('expiration')->index();
            });
        }
        if (! Schema::hasTable('customer_cache_locks')) {
            Schema::create('customer_cache_locks', function (Blueprint $t) {
                $t->string('key')->primary();
                $t->string('owner');
                $t->bigInteger('expiration')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_tokens');
        Schema::dropIfExists('customer_cache');
        Schema::dropIfExists('customer_cache_locks');
    }
};
