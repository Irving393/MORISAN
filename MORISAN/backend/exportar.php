<?php

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/lib/Consultas.php';
require_once __DIR__ . '/lib/FiltroResultados.php';
require_once __DIR__ . '/lib/Reporte.php';

if (usuario_actual() === null) {
    header('Location: ' . url_morisan('frontend/login.php'), true, 303);
    exit;
}

$conexion = conectar();
verificar_esquema($conexion);
$usuarioId = (int) usuario_actual()['id'];
$id = (int) ($_GET['id'] ?? 0);
if ($id === 0) {
    $lista = listar_conciliaciones($conexion, $usuarioId);
    $id = (int) ($lista[0]['id'] ?? 0);
}
$conciliacion = $id > 0 ? obtener_conciliacion($conexion, $usuarioId, $id) : null;
if ($conciliacion === null) {
    $conexion->close();
    header('Location: ' . url_morisan('frontend/dashboard.php'), true, 303);
    exit;
}
$filas = listar_resultados($conexion, $id);
$conexion->close();
if (isset($_GET['filtros'])) {
    $filas = FiltroResultados::filtrar(
        $filas,
        FiltroResultados::seleccionadas($_GET['tipo'] ?? [])
    );
}

$formato = $_GET['formato'] ?? 'csv';
$nombre = 'conciliacion-' . $id;
if ($formato === 'pdf') {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombre . '.pdf"');
    echo Reporte::pdf($conciliacion, $filas);
    exit;
}
if ($formato === 'word') {
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $nombre . '.docx"');
    echo Reporte::word($conciliacion, $filas);
    exit;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombre . '.csv"');
echo "\xEF\xBB\xBF";
$salida = fopen('php://output', 'w');
fputcsv($salida, ['Tipo', 'Folio', 'RFC', 'Fecha', 'Monto SAT', 'Monto contable', 'Monto banco', 'Detalle']);
foreach ($filas as $fila) {
    fputcsv($salida, [
        Terminologia::tipoResultado((string) $fila['tipo']),
        $fila['folio'],
        $fila['rfc'],
        $fila['fecha'],
        $fila['monto_sat'],
        $fila['monto_contable'],
        $fila['monto_banco'],
        $fila['detalle'],
    ]);
}
fclose($salida);
