<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AllegroApiClient
{
    private const ACCEPT_HEADER = 'application/vnd.allegro.public.v1+json';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly AllegroTokenManager $tokenManager,
        private readonly string $allegroApiUrl,
    ) {}

    /**
     * Pobiera ostatnie wątki wiadomości.
     *
     * @return array Lista wątków
     */
    public function getThreads(int $limit = 5): array
    {
        $data = $this->request('GET', '/messaging/threads', [
            'query' => ['limit' => $limit],
        ]);

        return $data['threads'] ?? [];
    }

    /**
     * Pobiera wiadomości z danego wątku.
     *
     * @return array Lista wiadomości (najnowsze pierwsze)
     */
    public function getMessages(string $threadId): array
    {
        $data = $this->request('GET', "/messaging/threads/{$threadId}/messages");

        return $data['messages'] ?? [];
    }

    /**
     * Wysyła wiadomość w wątku.
     */
    public function sendMessage(string $threadId, string $text): void
    {
        $this->request('POST', "/messaging/threads/{$threadId}/messages", [
            'json' => [
                'text' => $text,
            ],
        ]);
    }

    private function request(string $method, string $endpoint, array $options = []): array
    {
        $token = $this->tokenManager->getAccessToken();

        $options['headers'] = array_merge($options['headers'] ?? [], [
            'Accept' => self::ACCEPT_HEADER,
            'Content-Type' => self::ACCEPT_HEADER,
            'Authorization' => 'Bearer ' . $token,
        ]);

        $response = $this->httpClient->request($method, $this->allegroApiUrl . $endpoint, $options);

        return $response->toArray();
    }
}
