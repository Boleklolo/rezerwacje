SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP VIEW IF EXISTS v_reservation_details;
DROP VIEW IF EXISTS v_employee_schedule;
DROP TRIGGER IF EXISTS trg_reservations_no_overlap_insert;
DROP TRIGGER IF EXISTS trg_reservations_no_overlap_update;
DROP TRIGGER IF EXISTS trg_reservations_activity_insert;
DROP TRIGGER IF EXISTS trg_reservations_activity_status_update;
DROP TABLE IF EXISTS user_activity;
DROP TABLE IF EXISTS admin_logs;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS user_activity;
DROP TABLE IF EXISTS reservation_status_history;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS reservation_statuses;
DROP TABLE IF EXISTS employee_breaks;
DROP TABLE IF EXISTS employee_time_off;
DROP TABLE IF EXISTS employee_availability;
DROP TABLE IF EXISTS employee_services;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS service_categories;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    surname VARCHAR(60) NOT NULL,
    email VARCHAR(120) NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    role ENUM('client', 'employee', 'admin') NOT NULL DEFAULT 'client',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_users_email UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    description TEXT DEFAULT NULL,
    CONSTRAINT uk_service_categories_name UNIQUE (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT DEFAULT NULL,
    duration SMALLINT UNSIGNED NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_services_category FOREIGN KEY (category_id)
        REFERENCES service_categories(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_services_duration CHECK (duration > 0),
    CONSTRAINT chk_services_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_services_category ON services(category_id);
CREATE INDEX idx_services_active ON services(active);

CREATE TABLE employees (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    description TEXT DEFAULT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT uk_employees_user UNIQUE (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_services (
    employee_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (employee_id, service_id),
    CONSTRAINT fk_emp_serv_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_emp_serv_service FOREIGN KEY (service_id)
        REFERENCES services(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_availability (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    CONSTRAINT fk_emp_avail_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_emp_avail_day CHECK (day_of_week BETWEEN 0 AND 6),
    CONSTRAINT chk_emp_avail_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_avail_employee_day ON employee_availability(employee_id, day_of_week);

CREATE TABLE employee_time_off (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    date_from DATE NOT NULL,
    date_to DATE NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    CONSTRAINT fk_emp_timeoff_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_emp_timeoff_dates CHECK (date_to >= date_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_timeoff_employee ON employee_time_off(employee_id, date_from, date_to);

CREATE TABLE employee_breaks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    CONSTRAINT fk_emp_breaks_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_emp_breaks_day CHECK (day_of_week BETWEEN 0 AND 6),
    CONSTRAINT chk_emp_breaks_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_breaks_employee_day ON employee_breaks(employee_id, day_of_week);
CREATE TABLE reservation_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    label VARCHAR(40) NOT NULL,
    CONSTRAINT uk_statuses_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO reservation_statuses (id, code, label) VALUES
(1, 'pending', 'Oczekująca'),
(2, 'confirmed', 'Potwierdzona'),
(3, 'completed', 'Zrealizowana'),
(4, 'cancelled', 'Anulowana');

CREATE TABLE reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    reservation_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    status_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
    comment VARCHAR(255) DEFAULT NULL,
    price_at_booking DECIMAL(8,2) NOT NULL,
    duration_at_booking SMALLINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reminder_sent_at DATETIME DEFAULT NULL,
    CONSTRAINT fk_reservations_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reservations_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reservations_service FOREIGN KEY (service_id)
        REFERENCES services(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reservations_status FOREIGN KEY (status_id)
        REFERENCES reservation_statuses(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_reservations_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_res_employee_date ON reservations(employee_id, reservation_date, start_time);
CREATE INDEX idx_res_user ON reservations(user_id);
CREATE INDEX idx_res_status ON reservations(status_id);

CREATE TABLE reservation_status_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    old_status_id TINYINT UNSIGNED DEFAULT NULL,
    new_status_id TINYINT UNSIGNED NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hist_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_hist_old_status FOREIGN KEY (old_status_id)
        REFERENCES reservation_statuses(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_hist_new_status FOREIGN KEY (new_status_id)
        REFERENCES reservation_statuses(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_hist_changed_by FOREIGN KEY (changed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_hist_reservation ON reservation_status_history(reservation_id);

CREATE TABLE user_activity (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    action VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_activity_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(80) NOT NULL,
    target_table VARCHAR(60) NOT NULL,
    target_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_admin_logs_admin FOREIGN KEY (admin_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_logs_admin ON admin_logs(admin_id, created_at);

CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token VARCHAR(128) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pw_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_pw_token ON password_resets(token);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(120) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_attempts_email ON login_attempts(email, attempted_at);
CREATE INDEX idx_attempts_ip ON login_attempts(ip, attempted_at);

INSERT INTO users (name, surname, email, password, phone, role, active) VALUES
('Piotr', 'Zawadzki', 'admin@pcserwis.pl', '$argon2id$v=19$m=65536,t=4,p=1$TW0zc0dRLjNiblNza0pKWA$tAykZkEYIiJB6hGT9HDMu5ei7VDApXsTYQTCXtd1EAE', '600100100', 'admin', 1),
('Tomasz', 'Krawczyk', 'tomasz.krawczyk@pcserwis.pl', '$argon2id$v=19$m=65536,t=4,p=1$bG5yTVZuL2lnTjlRRVBoNQ$f/vdNqVNYAhqiEy2EhaieuTjNTLfsuMtEXCcnuD2wiQ', '600200200', 'employee', 1),
('Adam', 'Lewandowski', 'adam.lewandowski@pcserwis.pl', '$argon2id$v=19$m=65536,t=4,p=1$OFdpQjFyR0RuazBsSm40Yw$eyLZnrI0NkC1OFXJSlEgi6orQMHrIuGC07QBv5fzr1c', '600200201', 'employee', 1),
('Karol', 'Majewski', 'karol.majewski@pcserwis.pl', '$argon2id$v=19$m=65536,t=4,p=1$Y3ZnWE9qSU96eUdEVXJhWA$xaOMAGJ36j3hp2opeSOcYsOJBvDYkK4ySSm/I4BHYM8', '600200202', 'employee', 1),
('Ewa', 'Baran', 'ewa.baran@pcserwis.pl', '$argon2id$v=19$m=65536,t=4,p=1$MnBoNC96ZE9tcjdFbTdIYg$rkDv8svKdaqppJL53q1yJ8iV6xmUr4J2os8/tELSRjI', '600200203', 'employee', 1),
('Michał', 'Wojcik', 'michal.klient@example.com', '$argon2id$v=19$m=65536,t=4,p=1$UG1mbWtPNDU4QlM5cnpKYw$umQUJm5rkbzIWS5w9GfYZmEojBInTAUA6dfLJTSzbuY', '600300300', 'client', 1),
('Ola', 'Szymanska', 'ola.klient@example.com', '$argon2id$v=19$m=65536,t=4,p=1$QXR1djRtMWJFd3c0VTByLg$akHZUYWLteV8HinsBkwGJi2AYaMLz4BKahxyGkCC05Y', '600300301', 'client', 1),
('Kamil', 'Nowicki', 'kamil.klient@example.com', '$argon2id$v=19$m=65536,t=4,p=1$UEJhandBMDVjYkdacHdHTA$kpG/CkaFFEaJrbTwKQmVETewNsJOLrfR+N/Sp/50h9w', '600300302', 'client', 1);

INSERT INTO employees (user_id, description, active) VALUES
(2, 'Technik: naprawy sprzętowe', 1),
(3, 'Technik: oprogramowanie i odzyskiwanie danych', 1),
(4, 'Technik: modernizacje i montaż podzespołów', 1),
(5, 'Technik: diagnostyka i serwis laptopów', 1);

INSERT INTO service_categories (name, description) VALUES
('Naprawa sprzętu', 'Diagnostyka i naprawa komputerów oraz laptopów'),
('Instalacja oprogramowania', 'Instalacja systemów operacyjnych i programów'),
('Odzyskiwanie danych', 'Odzyskiwanie danych z uszkodzonych nośników'),
('Modernizacja', 'Rozbudowa i modernizacja podzespołów');

INSERT INTO services (category_id, name, description, duration, price, active) VALUES
(1, 'Diagnostyka komputera', 'Sprawdzenie usterki i wycena naprawy', 30, 50.00, 1),
(1, 'Wymiana zasilacza', 'Diagnoza i wymiana zasilacza', 45, 120.00, 1),
(1, 'Czyszczenie z kurzu i wymiana pasty', 'Czyszczenie wnętrza i wymiana pasty', 60, 100.00, 1),
(2, 'Instalacja systemu Windows', 'Instalacja systemu wraz ze sterownikami', 60, 90.00, 1),
(2, 'Usuwanie wirusów', 'Usuwanie złośliwego oprogramowania', 45, 80.00, 1),
(3, 'Odzyskiwanie danych z dysku HDD/SSD', 'Próba odzyskania danych', 120, 250.00, 1),
(4, 'Wymiana dysku na SSD', 'Wymiana dysku i migracja systemu', 60, 150.00, 1),
(4, 'Rozbudowa pamięci RAM', 'Montaż dodatkowej pamięci RAM', 30, 60.00, 1);

INSERT INTO employee_services (employee_id, service_id) VALUES
(1, 1), (1, 2), (1, 3), (1, 7), (1, 8),
(2, 1), (2, 4), (2, 5), (2, 6),
(3, 7), (3, 8), (3, 3),
(4, 1), (4, 3), (4, 5);

INSERT INTO employee_availability (employee_id, day_of_week, start_time, end_time) VALUES
(1, 1, '09:00', '17:00'), (1, 2, '09:00', '17:00'), (1, 3, '09:00', '17:00'),
(2, 2, '10:00', '18:00'), (2, 3, '10:00', '18:00'), (2, 4, '10:00', '18:00'),
(3, 1, '08:00', '16:00'), (3, 4, '08:00', '16:00'), (3, 5, '08:00', '14:00'),
(4, 1, '09:00', '15:00'), (4, 2, '09:00', '15:00'), (4, 5, '09:00', '13:00');

INSERT INTO employee_breaks (employee_id, day_of_week, start_time, end_time) VALUES
(1, 1, '12:00', '12:30'), (1, 2, '12:00', '12:30'), (1, 3, '12:00', '12:30'),
(2, 2, '14:00', '14:30'), (2, 3, '14:00', '14:30'), (2, 4, '14:00', '14:30');
INSERT INTO employee_time_off (employee_id, date_from, date_to, reason) VALUES
(1, '2026-12-23', '2026-12-31', 'Urlop świąteczny'),
(3, '2026-11-10', '2026-11-12', 'Szkolenie techniczne');

INSERT INTO reservations (user_id, employee_id, service_id, reservation_date, start_time, end_time, status_id, comment, price_at_booking, duration_at_booking) VALUES
(6, 1, 1, '2026-10-05', '09:00', '09:30', 2, 'Komputer nie uruchamia się', 50.00, 30),
(7, 2, 5, '2026-10-06', '11:00', '11:45', 4, 'Podejrzenie wirusa - klient zrezygnował', 80.00, 45),
(8, 4, 3, '2026-10-09', '09:00', '10:00', 1, 'Laptop grzeje się', 100.00, 60);

INSERT INTO reservation_status_history (reservation_id, old_status_id, new_status_id, changed_by) VALUES
(1, 1, 2, 1),
(2, 1, 4, 1);

INSERT INTO admin_logs (admin_id, action, target_table, target_id) VALUES
(1, 'confirm_reservation', 'reservations', 1),
(1, 'cancel_reservation', 'reservations', 2);

DROP VIEW IF EXISTS v_reservation_details;
CREATE VIEW v_reservation_details AS
SELECT
    r.id,
    r.reservation_date,
    r.start_time,
    r.end_time,
    r.price_at_booking,
    r.status_id,
    rs.code AS status_code,
    rs.label AS status_label,
    r.service_id,
    s.name AS service_name,
    sc.name AS category_name,
    r.employee_id,
    eu.name AS employee_name,
    eu.surname AS employee_surname,
    r.user_id AS client_id,
    cu.name AS client_name,
    cu.surname AS client_surname,
    cu.email AS client_email
FROM reservations r
JOIN reservation_statuses rs ON rs.id = r.status_id
JOIN services s ON s.id = r.service_id
JOIN service_categories sc ON sc.id = s.category_id
JOIN employees e ON e.id = r.employee_id
JOIN users eu ON eu.id = e.user_id
JOIN users cu ON cu.id = r.user_id;

DROP VIEW IF EXISTS v_employee_schedule;
CREATE VIEW v_employee_schedule AS
SELECT
    r.id AS reservation_id,
    r.reservation_date,
    r.start_time,
    r.end_time,
    r.status_id,
    rs.code AS status_code,
    rs.label AS status_label,
    r.employee_id,
    eu.name AS employee_name,
    eu.surname AS employee_surname,
    r.user_id AS client_id,
    cu.name AS client_name,
    cu.surname AS client_surname,
    cu.phone AS client_phone,
    r.service_id,
    s.name AS service_name,
    s.duration AS service_duration
FROM reservations r
JOIN reservation_statuses rs ON rs.id = r.status_id
JOIN employees e ON e.id = r.employee_id
JOIN users eu ON eu.id = e.user_id
JOIN users cu ON cu.id = r.user_id
JOIN services s ON s.id = r.service_id;

DELIMITER //

CREATE TRIGGER trg_reservations_no_overlap_insert
BEFORE INSERT ON reservations
FOR EACH ROW
BEGIN
    DECLARE overlap_count INT DEFAULT 0;

    SELECT COUNT(*)
    INTO overlap_count
    FROM reservations r
    JOIN reservation_statuses rs ON rs.id = r.status_id
    WHERE r.employee_id = NEW.employee_id
      AND r.reservation_date = NEW.reservation_date
      AND rs.code <> 'cancelled'
      AND NEW.start_time < r.end_time
      AND NEW.end_time > r.start_time;

    IF overlap_count > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Termin koliduje z istniejaca rezerwacja';
    END IF;
END//

CREATE TRIGGER trg_reservations_no_overlap_update
BEFORE UPDATE ON reservations
FOR EACH ROW
BEGIN
    DECLARE overlap_count INT DEFAULT 0;

    IF NEW.status_id <> OLD.status_id OR
       NEW.employee_id <> OLD.employee_id OR
       NEW.reservation_date <> OLD.reservation_date OR
       NEW.start_time <> OLD.start_time OR
       NEW.end_time <> OLD.end_time THEN
        SELECT COUNT(*)
        INTO overlap_count
        FROM reservations r
        JOIN reservation_statuses rs ON rs.id = r.status_id
        WHERE r.id <> OLD.id
          AND r.employee_id = NEW.employee_id
          AND r.reservation_date = NEW.reservation_date
          AND rs.code <> 'cancelled'
          AND NEW.start_time < r.end_time
          AND NEW.end_time > r.start_time
          AND (SELECT code FROM reservation_statuses WHERE id = NEW.status_id) <> 'cancelled';

        IF overlap_count > 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Termin koliduje z istniejaca rezerwacja';
        END IF;
    END IF;
END//

CREATE TRIGGER trg_reservations_activity_insert
AFTER INSERT ON reservations
FOR EACH ROW
BEGIN
    INSERT INTO user_activity (user_id, action, description)
    VALUES (
        NEW.user_id,
        'reservation_created',
        CONCAT('Utworzono rezerwację nr ', NEW.id)
    );
END//

CREATE TRIGGER trg_reservations_activity_status_update
AFTER UPDATE ON reservations
FOR EACH ROW
BEGIN
    IF NOT (NEW.status_id <=> OLD.status_id) THEN
        INSERT INTO user_activity (user_id, action, description)
        VALUES (
            NEW.user_id,
            'reservation_status_changed',
            CONCAT(
                'Zmieniono status rezerwacji nr ', NEW.id,
                ' z statusu ', OLD.status_id,
                ' na ', NEW.status_id
            )
        );
    END IF;
END//

DELIMITER ;