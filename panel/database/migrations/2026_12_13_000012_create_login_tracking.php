<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Panel oturumları ve giriş bildirimleri (karar #104)
return new class extends Migration
{
    public function up(): void
    {
        // müşteri paneli oturumları ayrı tabloda: user_id iki panelde farklı modellere (User / Account) karşılık gelir
        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->string('panel', 8); // root | user
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name', 190)->nullable(); // denenen e-posta / kullanıcı adı
            $table->string('ip', 45);
            $table->string('user_agent', 300)->nullable();
            $table->string('result', 16); // ok | failed | 2fa_failed
            $table->boolean('new_device')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['panel', 'user_id', 'created_at']);
            $table->index('created_at');
        });
        Schema::create('login_devices', function (Blueprint $table) {
            $table->id();
            $table->string('panel', 8);
            $table->unsignedBigInteger('user_id');
            $table->char('token_hash', 64);
            $table->string('user_agent', 300)->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('first_seen')->useCurrent();
            $table->timestamp('last_seen')->useCurrent();
            $table->unique(['panel', 'user_id', 'token_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_devices');
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('customer_sessions');
    }
};
