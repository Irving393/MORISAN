<?php

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/lib/LectorTabla.php';
require_once __DIR__ . '/lib/LectorPdf.php';
require_once __DIR__ . '/lib/Conciliar.php';
require_once __DIR__ . '/lib/Consultas.php';

if (usuario_actual() === null) {
    header('Location: ' . url_morisan('frontend/login.php'), true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url_morisan('frontend/nueva-conciliacion.php'), true, 303);
    exit;
}

function volver(string $codigo): void
{
    $destino = url_morisan('frontend/nueva-conciliacion.php?error=' . rawurlencode($codigo));
    header('Location: ' . $destino, true, 303);
    echo '<!DOCTYPE html><meta charset="utf-8"><p><a href="' . htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') . '">Volver al formulario</a></p>';
    exit;
}

$mes = trim($_POST['mes'] ?? '');
$anio = (int) ($_POST['anio'] ?? 0);
$rfc = strtoupper(trim($_POST['rfc'] ?? ''));
$meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

if (!in_array($mes, $meses, true) || $anio < 2000 || $anio > 2100) {
    volver('periodo');
}
if (!preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/', $rfc)) {
    volver('rfc');
}

$slots = ['fiscal', 'contable', 'bancario'];
$presentes = [];
foreach ($slots as $slot) {
    $archivo = $_FILES[$slot] ?? null;
    if (!is_array($archivo) || (int) $archivo['error'] === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    if ((int) $archivo['error'] !== UPLOAD_ERR_OK) {
        volver('tamano');
    }
    $presentes[$slot] = $archivo;
}
if ($presentes === []) {
    volver('archivos');
}

$directorio = dirname(__DIR__) . '/storage/uploads';
if (!is_dir($directorio) && !mkdir($directorio, 0775, true)) {
    volver('guardar');
}

$leidos = ['fiscal' => [], 'contable' => [], 'banco' => []];
$transaccion = false;
$origenDe = ['fiscal' => 'fiscal', 'contable' => 'contable', 'bancario' => 'banco'];
$nombres = ['fiscal' => '', 'contable' => '', 'banco' => ''];
$rutas = ['fiscal' => '', 'contable' => '', 'banco' => ''];

try {
    foreach ($presentes as $slot => $archivo) {
        $extension = strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, ['xlsx', 'xls', 'csv', 'txt', 'pdf', 'xml'], true)) {
            throw new RuntimeException('Formato no reconocido. Usa xlsx, xls, csv, xml o pdf.');
        }
        $nombreOriginal = basename(str_replace('\\', '/', (string) $archivo['name']));
        $destino = $directorio . '/' . date('YmdHis') . '-' . $slot . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }
        $origen = $origenDe[$slot];
        $nombres[$origen] = mb_substr($nombreOriginal, 0, 255);
        $rutas[$origen] = basename($destino);
        $filas = $extension === 'pdf' ? LectorPdf::leerEstadoCuenta($destino) : LectorTabla::leer($destino);
        foreach ($filas as &$fila) {
            $fila['origen'] = $origenDe[$slot];
        }
        unset($fila);
        $leidos[$origenDe[$slot]] = $filas;
    }

    $conexion = conectar();
    verificar_esquema($conexion);
    $conexion->begin_transaction();
    $transaccion = true;
    $idContribuyente = contribuyente_id($conexion, $rfc, trim($_POST['nombre'] ?? ''));
    $numeroMes = ['Enero' => 1, 'Febrero' => 2, 'Marzo' => 3, 'Abril' => 4, 'Mayo' => 5, 'Junio' => 6, 'Julio' => 7, 'Agosto' => 8, 'Septiembre' => 9, 'Octubre' => 10, 'Noviembre' => 11, 'Diciembre' => 12][$mes];
    $inicio = sprintf('%04d-%02d-01', $anio, $numeroMes);
    $fin = date('Y-m-t', strtotime($inicio));
    $id = crear_conciliacion($conexion, $idContribuyente, (int) usuario_actual()['id'], $inicio, $fin, 'Revisar');
    $tipoArchivo = ['fiscal' => 'fiscal', 'contable' => 'contable', 'banco' => 'bancario'];
    foreach ($leidos as $origen => $filas) {
        if ($rutas[$origen] === '') {
            continue;
        }
        $idArchivo = registrar_archivo($conexion, $id, $tipoArchivo[$origen], $nombres[$origen], strtolower(pathinfo($rutas[$origen], PATHINFO_EXTENSION)), $rutas[$origen], count($filas));
        if ($origen === 'fiscal') {
            guardar_fiscal($conexion, $idContribuyente, $idArchivo, $leidos[$origen]);
        } elseif ($origen === 'contable') {
            guardar_contable($conexion, $idArchivo, $leidos[$origen]);
        } else {
            guardar_banco($conexion, $idArchivo, $leidos[$origen]);
        }
    }
    $conciliacion = Conciliar::ejecutar($leidos['fiscal'], $leidos['contable'], $leidos['banco']);
    $ajusta = $conexion->prepare('UPDATE conciliaciones SET estado = ? WHERE id_conciliacion = ?');
    $ajusta->bind_param('si', $conciliacion['estado'], $id);
    $ajusta->execute();
    $ajusta->close();
    guardar_hallazgos($conexion, $id, (int) usuario_actual()['id'], $conciliacion['resultados']);
    $conexion->commit();
    $transaccion = false;
    $conexion->close();
} catch (RuntimeException $e) {
    if ($transaccion && isset($conexion) && $conexion instanceof mysqli) {
        $conexion->rollback();
    }
    volver($e->getMessage());
} catch (Throwable $e) {
    if ($transaccion && isset($conexion) && $conexion instanceof mysqli) {
        $conexion->rollback();
    }
    volver('proceso');
}

$destino = url_morisan('frontend/resultados.php?id=' . $id);
header('Location: ' . $destino, true, 303);
echo '<!DOCTYPE html><meta charset="utf-8"><p><a href="' . htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') . '">Ver resultados</a></p>';
exit;
