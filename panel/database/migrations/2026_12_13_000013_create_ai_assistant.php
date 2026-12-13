<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Yapay zekâ asistanı (karar #114): sohbetler; müşterinin kendi anahtarı hesap kaydında (şifreli) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 10); // admin | customer
            $t->unsignedBigInteger('owner_id');
            $t->string('title', 120)->default('');
            $t->string('provider', 20)->default('');
            $t->string('model', 120)->default('');
            $t->longText('messages');
            $t->json('pending')->nullable();
            $t->unsignedSmallInteger('steps')->default(0); // son kullanıcı mesajından beri model çağrısı
            $t->unsignedInteger('tokens_in')->default(0);
            $t->unsignedInteger('tokens_out')->default(0);
            $t->timestamps();
            $t->index(['owner_type', 'owner_id', 'updated_at']);
        });
        Schema::table('accounts', function (Blueprint $t) {
            $t->text('ai')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropColumn('ai');
        });
    }
};
