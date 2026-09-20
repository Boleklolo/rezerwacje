# Projekt Zaliczeniowy kl. 5KT
## Autorstwa:

* Michał Kordek
* Mateusz Mazurek
* Jakub Boras ps(czajnik kubz kubus pukla pulka felga)

## Diagram bazy danych
![Diagram](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/diagram.svg?raw=true "Diagram Bazy Danych")
<small>*Wygenerowano przez Michała Kordka / Źródło: dbdiagram.io*</small>



### Po co htaccess?
Bo uzywamy psr4 a bez tego /login widnialby jako 404. 



Idzie to mniej wiecej tak

1. Zaleznosci
composer install

2. Baza
mysql -u root -p -e "CREATE DATABASE rezerwacje CHARACTER SET utf8mb4"
mysql -u root -p rezerwacje < database/database.sql

3. Wpisz dane logowania do config.php

4. Wielkopomna chwila przy ktorej swietujesz albo placzesz
php -S localhost:8000 -t public

-S to taki lokalny web server zeby nie trzeba bylo wlaczac apache
-t mowi ze webroot to public (zeby dzialalo to jak backend a nie jak jakis file hosting)



![Opa](https://github.com/Boleklolo/rezerwacje/blob/main/showcase/1000003709.jpg?raw=true "wazne")
