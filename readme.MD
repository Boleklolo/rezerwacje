# Projekt Zaliczeniowy kl. 5KT

System rezerwacji usług umożliwiający klientom wybór usługi, pracownika i dostępnego terminu. Aplikacja wykorzystuje PHP, MySQL/MariaDB, HTML, CSS i JavaScript.

## Autorzy:

* Michał Kordek
* Mateusz Mazurek
* Jakub Boras

## Diagram bazy danych

![Diagram](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/diagram.png?raw=true "Diagram Bazy Danych")  
<small>*Wygenerowano przez Jakuba Borasa / Źródło: dbdiagram.io*</small>

### Po co htaccess?
Plik `public/.htaccess` przekazuje żądania do `public/index.php`, dzięki czemu aplikacja obsługuje adresy takie jak `/login`.

---

## Uruchomienie lokalne

Aplikację można uruchomić lokalnie w kilku krokach:

### 1. Zależności

```bash
composer install
```

### 2. Baza

Jeśli nie masz MySQL, możesz go zainstalować:

```bash
sudo apt update && sudo apt install mysql-server -y
```


Jeśli pakiet `mysql-server` nie jest dostępny, możesz zainstalować MariaDB:

```bash
sudo apt update && sudo apt install mariadb-server -y
```

Aby skonfigurować serwer MariaDB, uruchom:

```bash
sudo mariadb-secure-installation
```

Wymagane jest również rozszerzenie PHP do obsługi MySQL:

```bash
sudo apt install php-mysql
```

Uruchom serwer bazy danych:

```bash
sudo systemctl start mariadb
```

Utwórz bazę i zaimportuj schemat oraz dane testowe:

```bash
mariadb -u root -p -e "CREATE DATABASE rezerwacje CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb -u root -p rezerwacje < database/database.sql
```

Na Windowsie można zamiast tego skorzystać z XAMPP i zaimportować `database/database.sql` przez phpMyAdmin.

### 3. Konfiguracja

Skopiuj `.env.example` do `.env` i wpisz w nim dane dostępowe do bazy (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) oraz adres aplikacji (`APP_URL`). Konfiguracja aplikacji jest odczytywana z `.env`; nie umieszczaj haseł w repozytorium.

Na serwerze ustaw `APP_URL` na publiczny adres aplikacji. Jeśli Apache i MariaDB działają na tym samym serwerze, użyj `DB_HOST=127.0.0.1`. Utwórz osobnego użytkownika bazy dla aplikacji zamiast używać konta `root`. Każdą wartość zawierającą spacje, na przykład `MAIL_FROM_NAME`, ujmij w cudzysłowy.

### 4. Poczta i przypomnienia

Integracja SMTP jest zaimplementowana, ale w wersji demo nie jest skonfigurowana. Jeśli chcesz włączyć rzeczywistą wysyłkę, uzupełnij przykładowe ustawienia poniżej danymi swojego dostawcy poczty; nie dodawaj pliku `.env` do repozytorium.

Maile (potwierdzenia, przełożenia, przypomnienia, reset hasła) idą przez SMTP z PHPMailera. Ustaw w `.env`:

```env
APP_URL=http://localhost:8000
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USER=login
MAIL_PASS=haslo
MAIL_SECURE=tls
MAIL_FROM=rezerwacje@example.com
MAIL_FROM_NAME="PC Serwis"
```

Bez SMTP aplikacja nie wysyła wiadomości. Zapisuje je w `storage/logs/mail.log`, także link resetujący hasło.

Przypomnienia o wizytach (24 godziny przed terminem) wysyła skrypt `src/bin/reminders.php`. Można go uruchamiać z crona co 15 minut:

```bash
*/15 * * * * cd /sciezka/do/projektu && php src/bin/reminders.php
```

Na Windowsie można skonfigurować Harmonogram zadań, aby uruchamiał `php.exe` z argumentem `src\bin\reminders.php` i katalogiem projektu jako katalogiem roboczym.

Uwaga: w tym demo SMTP nie jest skonfigurowane. Nie uruchamiaj przypomnień cyklicznie bez SMTP. Skrypt zapisze wiadomość do logu i oznaczy przypomnienie jako obsłużone.

### 5. Uruchomienie aplikacji

```bash
composer serve
```

Skrypt Composer uruchamia wbudowany serwer PHP pod adresem `http://localhost:8000`; zatrzymasz go skrótem `Ctrl+C`.

### 6. Wdrożenie na Apache

Ustaw katalog `public` jako katalog publiczny aplikacji. Dla adresu `https://example.com/rezerwacje/` alias Apache powinien wskazywać na `.../rezerwacje/public`, a konfiguracja katalogu musi zezwalać na reguły z `.htaccess`:

```apache
Alias /rezerwacje /sciezka/do/rezerwacje/public
<Directory /sciezka/do/rezerwacje/public>
    AllowOverride All
    Require all granted
</Directory>
```

W `.env` ustaw `APP_URL=https://example.com/rezerwacje`, dane lokalnej bazy i osobnego użytkownika bazy. Zainstaluj zależności na serwerze (`composer install --no-dev --optimize-autoloader`) i upewnij się, że użytkownik Apache może zapisywać logi w `storage/logs`. Nie udostępniaj katalogu głównego projektu jako katalogu publicznego. Plik `public/.htaccess` zakłada adres z prefiksem `/rezerwacje/`; jeśli aplikacja ma działać pod innym adresem, dopasuj w nim `RewriteBase`.

Jeśli aplikacja nie może utworzyć logów, nadaj zapis do katalogu logów użytkownikowi Apache (na Debianie zwykle `www-data`):

```bash
sudo install -d -o www-data -g www-data -m 750 /sciezka/do/rezerwacje/storage/logs
sudo chown www-data:www-data /sciezka/do/rezerwacje/storage/logs
sudo chmod 750 /sciezka/do/rezerwacje/storage/logs
```

<<<<<<< HEAD
Błędy połączenia z bazą i wysyłki e-mail są zapisywane w `storage/logs/error.log`, a wiadomości bez SMTP w `storage/logs/mail.log`. Błędy startowe PHP, w tym niepoprawny `.env`, mogą być widoczne wyłącznie w logu Apache, zwykle `/var/log/apache2/error.log`. Historia operacji jest zapisywana w bazie (`user_activity` i `reservation_status_history`), a nie w plikach logów serwera. Plik `mail.log` może zawierać linki resetujące hasło, więc nie udostępniaj go publicznie i ogranicz jego uprawnienia. Aby reset wysyłał link na e-mail, skonfiguruj działające SMTP w `.env`; bez SMTP link jest tylko w `mail.log`.
=======
Błędy połączenia z bazą i wysyłki e-mail są zapisywane w `storage/logs/error.log`, a pełne treści wiadomości w `storage/logs/mail.log` - zarówno przy wyłączonym SMTP, nieudanej wysyłce, jak i po udanej wysyłce SMTP. Błędy startowe PHP, w tym niepoprawny `.env`, mogą być widoczne wyłącznie w logu Apache, zwykle `/var/log/apache2/error.log`. Historia operacji jest zapisywana w bazie (`user_activity` i `reservation_status_history`), a nie w plikach logów serwera. Plik `mail.log` zawiera linki resetujące hasło, więc nie udostępniaj go publicznie i ogranicz jego uprawnienia. Aby reset wysyłał link na e-mail, skonfiguruj działające SMTP w `.env`; bez SMTP link jest tylko w `mail.log`.
>>>>>>> e5747dfde975aa157fb233f6a9c7b513cb7796ee

Kontrole składni PHP, struktury SQL i przykładów nakładania terminów można uruchomić poleceniem:

```bash
composer test
```

![Podgląd projektu](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/1000003709.jpg?raw=true "Podgląd projektu")

---



## Jak działa auth + widoki
*(opis przepływu uwierzytelniania oraz renderowania widoków)*

### 1. Flow logowania / rejestracji (Auth)

Cała logika siedzi w `AuthController`.

**Rejestracja (`/register`)**
1. Użytkownik wypełnia formularz (imię, nazwisko, email, telefon, hasło)
2. `AuthController::register()` sprawdza dane po stronie serwera:
   - czy pola nie są puste
   - czy email ma sensowny format
   - czy hasła są takie same
   - czy email nie jest już zajęty
3. Hasło jest hashowane przez `password_hash()` (nigdy nie trzymamy plain textu)
4. Zapisujemy użytkownika z rolą `client`
5. Przekierowanie na `/login` z komunikatem „Konto utworzone”

**Logowanie (`/login`)**
1. Użytkownik podaje email + hasło
2. `AuthController::login()` wyszukuje użytkownika w bazie.
3. Sprawdza hasło przez `password_verify()`
4. Po poprawnej weryfikacji zapisuje w `$_SESSION['user']` podstawowe dane użytkownika (np. id, imię i rolę).
5. Przekierowuje w zależności od roli:
   - `admin` > `/admin`
   - `employee` > `/pracownik/rezerwacje`
   - `client` > `/moje-rezerwacje`

**Wylogowanie (`/logout`)**
- Czyści sesję i cookie sesyjne
- Przekierowuje na `/login`

**Ważne**
- Same ukrycie linku w menu nie jest zabezpieczeniem.
- Każda chroniona strona musi sama sprawdzać `$_SESSION['user']` i rolę.
- Klient nie może wejść na `/admin` wpisując adres ręcznie.

---

### 2. Jak działają widoki (layout + content)

Nie używamy pełnego silnika szablonów (Blade, Twig, EJS itd.).  
Zamiast tego mamy bardzo prosty system:

1. Funkcja `view($title, $content)` (w `src/helpers.php`)
2. Plik `src/Views/layout.php` - to jest nasz „szablon bazowy”

Jak to wygląda w praktyce:

```php
// w kontrolerze
$content = '
    <h1>Logowanie</h1>
    <form method="post" action="/login">
        ...
    </form>
';

view('Logowanie', $content);
```

`view()` robi tylko jedno:

```php
function view(string $title, string $content): void
{
    require __DIR__ . '/Views/layout.php';
}
```

A `layout.php` wygląda mniej więcej tak:

```php
<!DOCTYPE html>
<html lang="pl">
<head>
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <header>... nawigacja ...</header>

    <main>
        <?= $content ?>   <!-- tu leci to co podałe do view() -->
    </main>

    <footer>...</footer>
</body>
</html>
```

**Czym to się różni od klasycznego PHP?**

- Zamiast w każdym pliku kopiować cały HTML (header + footer + css), piszemy tylko środek strony.
- Layout jest jeden > CSS, nawigacja i stopka są zawsze takie same.
- To podobna idea jak w silnikach szablonów, takich jak EJS, Blade czy Twig, zrealizowana przy użyciu prostego wspólnego układu.

**Kiedy dodajesz nową stronę:**
1. W kontrolerze budujesz string `$content` (albo heredoc)
2. Wywołujesz `view('Tytuł strony', $content)`
3. Tyle.

## Konta testowe

| Rola | E-mail | Hasło |
|---|---|---|
| Administrator | admin@pcserwis.pl | admin123 |
| Pracownik | tomasz.krawczyk@pcserwis.pl | pracownik1 |
| Pracownik | adam.lewandowski@pcserwis.pl | pracownik2 |
| Pracownik | karol.majewski@pcserwis.pl | pracownik3 |
| Pracownik | ewa.baran@pcserwis.pl | pracownik4 |
| Klient | michal.klient@example.com | klient1 |
| Klient | ola.klient@example.com | klient2 |
| Klient | kamil.klient@example.com | klient3 |

## Dokumentacja elementów bazy danych

Szczegółowy opis widoków `v_reservation_details` i `v_employee_schedule`, wyzwalaczy chroniących przed nakładaniem rezerwacji oraz logujących aktywność znajduje się w pliku [`docs/Opis_rozwiazan.txt`](docs/Opis_rozwiazan.txt).

Widoki i wyzwalacze są tworzone automatycznie przez `database/database.sql`.

## Dokumentacja projektu

- `docs/dokumentacja.md` - opis architektury i działania aplikacji,
- `docs/instrukcja-uzytkownika.md` - obsługa klienta, pracownika i administratora,
- `docs/opis-bazy-danych.md` - tabele, widoki, wyzwalacze i mechanizmy bezpieczeństwa,
- `database/migrations/001_create_reservation_details_view.sql` - migracja dodająca widok do istniejącej bazy.

## Podgląd pliku README
W Visual Studio Code podgląd Markdown można otworzyć skrótem `Ctrl + Shift + V`.
