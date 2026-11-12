<?php
// ./src/Views/layout.php
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Rezerwacje') ?></title>
    <link rel="stylesheet" href="/css/style.css">
    <script src="/js/skrypty.js" defer></script>
    <!-- Czy MAK doda boostrapa? Oto jest pytanie -->
    <!-- Dzieki ze zostawiles miejsce ale nie -->
     <!-- ok -->
</head>
<body>
    <header>
        <nav>
            <a href="/">Strona główna</a>
            <?php if (empty($_SESSION['user'])): ?>
                <a href="/login">Logowanie</a>
                <a href="/register">Rejestracja</a>
            <?php else: ?>
                <a href="/moje-rezerwacje">Moje rezerwacje</a>
                <a href="/profil">Moje konto</a>
                <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
                    <a href="/admin">Admin</a>
                <?php endif; ?>
                <?php if (($_SESSION['user']['role'] ?? '') === 'employee'): ?>
                    <a href="/pracownik/rezerwacje">Panel pracownika</a>
                <?php endif; ?>
                <a href="/logout">Wyloguj (<?= htmlspecialchars($_SESSION['user']['name']) ?>)</a>
            <?php endif; ?>
        </nav>
    </header>

    <main>
        <?= $content ?? '' ?>
    </main>

    <footer>
        <p>&copy; 2026 予約システム (system rezerwacji po japonsku)</p>
    </footer>
</body>
</html>