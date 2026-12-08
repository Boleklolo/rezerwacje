<?php
// ./src/Views/layout.php
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Rezerwacje') ?></title>
    <link rel="stylesheet" href="/css/style.css?v=20261205-2152">
    <script>window.APP_BASE_PATH = <?= json_encode(appBasePath(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script src="/js/skrypty.js" defer></script>

</head>
<body>
    <header>
        <nav>
            <a href="/">Strona główna</a>
            <?php if (empty($_SESSION['user'])): ?>
                <a href="/login">Logowanie</a>
                <a href="/register">Rejestracja</a>
            <?php else: ?>
                <?php if (($_SESSION['user']['role'] ?? '') === 'client'): ?>
                    <a href="/moje-rezerwacje">Moje rezerwacje</a>
                <?php elseif (($_SESSION['user']['role'] ?? '') === 'employee'): ?>
                    <a href="/pracownik/rezerwacje">Panel pracownika</a>
                <?php endif; ?>
                <a href="/profil">Moje konto</a>
                <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
                    <a href="/admin">Admin</a>
                <?php endif; ?>

                <a href="/logout">Wyloguj (<?= htmlspecialchars($_SESSION['user']['name']) ?>)</a>
            <?php endif; ?>
        </nav>
    </header>

    <main>
        <?= $content ?? '' ?>
    </main>

    <footer>
        <p>&copy; <?= date('Y') ?> System rezerwacji usług</p>
    </footer>
</body>
</html>