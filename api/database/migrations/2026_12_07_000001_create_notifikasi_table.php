<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifikasi')) {
            return;
        }

        Schema::create('notifikasi', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('judul', 160);
            $table->text('pesan');
            $table->string('tipe', 32);
            $table->string('tautan', 500)->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], 'notifikasi_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
