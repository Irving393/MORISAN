<?php

require_once __DIR__ . '/../../backend/lib/Terminologia.php';

function pagina_inicio(string $titulo, string $activo): void
{
    $usuario = usuario_actual();
    $nombre = $usuario['nombre'] ?? '';
    $inicial = mb_strtoupper(mb_substr($nombre, 0, 1, 'UTF-8'), 'UTF-8');

    $principal = [
        'dashboard' => ['dashboard.php', 'bi-grid', 'Dashboard'],
        'nueva' => ['nueva-conciliacion.php', 'bi-plus-circle', 'Nueva conciliación'],
        'historial' => ['historial.php', 'bi-clock-history', 'Historial'],
    ];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($titulo) ?> · MORISAN</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/estilos.css?v=6">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="marca">
            <strong>MORISAN</strong>
            <span>Conciliación fiscal</span>
        </div>
        <nav class="menu">
            <?php foreach ($principal as $clave => [$href, $icono, $texto]): ?>
                <a class="<?= $activo === $clave ? 'activo' : '' ?>" href="<?= h($href) ?>">
                    <i class="bi <?= h($icono) ?>"></i>
                    <span><?= h($texto) ?></span>
                </a>
            <?php endforeach; ?>
            <p class="menu-grupo">Configuración</p>
            <a class="<?= $activo === 'ajustes' ? 'activo' : '' ?>" href="ajustes.php">
                <i class="bi bi-gear"></i>
                <span>Ajustes</span>
            </a>
            <p class="menu-grupo">Sesión</p>
            <a href="../backend/logout.php">
                <i class="bi bi-box-arrow-right"></i>
                <span>Cerrar sesión</span>
            </a>
        </nav>
    </aside>
    <main class="contenido">
        <header class="encabezado">
            <h1><?= h($titulo) ?></h1>
            <div class="usuario-top">
                <span class="avatar"><?= h($inicial) ?></span>
                <span class="nombre"><?= h($nombre) ?></span>
            </div>
        </header>
        <div class="cuerpo">
    <?php
}

function pagina_fin(): void
{
    ?>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/app.js?v=5"></script>
</body>
</html>
    <?php
}

function fecha_visible(?string $fecha): string
{
    if ($fecha === null || $fecha === '') {
        return '—';
    }
    $momento = date_create($fecha);
    return $momento === false ? $fecha : $momento->format('d/m/Y');
}

function dinero(mixed $monto): string
{
    if ($monto === null || $monto === '') {
        return '—';
    }
    return '$' . number_format((float) $monto, 2);
}

function etiqueta_estado(string $estado): string
{
    $clase = match ($estado) {
        'Conciliado' => 'ok',
        'Con diferencias' => 'warn',
        'Con omisiones' => 'danger',
        'Revisar' => 'info',
        default => 'muted',
    };

    return '<span class="estado ' . h($clase) . '">' . h(Terminologia::estado($estado)) . '</span>';
}
