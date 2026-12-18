<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Site erişilebilirlik denetimleri (karar #123) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitors', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('url', 500);
            $t->string('keyword', 200)->nullable();
            $t->unsignedSmallInteger('interval_min')->default(1); // 1 | 5 | 15
            $t->unsignedSmallInteger('timeout')->default(10);
            $t->boolean('insecure')->default(false);
            $t->boolean('enabled')->default(true);
            $t->string('status', 8)->default('unknown'); // up | down | unknown
            $t->unsignedSmallInteger('fails')->default(0);
            $t->timestamp('since')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->unsignedInteger('last_ms')->nullable();
            $t->unsignedSmallInteger('last_code')->nullable();
            $t->string('last_error', 16)->nullable();
            $t->string('last_detail', 300)->nullable();
            $t->smallInteger('cert_days')->nullable();
            $t->timestamps();
        });
        Schema::create('monitor_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $t->timestamp('at');
            $t->boolean('ok');
            $t->unsignedInteger('ms')->nullable();
            $t->unsignedSmallInteger('code')->nullable();
            $t->index(['monitor_id', 'at']);
            $t->index('at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_checks');
        Schema::dropIfExists('monitors');
    }
};
