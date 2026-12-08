# Baza danych i mechanizmy aplikacji

Źródłowy schemat oraz przykładowe dane znajdują się w `database/database.sql`.
Baza używa kluczy obcych, ograniczeń i indeksów do wiązania rekordów oraz
sprawdzania podstawowych reguł integralności.

## Główne tabele

- `users` przechowuje konta, dane kontaktowe, hasło i rolę (`client`,
  `employee` lub `admin`). Adres e-mail jest unikalny.
- `service_categories` i `services` tworzą katalog usług. Usługa ma kategorię,
  cenę, czas trwania oraz informację, czy jest aktywna.
- `employees` łączy konto użytkownika z profilem pracownika. Tabela
  `employee_services` określa, jakie usługi może wykonywać dany pracownik.
- `employee_availability` przechowuje godziny pracy, `employee_breaks` przerwy,
  a `employee_time_off` urlopy i inne dni wolne.
- `reservation_statuses` zawiera kody i polskie nazwy statusów. `reservations`
  wiąże klienta, pracownika, usługę, termin i status. Pola
  `price_at_booking` oraz `duration_at_booking` zachowują cenę i czas trwania
  obowiązujące w chwili rezerwacji, nawet gdy oferta później się zmieni.
- `reservation_status_history` zapisuje zmiany statusów wraz z osobą
  wykonującą zmianę i czasem operacji.
- `user_activity` przechowuje wpisy historii widoczne na profilu użytkownika,
  a `admin_logs` rejestruje działania administratora.
- `password_resets` przechowuje skrót tokenu resetującego hasło i datę
  wygaśnięcia. Token jest ważny przez godzinę. `login_attempts` przechowuje
  nieudane próby logowania używane do czasowego ograniczania kolejnych prób.

## Widok kalendarza

`v_reservation_details` łączy rezerwację ze statusem, usługą, klientem
i pracownikiem. Korzysta z niego endpoint wydarzeń kalendarza administratora
w `src/Controllers/AdminController.php`, dzięki czemu nie musi powtarzać tych
połączeń w zapytaniu kalendarza.

Widok jest definiowany w `database/database.sql`. Dla istniejącej bazy można
zastosować migrację
`database/migrations/001_create_reservation_details_view.sql`. Nie należy
ponownie importować całego `database/database.sql` do bazy z danymi. Skrypt
inicjalizacyjny usuwa i tworzy tabele od nowa.

## Historia statusów i operacje

Trigger `trg_reservation_status_history_after_update` dopisuje wpis do
`reservation_status_history`, gdy zmieni się status rezerwacji. Aplikacja
ustawia zmienną połączenia MySQL `@current_user_id`, aby zapisać osobę
wykonującą zmianę; jeśli nie jest ustawiona, trigger przypisuje zmianę
właścicielowi rezerwacji.

Wieloczęściowe operacje zapisu korzystają z transakcji PDO. Powiązane zmiany
są zatwierdzane razem, a przy błędzie aplikacja może je wycofać. Przed
zapisaniem rezerwacji dostępność terminu jest sprawdzana ponownie. Przy
wyznaczaniu wolnych terminów aplikacja uwzględnia dostępność pracownika,
przypisane mu usługi, przerwy, dni wolne i istniejące rezerwacje.

Wpisy `user_activity` są tworzone dla obsługiwanych działań, m.in. utworzenia
konta, zmiany danych profilu i hasła oraz utworzenia, przełożenia lub
anulowania rezerwacji. Historia nie jest uzupełniana wstecz za działania
sprzed uruchomienia rejestrowania.

## Bezpieczeństwo i przypomnienia

- Hasła są przechowywane jako skróty Argon2id.
- Zapytania do bazy korzystają z przygotowanych zapytań PDO i parametrów.
- Formularze sprawdzają token CSRF, a kontrola ról ogranicza dostęp do funkcji
  klienta, pracownika i administratora.
- Logowanie ogranicza kolejne nieudane próby: 5 prób dla adresu e-mail lub
  20 dla adresu IP w ciągu 5 minut.
- `src/bin/reminders.php` jest skryptem CLI do cyklicznego uruchamiania.
  Wysyła przypomnienia o nadchodzących rezerwacjach ze statusem oczekującym
  lub potwierdzonym i oznacza wysłane przypomnienia w `reminder_sent_at`.
- Jeśli SMTP nie jest skonfigurowane, wiadomości są zapisywane lokalnie
  w `storage/logs/mail.log`.
