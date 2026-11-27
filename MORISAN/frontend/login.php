<?php

require_once __DIR__ . '/../backend/sesion.php';

if (usuario_actual() !== null) {
    header('Location: dashboard.php');
    exit;
}

$mensajes = [
    'credenciales' => 'Correo o contraseña incorrectos.',
    'vacios' => 'Ingresa el correo y la contraseña.',
    'conexion' => 'No se pudo conectar con MySQL. Revisa el host y el puerto en backend/config.php.',
    'acceso' => 'MySQL rechazó el usuario o la contraseña de backend/config.php.',
    'basedatos' => 'No existe la base de datos indicada en backend/config.php. Ejecuta database/morisan.sql.',
    'tabla' => 'No existe la tabla de usuarios. Ejecuta database/morisan.sql.',
];

$clave = $_GET['error'] ?? '';
$mensaje = $mensajes[$clave] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión · MORISAN</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-login">
    <main class="login-caja">
        <section class="login-marca">
            <p class="login-sigla">MORISAN</p>
            <h1>Conciliación fiscal</h1>
            <p>Consulta de conciliaciones, inconsistencias y procesos anteriores desde un mismo lugar.</p>
        </section>
        <section class="login-formulario">
            <h2>Iniciar sesión</h2>
            <p class="login-ayuda">Usa el correo y la contraseña de tu cuenta.</p>
            <?php if ($mensaje !== ''): ?>
                <div class="alerta-login" role="alert"><?= h($mensaje) ?></div>
            <?php endif; ?>
            <form action="../backend/login.php" method="post" autocomplete="on">
                <div class="mb-3">
                    <label class="form-label" for="correo">Correo</label>
                    <input class="form-control" type="text" id="correo" name="correo" required autofocus placeholder="admin@gmail.com">
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Contraseña</label>
                    <input class="form-control" type="password" id="password" name="password" required>
                </div>
                <button class="btn btn-primario w-100" type="submit">Entrar</button>
            </form>
        </section>
    </main>
</body>
</html>
