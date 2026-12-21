<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// NonePanel ürün desteği (karar #145): bu kurulumun yöneticisinin NonePanel sahibine açtığı talepler.
// Asıl kayıt noneserver.com'da; burada bağlantı (uzak kimlik + şifreli belirteç) ve son eşitlenen yazışma durur.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_tickets', function (Blueprint $t) {
            $t->id();
            $t->string('remote_id', 64)->unique();
            $t->text('token');                       // şifreli (Crypt)
            $t->string('subject', 150);
            $t->string('category', 20);
            $t->string('status', 20)->default('open'); // open | answered | closed
            $t->boolean('unread')->default(false);
            $t->json('messages')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_tickets');
    }
};
