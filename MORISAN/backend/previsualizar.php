<?php

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/lib/VistaArchivo.php';

if (usuario_actual() === null) {
    http_response_code(401);
    echo '<p class="vacio">Inicia sesión para ver el archivo.</p>';
    exit;
}

$archivo = $_FILES['archivo'] ?? null;
if (!is_array($archivo) || (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo '<p class="vacio">No se pudo leer el archivo seleccionado.</p>';
    exit;
}

$extension = strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
if (!in_array($extension, ['xlsx', 'xls', 'csv', 'txt', 'xml'], true)) {
    http_response_code(400);
    echo '<p class="vacio">Ese formato se abre directo en el visor o no tiene una tabla que mostrar.</p>';
    exit;
}

$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . bin2hex(random_bytes(4)) . '.' . $extension;
if (!move_uploaded_file($archivo['tmp_name'], $temporal)) {
    http_response_code(400);
    echo '<p class="vacio">No se pudo preparar la vista previa.</p>';
    exit;
}
try {
    echo VistaArchivo::htmlTabla($temporal);
} catch (Throwable $e) {
    http_response_code(422);
    echo '<p class="vacio">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
} finally {
    @unlink($temporal);
}
