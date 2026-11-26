# Projekt Zaliczeniowy kl. 5KT

## Autorstwa:

* Michał Kordek
* Mateusz Mazurek
* Jakub Boras ps(czajnik kubz kubus pukla pulka felga)

## Diagram bazy danych

![Diagram](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/diagram.png?raw=true "Diagram Bazy Danych")  
<small>*Wygenerowano przez Jakuba Borasa / Źródło: dbdiagram.io*</small>

### Po co htaccess?
Bo używamy PSR-4, a bez tego `/login` widniałby jako 404.

---

## Jak to odpalić

Izdie to mniej więcej tak:

### 1. Zależności

```bash
composer install
```

### 2. Baza

Jeśli nie masz mysql'a, możesz zainstalować go z użyciem

```bash
sudo apt update && sudo apt install mysql-server -y
```


Na nowiutkim Debianie nie ma `mysql-server` więc zamiast tego instaluje

```bash
sudo apt update && sudo apt install mariadb-server -y
```

Aby skonfigurować hasło dla roota odpalasz

```bash
sudo mariadb-secure-installation
```

Zczaiłem sie że potrzeba jeszcze

```bash
sudo apt install php-mysql
```

I importować z użyciem

```bash
mysql -u root -p -e "CREATE DATABASE rezerwacje CHARACTER SET utf8mb4"
mysql -u root -p rezerwacje < database/database.sql
```

Oczywiście niektórzy w naszej grupie (tak ty pukla) nie mają takiej zaawansowanej wiedzy i korzystają z XAMPP'a.  
Ja za to nie odpowiadam i jesteś unicorn userem nobku

Na koniec:

```bash
sudo systemctl start mariadb
```

### 3. Config

Wpisz dane logowania do `config.php`.  
Uwaga: Port moze byc inny w zaleznosci od konfiguracji. U nas jest to 3307

### 4. Maile i przypomnienia

Maile (potwierdzenia, przełożenia, przypomnienia, reset hasła) idą przez SMTP z PHPMailera. Ustaw w `.env`:

```env
APP_URL=http://localhost:8000
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USER=login
MAIL_PASS=haslo
MAIL_SECURE=tls
MAIL_FROM=rezerwacje@example.com
MAIL_FROM_NAME=PC Serwis
```

Bez `MAIL_HOST` nic nie wychodzi na zewnątrz, maile lądują w `storage/logs/mail.log`, więc lokalnie nie trzeba nic konfigurować.

Przypomnienia o wizytach (na 24h przed) wysyła skrypt, który trzeba odpalać z crona co kilka minut:

```bash
*/15 * * * * php /sciezka/do/projektu/bin/reminders.php
```

Na XAMPP/Windows to samo robi Harmonogram zadań z `php.exe bin\reminders.php`.

### 5. Wielkopomna chwila przy której świętujesz albo płaczesz

```bash
php -S localhost:8000 -t public
```

- `-S` to taki lokalny web server, żeby nie trzeba było włączać Apache  
- `-t` mówi, że webroot to `public` (żeby działało to jak backend, a nie jak jakiś file hosting)

![Opa](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/1000003709.jpg?raw=true "wazne")

---



## Jak działa auth + widoki
*(dla osób, które nigdy nie robiły „prawie-dynamicznych” stron (pokroju reacta lub uzywajacych ejs))*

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
2. `AuthController::login()` szuka użytkownika w bazie (czy na 6 warto zrobic jakis caching pod wydajność?)
3. Sprawdza hasło przez `password_verify()`
4. Jak OK > wrzuca do `$_SESSION['user']` tylko bezpieczne dane (id, name, role itd.)
5. Przekierowuje w zależności od roli:
   - `admin` > `/admin`
   - `employee` / `client` > `/moje-rezerwacje`

**Wylogowanie (`/logout`)**
- Czyści sesję i cookie sesyjne
- Wyrzuca na `/login`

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
- To ta sama idea co EJS / Blade / Twig, tylko zrobiona na piechotę w 10 linijkach bo po co sie z tym zabawiać.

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

## Ciekawostka jak ktoś pisze readme w VSC
### Możesz wcisnąć CTRL + SHIFT + V aby zobaczyć podgląd markdown
