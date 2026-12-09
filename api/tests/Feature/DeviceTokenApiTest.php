<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeviceTokenApiTest extends TestCase
{
    private User $guruUser;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('nama')->unique();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->string('nama_tampilan');
            $table->string('status')->default('aktif');
            $table->boolean('wajib_ganti_password')->default(false);
            $table->timestamps();
        });
        Schema::create('guru', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('status_bimbingan')->default('aktif');
            $table->timestamps();
        });
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token', 512)->unique();
            $table->string('platform', 20)->default('android');
            $table->timestamps();
        });

        $role = Role::query()->create(['nama' => 'guru']);
        $this->guruUser = User::query()->forceCreate([
            'role_id' => $role->id,
            'nama_tampilan' => 'Guru Uji',
            'status' => 'aktif',
            'wajib_ganti_password' => false,
        ]);
        DB::table('guru')->insert([
            'user_id' => $this->guruUser->id,
            'status_bimbingan' => 'aktif',
        ]);

        $this->actingAs($this->guruUser, 'sanctum');
    }

    public function test_guru_can_register_and_remove_an_fcm_device_token(): void
    {
        $token = str_repeat('fcm-token-', 32);

        $this->postJson('/api/v1/guru/device-token', [
            'token' => $token,
            'platform' => 'android',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $this->guruUser->id,
            'token' => $token,
            'platform' => 'android',
        ]);

        $this->deleteJson('/api/v1/guru/device-token', [
            'token' => $token,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('device_tokens', ['token' => $token]);
    }

    public function test_unauthenticated_api_requests_return_json_instead_of_redirecting_to_login(): void
    {
        Auth::forgetGuards();

        $this->get('/api/v1/notifikasi')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Autentikasi diperlukan.');
    }
}
