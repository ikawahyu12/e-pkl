<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('device_tokens')) {
            return;
        }

        Schema::table('device_tokens', function (Blueprint $table): void {
            if (! Schema::hasColumn('device_tokens', 'user_id')) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->constrained('users')
                    ->cascadeOnDelete();
            }

            if (! Schema::hasColumn('device_tokens', 'token')) {
                $table->string('token', 512)->nullable()->unique();
            }

            if (! Schema::hasColumn('device_tokens', 'platform')) {
                $table->string('platform', 20)->default('android');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('device_tokens')) {
            return;
        }

        Schema::table('device_tokens', function (Blueprint $table): void {
            if (Schema::hasColumn('device_tokens', 'user_id')) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            }

            if (Schema::hasColumn('device_tokens', 'token')) {
                $table->dropUnique(['token']);
                $table->dropColumn('token');
            }

            if (Schema::hasColumn('device_tokens', 'platform')) {
                $table->dropColumn('platform');
            }
        });
    }
};
