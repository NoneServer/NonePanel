<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('description', 200)->nullable();
            $table->unsignedInteger('disk_mb');
            $table->unsignedInteger('inodes');
            $table->unsignedSmallInteger('cpu_percent');
            $table->unsignedInteger('memory_mb');
            $table->unsignedSmallInteger('tasks');
            $table->unsignedSmallInteger('io_weight');
            $table->unsignedSmallInteger('fpm_children');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // Panelin kaydı; sistemdeki doğruluk kaynağı NoneCore'dur (/etc/nonepanel/accounts).
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('username', 16)->unique();
            $table->string('domain', 253)->unique();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('php', 5);
            $table->unsignedInteger('uid')->nullable();
            $table->string('status', 16)->default('active');
            $table->string('suspend_reason', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('packages')->insert([
            ['name' => 'Başlangıç', 'description' => 'Tek site, küçük trafik', 'disk_mb' => 2048, 'inodes' => 150000, 'cpu_percent' => 100, 'memory_mb' => 512, 'tasks' => 128, 'io_weight' => 100, 'fpm_children' => 10, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Profesyonel', 'description' => 'E-ticaret ve orta trafik', 'disk_mb' => 10240, 'inodes' => 400000, 'cpu_percent' => 200, 'memory_mb' => 1536, 'tasks' => 256, 'io_weight' => 200, 'fpm_children' => 25, 'is_default' => false, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Kurumsal', 'description' => 'Yoğun trafik, büyük veritabanı', 'disk_mb' => 40960, 'inodes' => 1500000, 'cpu_percent' => 400, 'memory_mb' => 4096, 'tasks' => 512, 'io_weight' => 400, 'fpm_children' => 60, 'is_default' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('packages');
    }
};
