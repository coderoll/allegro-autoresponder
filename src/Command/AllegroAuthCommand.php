<?php

namespace App\Command;

use App\Service\AllegroTokenManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(
    name: 'app:allegro:auth',
    description: 'Jednorazowa autoryzacja OAuth2 z Allegro',
)]
final class AllegroAuthCommand extends Command
{
    private const REDIRECT_URI = 'http://localhost:8000/callback';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly AllegroTokenManager $tokenManager,
        private readonly string $allegroClientId,
        private readonly string $allegroClientSecret,
        private readonly string $allegroAuthUrl,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Autoryzacja Allegro OAuth2');

        // Krok 1: Wyświetl URL autoryzacji
        $authUrl = sprintf(
            '%s/authorize?response_type=code&client_id=%s&redirect_uri=%s',
            $this->allegroAuthUrl,
            $this->allegroClientId,
            urlencode(self::REDIRECT_URI),
        );

        $io->section('Krok 1: Otwórz poniższy link w przeglądarce');
        $io->writeln("<href={$authUrl}>{$authUrl}</>");
        $io->newLine();

        // Krok 2: Poproś o kod autoryzacji
        $io->section('Krok 2: Po zalogowaniu skopiuj parametr "code" z URL-a');
        $io->note('Przeglądarka przekieruje na adres typu: http://localhost:8000/callback?code=TWOJ_KOD');

        $code = $io->ask('Wklej kod autoryzacji');

        if (empty($code)) {
            $io->error('Kod autoryzacji nie może być pusty.');
            return Command::FAILURE;
        }

        // Krok 3: Wymień kod na tokeny
        $io->section('Krok 3: Wymiana kodu na tokeny...');

        try {
            $response = $this->httpClient->request('POST', $this->allegroAuthUrl . '/token', [
                'headers' => [
                    'Authorization' => 'Basic ' . base64_encode($this->allegroClientId . ':' . $this->allegroClientSecret),
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'body' => [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => self::REDIRECT_URI,
                ],
            ]);

            $data = $response->toArray();

            $this->tokenManager->saveTokens(
                $data['access_token'],
                $data['refresh_token'],
                $data['expires_in'],
            );

            $io->success('Autoryzacja zakończona pomyślnie! Tokeny zapisane.');
            $io->note('Możesz teraz uruchomić: php bin/console app:autoresponder:run');

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $io->error('Błąd autoryzacji: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
