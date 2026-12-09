<?php

namespace Tests\Feature;

use App\Services\FirebasePushService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebasePushServiceTest extends TestCase
{
    private string $credentialsPath;

    protected function tearDown(): void
    {
        if (isset($this->credentialsPath) && is_file($this->credentialsPath)) {
            unlink($this->credentialsPath);
        }

        parent::tearDown();
    }

    public function test_sends_push_messages_to_registered_tokens_using_fcm_http_v1(): void
    {
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertNotFalse($key);
        $privateKey = '';
        self::assertTrue(openssl_pkey_export($key, $privateKey));

        $credentialsPath = tempnam(sys_get_temp_dir(), 'epkl-firebase-');
        self::assertNotFalse($credentialsPath);
        $this->credentialsPath = $credentialsPath;
        self::assertNotFalse(file_put_contents($this->credentialsPath, json_encode([
            'client_email' => 'firebase-test@example.test',
            'private_key' => $privateKey,
            'project_id' => 'epkl-test',
        ], JSON_THROW_ON_ERROR)));
        config(['services.firebase.credentials' => $this->credentialsPath]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'test-access-token',
                'expires_in' => 3600,
            ]),
            'https://fcm.googleapis.com/v1/projects/epkl-test/messages:send' => Http::response([
                'name' => 'projects/epkl-test/messages/1',
            ]),
        ]);

        app(FirebasePushService::class)->sendToTokens(
            ['device-token-1', 'device-token-2'],
            'Jurnal baru',
            'Siswa mengirim jurnal.',
            [
                'type' => 'jurnal',
                'notification_id' => '15',
                'siswa_id' => '4',
                'route' => '/guru/notifikasi',
            ]
        );

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => str_ends_with(
            $request->url(),
            '/messages:send'
        ) && $request->hasHeader('Authorization', 'Bearer test-access-token')
            && $request['message']['notification']['title'] === 'Jurnal baru'
            && $request['message']['data']['type'] === 'jurnal');
    }
}
