# Allegro Autoresponder z AI

Prosty autoresponder na wiadomości kupujących na Allegro, wykorzystujący **OpenAI API** do generowania odpowiedzi. Uruchamiany co 5 minut przez cron, odpowiada na ostatnie 5 wątków, w których ostatnia wiadomość jest od kupującego.

> **Demo do artykułu:** [Własny autoresponder Allegro z AI](https://coderoll.pl/blog/wlasny-autoresponder-allegro-z-ai)

## Jak to działa

```
┌─────────┐      ┌──────────────┐      ┌──────────┐      ┌──────────────┐
│  Cron   │─────>│ Symfony CLI  │─────>│ Allegro  │      │   OpenAI     │
│ (5 min) │      │  Command     │      │   API    │      │    API       │
└─────────┘      └──────┬───────┘      └────┬─────┘      └──────┬───────┘
                        │                    │                    │
                        │ 1. Pobierz wątki   │                    │
                        │───────────────────>│                    │
                        │   Lista wątków     │                    │
                        │<───────────────────│                    │
                        │                    │                    │
                        │ 2. Pobierz msgs    │                    │
                        │───────────────────>│                    │
                        │   Wiadomości       │                    │
                        │<───────────────────│                    │
                        │                    │                    │
                        │ 3. Generuj odp.    │                    │
                        │───────────────────────────────────────>│
                        │   Odpowiedź AI     │                    │
                        │<───────────────────────────────────────│
                        │                    │                    │
                        │ 4. Wyślij odp.     │                    │
                        │───────────────────>│                    │
                        │        OK          │                    │
                        │<───────────────────│                    │
```

1. **Cron** uruchamia komendę `app:autoresponder:run` co 5 minut
2. Komenda pobiera **5 ostatnich wątków** z Allegro Messaging API
3. Dla każdego wątku sprawdza, czy ostatnia wiadomość jest od **kupującego**
4. Jeśli tak — wysyła pytanie do **OpenAI** z kontekstem oferty
5. Wygenerowaną odpowiedź **wysyła z powrotem** przez Allegro API

## Wymagania

- PHP 8.4+
- [Composer](https://getcomposer.org/)
- Konto sprzedawcy na [Allegro](https://allegro.pl)
- Aplikacja zarejestrowana w [Allegro Developer Center](https://apps.developer.allegro.pl/)
- Klucz API [OpenAI](https://platform.openai.com/api-keys)

## Instalacja

### 1. Sklonuj repozytorium

```bash
git clone https://github.com/user/allegro-autoresponder.git
cd allegro-autoresponder
composer install
```

### 2. Konfiguracja

Skopiuj `.env` do `.env.local` i uzupełnij swoje dane:

```bash
cp .env .env.local
```

Edytuj `.env.local`:

```dotenv
ALLEGRO_CLIENT_ID=twoj_client_id
ALLEGRO_CLIENT_SECRET=twoj_client_secret
ALLEGRO_API_URL=https://api.allegro.pl
ALLEGRO_AUTH_URL=https://allegro.pl/auth/oauth
OPENAI_API_KEY=sk-twoj-klucz-openai
OPENAI_MODEL=gpt-4o-mini
```

> **Skąd wziąć dane?**
> - `ALLEGRO_CLIENT_ID` / `ALLEGRO_CLIENT_SECRET` — po rejestracji aplikacji w [Allegro Developer Center](https://apps.developer.allegro.pl/). Jako Redirect URI ustaw: `http://localhost:8000/callback`
> - `OPENAI_API_KEY` — ze strony [OpenAI API Keys](https://platform.openai.com/api-keys)

### 3. Autoryzacja z Allegro

Uruchom jednorazową komendę autoryzacji:

```bash
php bin/console app:allegro:auth
```

Komenda wyświetli link — otwórz go w przeglądarce, zaloguj się na Allegro i udziel zgody. Przeglądarka przekieruje na adres `http://localhost:8000/callback?code=TWOJ_KOD`. Skopiuj wartość parametru `code` i wklej w terminalu.

### 4. Testowy przebieg

```bash
php bin/console app:autoresponder:run
```

Powinieneś zobaczyć listę przetworzonych wątków i ewentualne odpowiedzi.

### 5. Konfiguracja crona

Aby autoresponder działał automatycznie co 5 minut:

```bash
crontab -e
```

Dodaj linię:

```cron
*/5 * * * * cd /sciezka/do/allegro-autoresponder && php bin/console app:autoresponder:run >> var/log/autoresponder.log 2>&1
```

## Struktura projektu

```
src/
├── Command/
│   ├── AllegroAuthCommand.php       # Jednorazowa autoryzacja OAuth2
│   └── AutoresponderCommand.php     # Główna komenda (cron co 5 min)
└── Service/
    ├── AllegroApiClient.php         # Klient REST API Allegro
    ├── AllegroTokenManager.php      # Zarządzanie tokenami OAuth2
    └── OpenAiResponder.php          # Generowanie odpowiedzi przez OpenAI
```

| Klasa | Odpowiedzialność |
|-------|-----------------|
| `AllegroTokenManager` | Przechowuje tokeny OAuth2 w pliku JSON, automatycznie odświeża access token |
| `AllegroApiClient` | Opakowuje endpointy Allegro Messaging API (wątki, wiadomości, wysyłanie) |
| `OpenAiResponder` | Wysyła pytanie kupującego do OpenAI i zwraca wygenerowaną odpowiedź |
| `AllegroAuthCommand` | Jednorazowy flow OAuth2 — generuje link, przyjmuje kod, zapisuje tokeny |
| `AutoresponderCommand` | Główna logika: pobierz wątki → sprawdź → wygeneruj → wyślij |

## Allegro Sandbox

Do testów bez wpływu na prawdziwe konto, użyj [Allegro Sandbox](https://allegro.pl.allegrosandbox.pl/):

```dotenv
ALLEGRO_API_URL=https://api.allegro.pl.allegrosandbox.pl
ALLEGRO_AUTH_URL=https://allegro.pl.allegrosandbox.pl/auth/oauth
```

Aplikację sandbox rejestrujesz w [Sandbox Developer Center](https://apps.developer.allegro.pl.allegrosandbox.pl/).

## Konfiguracja promptu AI

System prompt dla OpenAI znajduje się w `src/Service/OpenAiResponder.php`. Domyślnie odpowiedzi są:

- Krótkie (2-4 zdania)
- Uprzejme ("Dzień dobry" / "Pozdrawiam")
- Defensywne — AI nie wymyśla szczegółów produktu, których nie zna

Możesz dostosować prompt do swojego stylu komunikacji i rodzaju produktów.

## Ograniczenia demo

- **Brak bazy danych** — tokeny w pliku JSON, brak historii odpowiedzi
- **Brak RAG/embeddingów** — prosty prompt bez bazy wiedzy o produktach
- **Brak panelu kontrolnego** — odpowiedzi wysyłane automatycznie, bez podglądu
- **Brak retry logic** — jeśli API nie odpowie, wiadomość zostanie pominięta
- **Brak filtrowania typów wątków** — odpowiada na wszystkie wątki, nie tylko "Pytania o Przedmiot"

### Co warto dodać w wersji produkcyjnej?

- **Baza wektorowa** z opisami produktów (RAG) — odpowiedzi będą dokładniejsze
- **Panel administracyjny** — podgląd i zatwierdzanie odpowiedzi przed wysłaniem
- **Confidence score** — odpowiadaj automatycznie tylko gdy AI jest pewne odpowiedzi
- **Mechanizm eskalacji** — przekazuj trudne pytania do człowieka
- **Logowanie do bazy** — historia wszystkich pytań i odpowiedzi
- **Retry z exponential backoff** — odporność na chwilowe awarie API

## Technologie

- [Symfony 8](https://symfony.com/) — PHP framework
- [Allegro REST API](https://developer.allegro.pl/) — Messaging API
- [OpenAI API](https://platform.openai.com/) — Chat Completions
- PHP 8.4

## Licencja

MIT
