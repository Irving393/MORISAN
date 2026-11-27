<?php

require_once __DIR__ . '/Terminologia.php';

function verificar_esquema(mysqli $conexion): void
{
    $tablas = $conexion->query("SHOW TABLES LIKE 'cfdi'");
    if ($tablas && $tablas->num_rows > 0) {
        return;
    }
    http_response_code(500);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Base de datos</title>'
        . '<p>Falta crear las tablas. En MySQL ejecuta el archivo <strong>database/morisan.sql</strong> y vuelve a entrar.</p>';
    exit;
}

function contribuyente_id(mysqli $conexion, string $rfc, string $nombre): int
{
    $consulta = $conexion->prepare('SELECT id_contribuyente, nombre_razon_social FROM contribuyentes WHERE rfc = ?');
    $consulta->bind_param('s', $rfc);
    $consulta->execute();
    $fila = $consulta->get_result()->fetch_assoc();
    $consulta->close();
    if ($fila) {
        if ($nombre !== '' && $fila['nombre_razon_social'] !== $nombre) {
            $actualiza = $conexion->prepare('UPDATE contribuyentes SET nombre_razon_social = ? WHERE id_contribuyente = ?');
            $id = (int) $fila['id_contribuyente'];
            $actualiza->bind_param('si', $nombre, $id);
            $actualiza->execute();
            $actualiza->close();
        }
        return (int) $fila['id_contribuyente'];
    }
    if ($nombre === '') {
        $nombre = $rfc;
    }
    $inserta = $conexion->prepare('INSERT INTO contribuyentes (rfc, nombre_razon_social, activo) VALUES (?, ?, 1)');
    $inserta->bind_param('ss', $rfc, $nombre);
    $inserta->execute();
    $id = (int) $conexion->insert_id;
    $inserta->close();
    return $id;
}

function crear_conciliacion(mysqli $conexion, int $idContribuyente, int $idUsuario, string $inicio, string $fin, string $estado): int
{
    $tipo = 'mensual';
    $consulta = $conexion->prepare(
        'INSERT INTO conciliaciones (id_contribuyente, id_usuario, tipo_periodo, fecha_inicio, fecha_fin, fecha_ejecucion, estado)
         VALUES (?, ?, ?, ?, ?, NOW(), ?)'
    );
    $consulta->bind_param('iissss', $idContribuyente, $idUsuario, $tipo, $inicio, $fin, $estado);
    $consulta->execute();
    $id = (int) $conexion->insert_id;
    $consulta->close();
    return $id;
}

function registrar_archivo(mysqli $conexion, int $idConciliacion, string $tipo, string $nombre, string $formato, string $ruta, int $registros): int
{
    $estado = $registros > 0 ? 'procesado' : 'con_errores';
    $observacion = $registros . ' registros leídos';
    $consulta = $conexion->prepare(
        'INSERT INTO archivos_importados (id_conciliacion, tipo_fuente, nombre_archivo, formato, fecha_carga, estado_importacion, observacion, ruta_archivo)
         VALUES (?, ?, ?, ?, NOW(), ?, ?, ?)'
    );
    $consulta->bind_param('issssss', $idConciliacion, $tipo, $nombre, $formato, $estado, $observacion, $ruta);
    $consulta->execute();
    $id = (int) $conexion->insert_id;
    $consulta->close();
    return $id;
}

function guardar_fiscal(mysqli $conexion, int $idContribuyente, int $idArchivo, array &$filas): void
{
    $cfdi = $conexion->prepare(
        'INSERT INTO cfdi (id_contribuyente, id_archivo, uuid, folio, rfc_emisor, rfc_receptor, fecha_emision, tipo_comprobante, metodo_pago, importe_total, moneda)
         VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, NULLIF(?, \'\'), ?, \'MXN\')'
    );
    $pago = $conexion->prepare(
        'INSERT INTO pagos (id_contribuyente, id_archivo, id_cfdi_rep, fecha_pago, importe_pago, moneda, referencia_pago)
         VALUES (?, ?, ?, NULLIF(?, \'\'), ?, \'MXN\', ?)'
    );
    foreach ($filas as &$fila) {
        $uuid = substr((string) ($fila['folio'] !== '' ? $fila['folio'] : ($fila['relacionado'] ?? '')), 0, 36);
        if ($uuid === '') {
            $uuid = substr(bin2hex(random_bytes(18)), 0, 36);
        }
        $folio = substr((string) $fila['folio'], 0, 50);
        $rfcEmisor = substr((string) $fila['rfc'], 0, 13);
        $rfcReceptor = '';
        $fecha = (string) ($fila['fecha'] ?? '');
        $tipo = substr((string) ($fila['efecto'] !== '' ? $fila['efecto'] : 'I'), 0, 15);
        $metodo = '';
        $importe = round((float) $fila['monto'], 2);
        $cfdi->bind_param('iisssssssd', $idContribuyente, $idArchivo, $uuid, $folio, $rfcEmisor, $rfcReceptor, $fecha, $tipo, $metodo, $importe);
        $cfdi->execute();
        $fila['id_cfdi'] = (int) $conexion->insert_id;
        $fila['id_pago'] = null;
        if (strtoupper($tipo) === 'P') {
            $referencia = substr((string) (($fila['relacionado'] ?? '') !== '' ? $fila['relacionado'] : $folio), 0, 100);
            $idCfdi = (int) $fila['id_cfdi'];
            $pago->bind_param('iiisds', $idContribuyente, $idArchivo, $idCfdi, $fecha, $importe, $referencia);
            $pago->execute();
            $fila['id_pago'] = (int) $conexion->insert_id;
        }
    }
    unset($fila);
    $cfdi->close();
    $pago->close();
    aplicar_pagos($conexion, $idArchivo);
}

function aplicar_pagos(mysqli $conexion, int $idArchivo): void
{
    $pagos = $conexion->query(
        'SELECT id_pago, id_contribuyente, id_cfdi_rep, importe_pago, referencia_pago, fecha_pago
         FROM pagos WHERE id_archivo = ' . (int) $idArchivo . ' ORDER BY fecha_pago, id_pago'
    );
    $inserta = $conexion->prepare(
        'INSERT INTO aplicaciones_pago (id_pago, id_cfdi_factura, numero_parcialidad, importe_aplicado, saldo_anterior, saldo_pendiente)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    while ($pago = $pagos->fetch_assoc()) {
        $referencia = strtoupper(trim((string) $pago['referencia_pago']));
        if (!preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/', $referencia)) {
            continue;
        }
        $busca = $conexion->prepare(
            'SELECT id_cfdi, importe_total FROM cfdi WHERE id_contribuyente = ? AND uuid = ? AND id_cfdi <> ? LIMIT 1'
        );
        $idContribuyente = (int) $pago['id_contribuyente'];
        $idRep = (int) $pago['id_cfdi_rep'];
        $busca->bind_param('isi', $idContribuyente, $referencia, $idRep);
        $busca->execute();
        $factura = $busca->get_result()->fetch_assoc();
        $busca->close();
        if (!$factura) {
            continue;
        }
        $suma = $conexion->prepare('SELECT COALESCE(SUM(importe_aplicado), 0) AS pagado, COUNT(*) AS partes FROM aplicaciones_pago WHERE id_cfdi_factura = ?');
        $idFactura = (int) $factura['id_cfdi'];
        $suma->bind_param('i', $idFactura);
        $suma->execute();
        $acumulado = $suma->get_result()->fetch_assoc();
        $suma->close();
        $saldoAnterior = round((float) $factura['importe_total'] - (float) $acumulado['pagado'], 2);
        $aplicado = round(min((float) $pago['importe_pago'], max($saldoAnterior, 0)), 2);
        $saldo = round($saldoAnterior - $aplicado, 2);
        $parcialidad = (int) $acumulado['partes'] + 1;
        $idPago = (int) $pago['id_pago'];
        $inserta->bind_param('iiiddd', $idPago, $idFactura, $parcialidad, $aplicado, $saldoAnterior, $saldo);
        $inserta->execute();
    }
    $inserta->close();
}

function guardar_contable(mysqli $conexion, int $idArchivo, array &$filas): void
{
    $consulta = $conexion->prepare(
        'INSERT INTO registros_contables (id_archivo, fecha_registro, referencia_poliza, cuenta_contable, concepto, cargo, abono, uuid_referencia)
         VALUES (?, NULLIF(?, \'\'), ?, ?, ?, ?, ?, NULLIF(?, \'\'))'
    );
    foreach ($filas as &$fila) {
        $fecha = (string) ($fila['fecha'] ?? '');
        $poliza = mb_substr((string) $fila['folio'], 0, 100);
        $cuenta = mb_substr((string) $fila['nombre'], 0, 100);
        $concepto = mb_substr(trim($fila['concepto'] . ' ' . $fila['nombre']), 0, 255);
        $monto = round((float) $fila['monto'], 2);
        $texto = strtoupper($fila['concepto'] . ' ' . $fila['nombre']);
        $esAbono = (int) $fila['signo'] > 0 || preg_match('/\b(ABONO|INGRESO|VENTA|DEPOSITO)\b/', $texto);
        $cargo = $esAbono ? 0 : $monto;
        $abono = $esAbono ? $monto : 0;
        $uuid = substr((string) $fila['folio'], 0, 36);
        $consulta->bind_param('issssdds', $idArchivo, $fecha, $poliza, $cuenta, $concepto, $cargo, $abono, $uuid);
        $consulta->execute();
        $fila['id_registro'] = (int) $conexion->insert_id;
    }
    unset($fila);
    $consulta->close();
}

function guardar_banco(mysqli $conexion, int $idArchivo, array &$filas): void
{
    $consulta = $conexion->prepare(
        'INSERT INTO movimientos_bancarios (id_archivo, fecha_movimiento, tipo_movimiento, importe, moneda, referencia_bancaria, concepto)
         VALUES (?, NULLIF(?, \'\'), ?, ?, \'MXN\', ?, ?)'
    );
    foreach ($filas as &$fila) {
        $fecha = (string) ($fila['fecha'] ?? '');
        $tipo = (int) $fila['signo'] > 0 ? 'deposito' : 'retiro';
        $importe = round((float) $fila['monto'], 2);
        $referencia = mb_substr((string) $fila['folio'], 0, 100);
        $concepto = mb_substr(trim($fila['concepto'] . ' ' . $fila['rfc']), 0, 255);
        $consulta->bind_param('issdss', $idArchivo, $fecha, $tipo, $importe, $referencia, $concepto);
        $consulta->execute();
        $fila['id_movimiento'] = (int) $conexion->insert_id;
    }
    unset($fila);
    $consulta->close();
}

function guardar_hallazgos(mysqli $conexion, int $idConciliacion, int $idUsuario, array $resultados): void
{
    $coincidencia = $conexion->prepare(
        'INSERT INTO coincidencias (id_conciliacion, criterio_coincidencia, fecha_deteccion) VALUES (?, ?, NOW())'
    );
    $detalle = $conexion->prepare(
        'INSERT INTO detalle_coincidencias (id_coincidencia, id_cfdi, id_pago, id_registro_contable, id_movimiento)
         VALUES (?, NULLIF(?, 0), NULLIF(?, 0), NULLIF(?, 0), NULLIF(?, 0))'
    );
    $diferencia = $conexion->prepare(
        'INSERT INTO diferencias (id_conciliacion, tipo_diferencia, descripcion, uuid_referencia, referencia_contable, referencia_bancaria, importe_fiscal, importe_contable, importe_bancario, estado_revision, explicacion, rfc, fecha)
         VALUES (?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), \'pendiente\', ?, NULLIF(?, \'\'), NULLIF(?, \'\'))'
    );
    foreach ($resultados as $fila) {
        $idCfdi = (int) ($fila['id_cfdi'] ?? 0);
        $idPago = (int) ($fila['id_pago'] ?? 0);
        $idRegistro = (int) ($fila['id_registro'] ?? 0);
        $idMovimiento = (int) ($fila['id_movimiento'] ?? 0);
        $tipoResultado = Terminologia::tipoResultado((string) $fila['tipo']);
        if ($tipoResultado === 'Coincidencia' || $tipoResultado === 'Inconsistencia de importe') {
            $criterio = $tipoResultado === 'Coincidencia' ? 'Folio, RFC, importe o fecha' : 'Misma operación con importe distinto';
            $coincidencia->bind_param('is', $idConciliacion, $criterio);
            $coincidencia->execute();
            $idCoincidencia = (int) $conexion->insert_id;
            $detalle->bind_param('iiiii', $idCoincidencia, $idCfdi, $idPago, $idRegistro, $idMovimiento);
            $detalle->execute();
        }
        if ($tipoResultado === 'Coincidencia') {
            continue;
        }
        $tipo = match ($tipoResultado) {
            'Inconsistencia de importe' => 'importe',
            'Duplicado' => 'duplicado',
            default => 'omision',
        };
        $uuid = substr((string) $fila['folio'], 0, 36);
        $referenciaContable = $idRegistro > 0 ? substr((string) $fila['folio'], 0, 100) : '';
        $referenciaBanco = $idMovimiento > 0 ? substr((string) $fila['folio'], 0, 100) : '';
        $fiscal = $fila['monto_sat'] === null ? '' : number_format((float) $fila['monto_sat'], 2, '.', '');
        $contable = $fila['monto_contable'] === null ? '' : number_format((float) $fila['monto_contable'], 2, '.', '');
        $banco = $fila['monto_banco'] === null ? '' : number_format((float) $fila['monto_banco'], 2, '.', '');
        $explicacion = (string) $fila['detalle'];
        $descripcion = (string) $fila['detalle'];
        $rfc = substr((string) $fila['rfc'], 0, 13);
        $fecha = substr((string) $fila['fecha'], 0, 10);
        $diferencia->bind_param('isssssssssss', $idConciliacion, $tipo, $descripcion, $uuid, $referenciaContable, $referenciaBanco, $fiscal, $contable, $banco, $explicacion, $rfc, $fecha);
        $diferencia->execute();
    }
    $coincidencia->close();
    $detalle->close();
    $diferencia->close();
}

function listar_conciliaciones(mysqli $conexion, int $usuarioId): array
{
    $consulta = $conexion->prepare(
        "SELECT c.id_conciliacion AS id, ct.rfc, ct.nombre_razon_social AS contribuyente, c.fecha_inicio, c.fecha_ejecucion AS fecha, c.estado,
            (SELECT COUNT(*) FROM cfdi f JOIN archivos_importados a ON a.id_archivo = f.id_archivo WHERE a.id_conciliacion = c.id_conciliacion) AS registros_sat,
            (SELECT COUNT(*) FROM registros_contables r JOIN archivos_importados a ON a.id_archivo = r.id_archivo WHERE a.id_conciliacion = c.id_conciliacion) AS registros_contables,
            (SELECT COUNT(*) FROM movimientos_bancarios m JOIN archivos_importados a ON a.id_archivo = m.id_archivo WHERE a.id_conciliacion = c.id_conciliacion) AS registros_banco,
            (SELECT COUNT(*) FROM coincidencias co WHERE co.id_conciliacion = c.id_conciliacion AND co.criterio_coincidencia NOT LIKE 'Misma operación%') AS coincidencias,
            (SELECT COUNT(*) FROM diferencias d WHERE d.id_conciliacion = c.id_conciliacion AND d.tipo_diferencia IN ('importe', 'duplicado')) AS diferencias,
            (SELECT COUNT(*) FROM diferencias d WHERE d.id_conciliacion = c.id_conciliacion AND d.tipo_diferencia = 'omision') AS omisiones
         FROM conciliaciones c
         JOIN contribuyentes ct ON ct.id_contribuyente = c.id_contribuyente
         WHERE c.id_usuario = ?
         ORDER BY c.id_conciliacion DESC"
    );
    $consulta->bind_param('i', $usuarioId);
    $consulta->execute();
    $filas = $consulta->get_result()->fetch_all(MYSQLI_ASSOC);
    $consulta->close();
    foreach ($filas as &$fila) {
        $fila = presentar_periodo($fila);
    }
    unset($fila);
    return $filas;
}

function obtener_conciliacion(mysqli $conexion, int $usuarioId, int $id): ?array
{
    $lista = listar_conciliaciones($conexion, $usuarioId);
    foreach ($lista as $fila) {
        if ((int) $fila['id'] === $id) {
            $fila['aviso'] = aviso_periodo($conexion, $id);
            $archivos = $conexion->query(
                'SELECT tipo_fuente, nombre_archivo, ruta_archivo FROM archivos_importados WHERE id_conciliacion = ' . (int) $id
            );
            $fila['nombre_fiscal'] = '';
            $fila['ruta_fiscal'] = '';
            $fila['nombre_contable'] = '';
            $fila['ruta_contable'] = '';
            $fila['nombre_banco'] = '';
            $fila['ruta_banco'] = '';
            while ($archivo = $archivos->fetch_assoc()) {
                $clave = $archivo['tipo_fuente'] === 'bancario' ? 'banco' : $archivo['tipo_fuente'];
                $fila['nombre_' . $clave] = $archivo['nombre_archivo'];
                $fila['ruta_' . $clave] = $archivo['ruta_archivo'];
            }
            return $fila;
        }
    }
    return null;
}

function listar_resultados(mysqli $conexion, int $conciliacionId): array
{
    $filas = [];
    $coincidencias = $conexion->query(
        'SELECT co.id_coincidencia, co.criterio_coincidencia, d.id_cfdi, d.id_pago, d.id_registro_contable, d.id_movimiento
         FROM coincidencias co
         LEFT JOIN detalle_coincidencias d ON d.id_coincidencia = co.id_coincidencia
         WHERE co.id_conciliacion = ' . (int) $conciliacionId . '
         ORDER BY co.id_coincidencia'
    );
    while ($fila = $coincidencias->fetch_assoc()) {
        $fiscal = monto_cfdi($conexion, (int) $fila['id_cfdi']);
        $contable = monto_contable($conexion, (int) $fila['id_registro_contable']);
        $banco = monto_banco($conexion, (int) $fila['id_movimiento']);
        $montos = array_filter([$fiscal['monto'] ?? null, $contable['monto'] ?? null, $banco['monto'] ?? null], fn ($m) => $m !== null);
        $diferencia = $montos === [] ? 0 : max($montos) - min($montos);
        $esImporte = $diferencia > 0.05;
        $origen = $fiscal ?: ($contable ?: ($banco ?: ['folio' => '', 'rfc' => '', 'fecha' => '']));
        $filas[] = [
            'tipo' => $esImporte ? 'Inconsistencia de importe' : 'Coincidencia',
            'clase' => $esImporte ? 'importe' : 'pago',
            'folio' => $origen['folio'] ?? '',
            'rfc' => $origen['rfc'] ?? '',
            'fecha' => $origen['fecha'] ?? '',
            'monto_sat' => $fiscal['monto'] ?? null,
            'monto_contable' => $contable['monto'] ?? null,
            'monto_banco' => $banco['monto'] ?? null,
            'detalle' => $fila['criterio_coincidencia'],
        ];
    }
    $diferencias = $conexion->query(
        "SELECT tipo_diferencia, descripcion, uuid_referencia, rfc, fecha, importe_fiscal, importe_contable, importe_bancario, explicacion
         FROM diferencias
         WHERE id_conciliacion = " . (int) $conciliacionId . " AND tipo_diferencia IN ('duplicado', 'omision')
         ORDER BY id_diferencia"
    );
    while ($fila = $diferencias->fetch_assoc()) {
        $filas[] = [
            'tipo' => $fila['tipo_diferencia'] === 'duplicado' ? 'Duplicado' : 'Omisión',
            'clase' => $fila['tipo_diferencia'] === 'duplicado' ? 'duplicado' : 'omision',
            'folio' => $fila['uuid_referencia'] ?? '',
            'rfc' => $fila['rfc'] ?? '',
            'fecha' => substr((string) ($fila['fecha'] ?? ''), 0, 10),
            'monto_sat' => $fila['importe_fiscal'],
            'monto_contable' => $fila['importe_contable'],
            'monto_banco' => $fila['importe_bancario'],
            'detalle' => $fila['explicacion'] ?: $fila['descripcion'],
        ];
    }
    return $filas;
}

function presentar_periodo(array $fila): array
{
    $meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    $momento = strtotime((string) $fila['fecha_inicio']);
    $fila['mes'] = $meses[(int) date('n', $momento)] ?? '';
    $fila['anio'] = date('Y', $momento);
    return $fila;
}

function aviso_periodo(mysqli $conexion, int $idConciliacion): string
{
    $rangos = [];
    $consultas = [
        'fiscal' => 'SELECT MIN(fecha_emision) AS inicio, MAX(fecha_emision) AS fin FROM cfdi f JOIN archivos_importados a ON a.id_archivo = f.id_archivo WHERE a.id_conciliacion = ' . (int) $idConciliacion,
        'contable' => 'SELECT MIN(fecha_registro) AS inicio, MAX(fecha_registro) AS fin FROM registros_contables r JOIN archivos_importados a ON a.id_archivo = r.id_archivo WHERE a.id_conciliacion = ' . (int) $idConciliacion,
        'banco' => 'SELECT MIN(fecha_movimiento) AS inicio, MAX(fecha_movimiento) AS fin FROM movimientos_bancarios m JOIN archivos_importados a ON a.id_archivo = m.id_archivo WHERE a.id_conciliacion = ' . (int) $idConciliacion,
    ];
    foreach ($consultas as $origen => $sql) {
        $fila = $conexion->query($sql)->fetch_assoc();
        if (!empty($fila['inicio']) && !empty($fila['fin'])) {
            $rangos[$origen] = [$fila['inicio'], $fila['fin']];
        }
    }
    $claves = array_keys($rangos);
    $cruces = [];
    for ($i = 0; $i < count($claves); $i++) {
        for ($j = $i + 1; $j < count($claves); $j++) {
            if ($rangos[$claves[$i]][0] > $rangos[$claves[$j]][1] || $rangos[$claves[$j]][0] > $rangos[$claves[$i]][1]) {
                $cruces[] = $claves[$i] . ' (' . substr($rangos[$claves[$i]][0], 0, 10) . ' a ' . substr($rangos[$claves[$i]][1], 0, 10) . ') y '
                    . $claves[$j] . ' (' . substr($rangos[$claves[$j]][0], 0, 10) . ' a ' . substr($rangos[$claves[$j]][1], 0, 10) . ')';
            }
        }
    }
    if ($cruces === []) {
        return '';
    }
    return 'Estos archivos no cubren el mismo periodo, así que la mayoría de los movimientos queda como omisión: ' . implode('; ', $cruces) . '.';
}

function monto_cfdi(mysqli $conexion, int $id): ?array
{
    if ($id === 0) {
        return null;
    }
    $fila = $conexion->query('SELECT folio, rfc_emisor AS rfc, fecha_emision AS fecha, importe_total AS monto FROM cfdi WHERE id_cfdi = ' . $id)->fetch_assoc();
    return $fila ? ['folio' => $fila['folio'], 'rfc' => $fila['rfc'], 'fecha' => substr((string) $fila['fecha'], 0, 10), 'monto' => (float) $fila['monto']] : null;
}

function monto_contable(mysqli $conexion, int $id): ?array
{
    if ($id === 0) {
        return null;
    }
    $fila = $conexion->query('SELECT referencia_poliza AS folio, fecha_registro AS fecha, cargo, abono FROM registros_contables WHERE id_registro_contable = ' . $id)->fetch_assoc();
    if (!$fila) {
        return null;
    }
    $monto = (float) $fila['cargo'] > 0 ? (float) $fila['cargo'] : (float) $fila['abono'];
    return ['folio' => $fila['folio'], 'rfc' => '', 'fecha' => substr((string) $fila['fecha'], 0, 10), 'monto' => $monto];
}

function monto_banco(mysqli $conexion, int $id): ?array
{
    if ($id === 0) {
        return null;
    }
    $fila = $conexion->query('SELECT referencia_bancaria AS folio, fecha_movimiento AS fecha, importe AS monto FROM movimientos_bancarios WHERE id_movimiento = ' . $id)->fetch_assoc();
    return $fila ? ['folio' => $fila['folio'], 'rfc' => '', 'fecha' => substr((string) $fila['fecha'], 0, 10), 'monto' => (float) $fila['monto']] : null;
}
