<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Faturalama (0.1.7): paket fiyatları (kuruş/cent olarak), siparişler
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->boolean('for_sale')->default(false)->after('is_default');
            $t->unsignedBigInteger('price_monthly')->nullable()->after('for_sale');
            $t->unsignedBigInteger('price_yearly')->nullable()->after('price_monthly');
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 24)->unique();
            $t->string('token', 64)->unique();       // müşterinin sipariş sayfası (tahmin edilemez)
            $t->string('kind', 10);                  // new | renew
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $t->string('package_name', 64);
            $t->string('period', 10);                // monthly | yearly
            $t->string('domain', 253)->nullable();
            $t->json('customer');                    // ad, e-posta, telefon, adres, şehir, ülke, TC/VKN, vergi dairesi
            $t->unsignedBigInteger('net');           // kuruş
            $t->unsignedSmallInteger('vat_rate');    // yüzde × 100 (20 = 2000)
            $t->unsignedBigInteger('vat');
            $t->unsignedBigInteger('total');
            $t->char('currency', 3);
            $t->string('status', 16)->default('pending')->index(); // pending | paid | completed | failed | cancelled
            $t->string('method', 12)->nullable();    // iyzico | paytr | stripe | bank
            $t->string('provider_ref', 120)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('terms_accepted_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('error', 500)->nullable();
            $t->string('source', 12)->default('shop'); // shop | panel | api | admin
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::table('packages', function (Blueprint $t) {
            $t->dropColumn(['for_sale', 'price_monthly', 'price_yearly']);
        });
    }
};
