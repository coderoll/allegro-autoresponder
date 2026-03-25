<?php

namespace App\Command;

use App\Service\AllegroApiClient;
use App\Service\OpenAiResponder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:autoresponder:run',
    description: 'Odpowiada na ostatnie pytania kupujących na Allegro za pomocą AI',
)]
final class AutoresponderCommand extends Command
{
    public function __construct(
        private readonly AllegroApiClient $allegroApi,
        private readonly OpenAiResponder $openAiResponder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Allegro Autoresponder AI');

        try {
            $threads = $this->allegroApi->getThreads(limit: 5);
        } catch (\Throwable $e) {
            $io->error('Nie udało się pobrać wątków: ' . $e->getMessage());
            return Command::FAILURE;
        }

        if (empty($threads)) {
            $io->info('Brak wątków do przetworzenia.');
            return Command::SUCCESS;
        }

        $replied = 0;
        $skipped = 0;

        foreach ($threads as $thread) {
            $threadId = $thread['id'];
            $offerName = $thread['offer']['name'] ?? null;
            $interlocutor = $thread['interlocutor']['login'] ?? 'nieznany';

            $io->section("Wątek: {$interlocutor}" . ($offerName ? " — {$offerName}" : ''));

            try {
                $messages = $this->allegroApi->getMessages($threadId);
            } catch (\Throwable $e) {
                $io->warning("Nie udało się pobrać wiadomości: {$e->getMessage()}");
                $skipped++;
                continue;
            }

            if (empty($messages)) {
                $io->note('Brak wiadomości w wątku.');
                $skipped++;
                continue;
            }

            // Ostatnia wiadomość (API zwraca najnowsze pierwsze)
            $lastMessage = $messages[0];
            $isFromBuyer = $lastMessage['author']['isInterlocutor'] ?? false;

            if (!$isFromBuyer) {
                $io->note('Ostatnia wiadomość od sprzedawcy — pomijam.');
                $skipped++;
                continue;
            }

            $buyerQuestion = $lastMessage['text'] ?? '';

            if (empty($buyerQuestion)) {
                $io->note('Pusta wiadomość — pomijam.');
                $skipped++;
                continue;
            }

            $io->text("Pytanie: <comment>{$buyerQuestion}</comment>");

            // Generowanie odpowiedzi AI
            try {
                $reply = $this->openAiResponder->generateReply($buyerQuestion, $offerName);
            } catch (\Throwable $e) {
                $io->warning("Błąd OpenAI: {$e->getMessage()}");
                $skipped++;
                continue;
            }

            $io->text("Odpowiedź: <info>{$reply}</info>");

            // Wysłanie odpowiedzi
            try {
                $this->allegroApi->sendMessage($threadId, $reply);
                $io->success('Wysłano odpowiedź!');
                $replied++;
            } catch (\Throwable $e) {
                $io->warning("Nie udało się wysłać: {$e->getMessage()}");
                $skipped++;
            }
        }

        $io->newLine();
        $io->success("Gotowe! Odpowiedziano: {$replied}, pominięto: {$skipped}");

        return Command::SUCCESS;
    }
}
