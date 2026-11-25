<?php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class HomeController
{
    public function index(): void
    {
        $role = $_SESSION['user']['role'] ?? '';
        $stmt = Database::get()->query('
            SELECT s.name, s.description, s.price, s.duration, c.name AS category_name,
                   COUNT(DISTINCT CASE
                       WHEN e.active = 1 AND u.active = 1 THEN e.id
                   END) AS employee_count
            FROM services s
            JOIN service_categories c ON c.id = s.category_id
            LEFT JOIN employee_services es ON es.service_id = s.id
            LEFT JOIN employees e ON e.id = es.employee_id
            LEFT JOIN users u ON u.id = e.user_id
            WHERE s.active = 1
            GROUP BY s.id, s.name, s.description, s.price, s.duration, c.name
            ORDER BY c.name, s.name
        ');

        $employeeStmt = Database::get()->query('
            SELECT e.id AS employee_id, u.name, u.surname,
                   s.id AS service_id, s.name AS service_name
            FROM employees e
            JOIN users u ON u.id = e.user_id
            JOIN employee_services es ON es.employee_id = e.id
            JOIN services s ON s.id = es.service_id
            WHERE e.active = 1 AND u.active = 1 AND s.active = 1
            ORDER BY u.surname, u.name, s.name
        ');

        $employees = [];
        foreach ($employeeStmt->fetchAll(PDO::FETCH_ASSOC) as $employee) {
            $employeeId = (int)$employee['employee_id'];
            if (!isset($employees[$employeeId])) {
                $employees[$employeeId] = [
                    'name' => (string)$employee['name'],
                    'surname' => (string)$employee['surname'],
                    'services' => [],
                ];
            }

            $employees[$employeeId]['services'][] = [
                'id' => (int)$employee['service_id'],
                'name' => (string)$employee['service_name'],
            ];
        }

        $serviceCards = '';
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $service) {
            $description = trim((string)($service['description'] ?? ''));
            if ($description === '') {
                $description = 'Usługa dostępna w naszym serwisie.';
            }

            $availability = (int)$service['employee_count'] > 0
                ? 'Dostępni pracownicy: ' . (int)$service['employee_count']
                : 'Obecnie brak dostępnych pracowników';
            $serviceCards .= '
                <article class="service-card">
                    <p class="service-category">' . htmlspecialchars($service['category_name']) . '</p>
                    <h3>' . htmlspecialchars($service['name']) . '</h3>
                    <p>' . htmlspecialchars($description) . '</p>
                    <p class="service-meta">' . (int)$service['duration'] . ' min
                        <span>' . htmlspecialchars(number_format((float)$service['price'], 2, ',', ' ')) . ' zł</span>
                    </p>
                    <p class="service-availability">' . htmlspecialchars($availability) . '</p>
                </article>
            ';
        }

        $employeeCards = '';
        foreach ($employees as $employeeId => $employee) {
            $employeeName = htmlspecialchars($employee['name'] . ' ' . $employee['surname']);
            $serviceItems = '';
            foreach ($employee['services'] as $service) {
                $serviceName = htmlspecialchars($service['name']);
                if ($role === 'client') {
                    $serviceUrl = '/rezerwacja?service_id=' . $service['id'] . '&amp;employee_id=' . $employeeId;
                    $serviceItems .= '<li><a class="team-service-link" href="' . $serviceUrl . '">' . $serviceName . '</a></li>';
                } else {
                    $serviceItems .= '<li><span class="team-service-name">' . $serviceName . '</span></li>';
                }
            }

            $employeeCards .= '
                <article class="team-card">
                    <div class="team-card-heading">
                        <p class="team-role">Specjalista</p>
                        <h3>' . $employeeName . '</h3>
                    </div>
                    <p class="team-list-label">Obsługiwane usługi</p>
                    <ul class="team-services">' . $serviceItems . '</ul>
                </article>
            ';
        }

        $ctaUrl = match ($role) {
            'client' => '/rezerwacja',
            'employee' => '/pracownik/rezerwacje',
            'admin' => '/admin',
            default => '/login',
        };
        $ctaLabel = $role === 'client' ? 'Umów wizytę' : ($role === '' ? 'Zaloguj się, aby zarezerwować' : 'Przejdź do panelu');

        $content = '
            <section class="home-hero">
                <div class="home-hero-content">
                    <p class="eyebrow">Serwis komputerowy</p>
                    <h1>Umów fachową pomoc bez zbędnego czekania</h1>
                    <p>Wybierz usługę, pracownika i dogodny termin. Dostępność aktualizujemy na podstawie grafiku oraz trwających rezerwacji.</p>
                    <a class="btn" href="' . $ctaUrl . '">' . htmlspecialchars($ctaLabel) . '</a>
                </div>
            </section>
            <section class="home-services">
                <div class="section-heading">
                    <p class="eyebrow">Nasza oferta</p>
                    <h2>Usługi serwisowe</h2>
                    <p>Sprawdź zakres, czas trwania i cenę przed wyborem terminu.</p>
                </div>
                <div class="service-grid">
                    ' . ($serviceCards !== '' ? $serviceCards : '<p class="empty-state">Aktualnie nie ma aktywnych usług.</p>') . '
                </div>
            </section>
            <section class="home-team">
                <div class="section-heading">
                    <p class="eyebrow">Nasz zespół</p>
                    <h2>Poznaj naszych specjalistów</h2>
                    <p>Sprawdź, kto zajmuje się poszczególnymi usługami. Klienci mogą wybrać usługę, aby przejść do rezerwacji z właściwym pracownikiem.</p>
                </div>
                <div class="team-grid">
                    ' . ($employeeCards !== '' ? $employeeCards : '<p class="empty-state">Aktualnie nie ma pracowników z przypisanymi aktywnymi usługami.</p>') . '
                </div>
            </section>
        ';

        view('Strona główna', $content);
    }
}
