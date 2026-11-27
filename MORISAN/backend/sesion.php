<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function h(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function usuario_actual(): ?array
{
    if (empty($_SESSION['usuario']) || !is_array($_SESSION['usuario'])) {
        return null;
    }

    return $_SESSION['usuario'];
}

function requerir_sesion(): void
{
    if (usuario_actual() === null) {
        header('Location: login.php');
        exit;
    }
}

function url_morisan(string $destino): string
{
    $base = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/morisan/backend/x.php')));
    if ($base === '/' || $base === '.' || $base === '') {
        $base = '/morisan';
    }
    return rtrim($base, '/') . '/' . ltrim($destino, '/');
}
