<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotificationMigrationsTest extends TestCase
{
    public function test_notification_and_device_token_migrations_create_required_columns(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });

        $notificationMigration = require database_path(
            'migrations/2026_12_07_000001_create_notifikasi_table.php'
        );
        $deviceTokenMigration = require database_path(
            'migrations/2026_12_07_000002_complete_device_tokens_table.php'
        );

        $notificationMigration->up();
        $deviceTokenMigration->up();

        self::assertTrue(Schema::hasColumns('notifikasi', [
            'user_id',
            'judul',
            'pesan',
            'tipe',
            'tautan',
            'dibaca_at',
            'created_at',
        ]));
        self::assertTrue(Schema::hasColumns('device_tokens', [
            'user_id',
            'token',
            'platform',
        ]));
    }
}
