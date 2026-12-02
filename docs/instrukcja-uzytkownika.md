# Instrukcja użytkownika

Po zalogowaniu aplikacja pokazuje menu odpowiednie dla konta klienta, pracownika albo administratora.

## Klient

### Założenie konta i logowanie

Wejdź na `/register`, wpisz swoje dane i utwórz hasło. Potem zaloguj się na `/login`. Jeśli zapomnisz hasła, skorzystaj z linku **Zapomniałeś hasła?** na stronie logowania. Po podaniu adresu e-mail otwórz link resetujący z wiadomości. Lokalnie, gdy SMTP nie jest skonfigurowane, wiadomość z linkiem zapisuje się w `storage/logs/mail.log`. Link jest ważny przez godzinę.

### Umówienie wizyty

1. Zaloguj się i przejdź do **Nowej rezerwacji**.
2. Wybierz usługę, pracownika i datę.
3. Kliknij przycisk pokazujący dostępne godziny i wybierz jeden z wolnych terminów.
4. Jeśli chcesz, dodaj komentarz. Zatwierdź rezerwację.
5. W **Moich rezerwacjach** zobaczysz termin i aktualny status.

Lista wolnych godzin uwzględnia grafik pracownika, przerwy, urlopy i inne aktywne wizyty. Jeśli ktoś zajmie wybrany termin przed zapisaniem formularza, trzeba wybrać inny.

### Zmiana wizyty i danych

Przy przyszłej wizycie może pojawić się możliwość jej przełożenia albo anulowania. To zależy od statusu i terminu rezerwacji.

Na stronie **Moje konto** możesz zmienić imię, nazwisko i telefon, ustawić nowe hasło oraz przejrzeć historię operacji. Zapisują się tam zmiany danych i hasła, a także utworzenie, przełożenie lub anulowanie rezerwacji. Wpisy dotyczą działań wykonanych po uruchomieniu tej historii — wcześniejsze rezerwacje nie są dopisywane wstecz. Adresu e-mail nie można zmienić w tym formularzu.

## Pracownik

Po zalogowaniu otwórz **Panel pracownika**. Znajdziesz tam nadchodzące wizyty i historię. Przy wizycie użyj dostępnej akcji, aby ją potwierdzić albo oznaczyć jako zrealizowaną. Nie każdą zmianę statusu da się wykonać w dowolnym momencie — system sprawdza kolejność i termin wizyty.

## Administrator

W panelu administratora możesz:

- dodawać i edytować kategorie oraz usługi, a także włączać lub wyłączać je w ofercie;
- zarządzać kontami pracowników i przypisywać im usługi;
- ustawiać godziny pracy, przerwy i urlopy;
- przeglądać rezerwacje, zmieniać ich status i pobierać eksport;
- przeglądać kalendarz, historię zmian i logi administracyjne.

System nie pozwala dodać urlopu obejmującego aktywne wizyty ani przerwy nakładającej się na już umówioną usługę.

## Konta demonstracyjne

Konta do lokalnego testowania są wypisane w `readme.MD`.
