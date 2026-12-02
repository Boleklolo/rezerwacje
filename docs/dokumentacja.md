# System rezerwacji usług

## O aplikacji

To aplikacja do umawiania wizyt w serwisie komputerowym. Klient wybiera usługę, pracownika i wolny termin. Pracownik obsługuje przypisane wizyty, a administrator zarządza ofertą i całym kalendarzem.

Projekt napisaliśmy w PHP 8. Baza działa na MySQL 8 lub zgodnej wersji MariaDB. Interfejs korzysta z HTML, CSS i JavaScript, a połączenie z bazą obsługuje PDO.

## Jak działa aplikacja

Każde żądanie trafia najpierw do `public/index.php`. Router wybiera odpowiedni kontroler, a kontroler wykonuje operację i przekazuje treść do wspólnego układu strony.

```mermaid
flowchart LR
    Użytkownik --> Przeglądarka
    Przeglądarka -->|HTTP| FrontController["public/index.php"]
    FrontController --> Router
    Router --> Kontroler["src/Controllers"]
    Kontroler --> Baza["PDO / MySQL"]
    Kontroler --> Widok["src/Views/layout.php"]
    Widok --> Przeglądarka
```

Najważniejsze katalogi:

- `public/` — punkt wejścia, style i skrypty przeglądarkowe.
- `src/Controllers/` — logowanie, rezerwacje, profil oraz panele pracownika i administratora.
- `src/Core/` — połączenie z bazą i obsługa wiadomości e-mail.
- `src/Views/` — wspólny układ stron.
- `database/database.sql` — tabele, dane demonstracyjne, widok i trigger SQL.

Diagram bazy i zrzut ekranu są w `showcase/`.

## Co może zrobić każda rola

**Klient** zakłada konto, może odzyskać hasło, edytować swoje dane i sprawdzać historię rezerwacji. Po zalogowaniu może umówić, przełożyć albo anulować wizytę, jeśli jej status i termin na to pozwalają.

**Pracownik** widzi swoje wizyty. Może potwierdzić nadchodzącą wizytę albo oznaczyć zakończoną jako zrealizowaną.

**Administrator** zarządza usługami, kategoriami, pracownikami, ich grafikiem, przerwami i urlopami. W panelu obsługuje też rezerwacje, użytkowników i kalendarz.

Szczegółowe kroki są w [instrukcji użytkownika](instrukcja-uzytkownika.md).

## Baza i historia zmian

Skrypt `database/database.sql` tworzy tabele i wstawia przykładowe dane, więc można uruchomić projekt bez ręcznego dodawania usług i kont. Rezerwacja zachowuje cenę i czas trwania z chwili jej utworzenia — późniejsza zmiana cennika nie zmienia historii klienta.

Kalendarz administratora korzysta z widoku `v_reservation_details`. Widok zbiera w jednym miejscu dane rezerwacji, usługi, klienta, pracownika i statusu. Dla bazy utworzonej wcześniej można zastosować `database/migrations/001_create_reservation_details_view.sql` bez importowania od nowa całego pliku inicjalizacyjnego.

Zmiany statusu trafiają do `reservation_status_history` dzięki triggerowi `trg_reservation_status_history_after_update`. Aplikacja ustawia przed aktualizacją identyfikator zalogowanego użytkownika w zmiennej MySQL `@current_user_id`, żeby historia zapisała, kto wykonał zmianę.

Tabela `user_activity` przechowuje operacje widoczne na stronie profilu: utworzenie konta, zmianę danych i hasła oraz utworzenie, przełożenie i anulowanie rezerwacji. Nie uzupełnia wpisów dla działań wykonanych przed włączeniem rejestrowania.

Rezerwacje i zmiany w grafiku są wykonywane w transakcjach. Dostępny termin jest wyliczany z uwzględnieniem godzin pracy, przypisanych usług, przerw, urlopów i innych aktywnych wizyt.

Więcej szczegółów jest w pliku [opis-bazy-danych.md](opis-bazy-danych.md).

## Uruchomienie lokalne

Potrzebujesz PHP 8+, Composera oraz MySQL 8+ albo zgodnej wersji MariaDB.

1. W katalogu projektu uruchom `composer install`.
2. Utwórz bazę danych i osobnego użytkownika z dostępem do tej bazy.
3. Zaimportuj `database/database.sql`.
4. Skopiuj `.env.example` do `.env` i wpisz dane swojej bazy. Pliku `.env` nie dodawaj do repozytorium.
5. Uruchom `php -S localhost:8000 -t public` i otwórz `http://localhost:8000`.

Reset hasła zapisuje w bazie skrót tokenu, a sam link wysyła w wiadomości. Token wygasa po godzinie. Przypomnienia o wizytach wysyła `src/bin/reminders.php`; na serwerze można uruchamiać skrypt cyklicznie przez cron. Jeśli SMTP nie jest skonfigurowane, wiadomości — w tym link resetujący — zapisują się lokalnie w `storage/logs/mail.log`.

## Dalsze materiały

- [Instrukcja użytkownika](instrukcja-uzytkownika.md)
- [Opis bazy danych i mechanizmów aplikacji](opis-bazy-danych.md)

Dokumentację przygotowaliśmy, korzystając z [wskazówek Guru dotyczących dokumentacji oprogramowania](https://www.getguru.com/pl/reference/software-documentation).
