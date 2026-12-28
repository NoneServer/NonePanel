<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Müşterinin talebi en son ne zaman açıp okuduğu: menüdeki "yeni yanıt" sayacı okununca söner
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->timestamp('customer_seen_at')->nullable()->after('last_reply_by');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->dropColumn('customer_seen_at');
        });
    }
};
