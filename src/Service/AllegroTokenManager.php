<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AllegroTokenManager
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $allegroClientId,
        private readonly string $allegroClientSecret,
        private readonly string $allegroAuthUrl,
        private readonly string $tokenStoragePath,
    ) {}

    public function getAccessToken(): string
    {
        $tokens = $this->loadTokens();

        if ($tokens === null) {
            throw new \RuntimeException(
                'Brak zapisanych tokenów. Uruchom najpierw: php bin/console app:allegro:auth'
            );
        }

        if ($this->isExpired($tokens)) {
            $tokens = $this->refreshAccessToken($tokens['refresh_token']);
        }

        return $tokens['access_token'];
    }

    public function saveTokens(string $accessToken, string $refreshToken, int $expiresIn): void
    {
        $data = [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => time() + $expiresIn,
        ];

        $dir = dirname($this->tokenStoragePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($this->tokenStoragePath, json_encode($data, JSON_PRETTY_PRINT));
    }

    private function refreshAccessToken(string $refreshToken): array
    {
        $response = $this->httpClient->request('POST', $this->allegroAuthUrl . '/token', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($this->allegroClientId . ':' . $this->allegroClientSecret),
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'body' => [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ],
        ]);

        $data = $response->toArray();

        $this->saveTokens($data['access_token'], $data['refresh_token'], $data['expires_in']);

        return $this->loadTokens();
    }

    private function loadTokens(): ?array
    {
        if (!file_exists($this->tokenStoragePath)) {
            return null;
        }

        $content = file_get_contents($this->tokenStoragePath);
        $data = json_decode($content, true);

        if (!is_array($data) || !isset($data['access_token'], $data['refresh_token'], $data['expires_at'])) {
            return null;
        }

        return $data;
    }

    private function isExpired(array $tokens): bool
    {
        // Odśwież 5 minut przed wygaśnięciem
        return $tokens['expires_at'] <= time() + 300;
    }
}
