<?php
// ./src/helpers.php   

function view(string $title, string $content): void
{
    require __DIR__ . '/Views/layout.php'; // Magiczne dolaczenie css
}