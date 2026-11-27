<?php

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url_morisan('frontend/login.php'), true, 303);
    exit;
}

$correo = trim($_POST['correo'] ?? '');
$password = $_POST['password'] ?? '';

if ($correo === '' || $password === '') {
    header('Location: ' . url_morisan('frontend/login.php?error=vacios'), true, 303);
    exit;
}

try {
    $conexion = conectar();
    $tabla = DB_TABLA_USUARIOS;
    $consulta = $conexion->prepare(
        "SELECT id, nombre, correo, password
         FROM {$tabla}
         WHERE correo = ? OR nombre = ?
         LIMIT 1"
    );
    $consulta->bind_param('ss', $correo, $correo);
    $consulta->execute();
    $usuario = $consulta->get_result()->fetch_assoc();
    $consulta->close();
    $conexion->close();
} catch (mysqli_sql_exception $e) {
    $codigo = (int) $e->getCode();
    $error = match ($codigo) {
        1049 => 'basedatos',
        1146 => 'tabla',
        1045 => 'acceso',
        default => 'conexion',
    };
    header('Location: ' . url_morisan('frontend/login.php?error=' . $error), true, 303);
    exit;
}

$coincide = is_array($usuario) && hash_equals((string) $usuario['password'], $password);

if (!$coincide) {
    header('Location: ' . url_morisan('frontend/login.php?error=credenciales'), true, 303);
    exit;
}

session_regenerate_id(true);
$_SESSION['usuario'] = [
    'id' => (int) $usuario['id'],
    'nombre' => $usuario['nombre'],
    'correo' => $usuario['correo'],
];

header('Location: ' . url_morisan('frontend/dashboard.php'), true, 303);
exit;
