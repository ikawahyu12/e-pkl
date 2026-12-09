<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

class FirebasePushService
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const MESSAGING_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string>  $data
     */
    public function sendToTokens(
        array $tokens,
        string $title,
        string $body,
        array $data
    ): void {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if ($tokens === []) {
            return;
        }

        $credentials = $this->loadCredentials();
        $accessToken = $this->createAccessToken($credentials);
        $projectId = $credentials['project_id'];
        $url = 'https://fcm.googleapis.com/v1/projects/'
            .rawurlencode($projectId)
            .'/messages:send';
        $failures = [];

        foreach ($tokens as $token) {
            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->timeout(15)
                ->post($url, [
                    'message' => [
                        'token' => $token,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => $data,
                        'android' => [
                            'priority' => 'HIGH',
                            'notification' => [
                                'channel_id' => 'epkl_notification_channel',
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                $failures[] = $response->status();
            }
        }

        if ($failures !== []) {
            throw new RuntimeException(
                'Firebase rejected push delivery for '.count($failures).' device(s); HTTP statuses: '
                .implode(', ', $failures).'.'
            );
        }
    }

    /**
     * @return array{client_email: string, private_key: string, project_id: string}
     */
    private function loadCredentials(): array
    {
        $path = config('services.firebase.credentials');
        if (! is_string($path) || trim($path) === '' || ! is_readable($path)) {
            throw new RuntimeException(
                'Firebase service-account file is not configured or is unreadable.'
            );
        }

        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException('Firebase service-account file could not be read.');
        }

        try {
            $credentials = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Firebase service-account file contains invalid JSON.',
                previous: $exception
            );
        }

        if (! is_array($credentials)) {
            throw new RuntimeException(
                'Firebase service-account file must contain a JSON object.'
            );
        }

        foreach (['client_email', 'private_key', 'project_id'] as $required) {
            if (! is_string($credentials[$required] ?? null) || $credentials[$required] === '') {
                throw new RuntimeException(
                    "Firebase service-account file is missing {$required}."
                );
            }
        }

        return $credentials;
    }

    /**
     * @param  array{client_email: string, private_key: string, project_id: string}  $credentials
     */
    private function createAccessToken(array $credentials): string
    {
        $issuedAt = time();
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => self::MESSAGING_SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsignedToken = $header.'.'.$claims;
        $privateKey = openssl_pkey_get_private($credentials['private_key']);

        if ($privateKey === false
            || ! openssl_sign($unsignedToken, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Firebase service-account private key is invalid.');
        }

        $assertion = $unsignedToken.'.'.$this->base64UrlEncode($signature);
        $response = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException(
                'Google OAuth rejected Firebase service-account authentication (HTTP '
                .$response->status().').'
            );
        }

        return $response->json('access_token');
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
