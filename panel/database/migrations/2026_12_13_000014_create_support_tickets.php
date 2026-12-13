<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Destek talepleri (karar #116): müşteri → sunucu yöneticisi */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $t->string('subject', 150);
            $t->string('category', 12)->default('technical'); // technical | billing | general
            $t->string('priority', 8)->default('normal');     // low | normal | high
            $t->string('status', 10)->default('open');        // open (yönetici yanıtlamalı) | answered | closed
            $t->string('domain', 253)->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_reply_at')->nullable();
            $t->string('last_reply_by', 10)->nullable(); // customer | admin | system
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'last_reply_at']);
            $t->index(['account_id', 'updated_at']);
        });
        Schema::create('support_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $t->string('author_type', 10); // customer | admin | system
            $t->unsignedBigInteger('author_id')->nullable();
            $t->string('author_name', 120)->default('');
            $t->text('body');
            $t->json('attachments')->nullable(); // [{name, file, size, mime}]
            $t->boolean('internal')->default(false); // yalnızca yöneticiler görür
            $t->timestamps();
            $t->index(['ticket_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
