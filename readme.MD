# Projekt Zaliczeniowy kl. 5KT
## Autorstwa:

* Michał Kordek
* Mateusz Mazurek
* Jakub Boras ps(czajnik kubz kubus pukla pulka felga)

## Diagram bazy danych
![Diagram](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/diagram.svg?raw=true "Diagram Bazy Danych")
<small>*Wygenerowano przez Michała Kordka / Źródło: dbdiagram.io*</small>


Warto ogarnac komentarze zanim odda sie to w rece pana Tokajuka. Tylko moje jak cos.
lol

### Po co htaccess?
Bo uzywamy psr4 a bez tego /login widnialby jako 404. 



# Jak cos to nie mam jeszcze zainstalowanego serwera wiec opieram sie o syntax highlight w vsc

Ale idize to mniej wiecej tak

1. Zaleznosci
composer install

2. Baza
mysql -u root -p -e "CREATE DATABASE rezerwacje CHARACTER SET utf8mb4"
mysql -u root -p rezerwacje < database/database.sql

3. Wpisz dane logowania do config.php

4. Wielkopomna chwila przy ktorej swietujesz albo placzesz
php -S localhost:8000 -t public


jakby sie ktos pytal to komende mysql zajebalem od jakiegos ziuta z reddita a w php

-S to taki lokalny web server zeby nie trzeba bylo wlaczac apache
-t mowi ze webroot to public (zeby dzialalo to jak backend a nie jak jakis file hosting)

sudo apt install opsec
instalacja opsec tuff tuff mango 67

nigdy nie dopusccie do sytuacji gdzie piszecie w kodzie Console.Log("Dupa") bo to nie profesjonalne



![Opa](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/1000003709.jpg?raw=true "wazne")
