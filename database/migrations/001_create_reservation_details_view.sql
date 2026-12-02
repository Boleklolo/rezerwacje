CREATE OR REPLACE VIEW v_reservation_details AS
SELECT
    r.id AS reservation_id,
    r.employee_id,
    r.user_id AS client_id,
    r.service_id,
    r.reservation_date,
    r.start_time,
    r.end_time,
    r.price_at_booking,
    rs.code AS status_code,
    rs.label AS status_label,
    s.name AS service_name,
    client.name AS client_name,
    client.surname AS client_surname,
    employee.name AS employee_name,
    employee.surname AS employee_surname
FROM reservations r
JOIN reservation_statuses rs ON rs.id = r.status_id
JOIN services s ON s.id = r.service_id
JOIN users client ON client.id = r.user_id
JOIN employees e ON e.id = r.employee_id
JOIN users employee ON employee.id = e.user_id;
