<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0.1.4: HMAC imzalı webhook'lar ve teslim kayıtları; API anahtarına dakikalık istek sınırı
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('url', 500);
            $t->text('secret'); // şifreli
            $t->json('events');
            $t->boolean('enabled')->default(true);
            $t->unsignedInteger('fails')->default(0); // art arda başarısız teslim
            $t->timestamp('last_at')->nullable();
            $t->smallInteger('last_status')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $t->uuid('uuid')->unique();
            $t->string('event', 60);
            $t->longText('payload');
            $t->string('state', 12)->default('pending'); // pending | ok | failed
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->smallInteger('status')->nullable();
            $t->string('error', 300)->nullable();
            $t->unsignedInteger('ms')->nullable();
            $t->timestamp('next_at')->nullable();
            $t->timestamps();
            $t->index(['state', 'next_at']);
        });
        Schema::table('api_tokens', function (Blueprint $t) {
            $t->unsignedSmallInteger('rate_limit')->nullable()->after('allowed_ips'); // dakikada; boş = 120
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhooks');
        Schema::table('api_tokens', fn (Blueprint $t) => $t->dropColumn('rate_limit'));
    }
};
