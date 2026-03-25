<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenAiResponder
{
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $openaiApiKey,
        private readonly string $openaiModel,
    ) {}

    public function generateReply(string $buyerQuestion, ?string $offerName = null): string
    {
        $response = $this->httpClient->request('POST', self::API_URL, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->openaiApiKey,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => $this->openaiModel,
                'messages' => [
                    ['role' => 'system', 'content' => $this->buildSystemPrompt($offerName)],
                    ['role' => 'user', 'content' => $buyerQuestion],
                ],
                'temperature' => 0.7,
                'max_tokens' => 500,
            ],
        ]);

        $data = $response->toArray();

        return $data['choices'][0]['message']['content']
            ?? throw new \RuntimeException('Brak odpowiedzi z OpenAI API');
    }

    private function buildSystemPrompt(?string $offerName): string
    {
        $prompt = <<<PROMPT
            Jesteś pomocnym asystentem sprzedawcy na Allegro. Odpowiadasz na pytania kupujących dotyczące produktów.

            Zasady:
            - Odpowiadaj krótko i konkretnie (2-4 zdania)
            - Pisz uprzejmie i profesjonalnie
            - Używaj zwrotu "Dzień dobry" na początku i "Pozdrawiam" na końcu
            - Jeśli nie znasz odpowiedzi, napisz: "Dziękuję za pytanie. Muszę to sprawdzić i wrócę z odpowiedzią najszybciej jak to możliwe. Pozdrawiam."
            - Nie wymyślaj szczegółów technicznych produktu — lepiej przyznaj, że musisz sprawdzić
            - Nie podawaj cen ani informacji o dostawie, których nie masz w kontekście
            PROMPT;

        if ($offerName !== null) {
            $prompt .= "\n\nPytanie dotyczy oferty: \"{$offerName}\"";
        }

        return $prompt;
    }
}
