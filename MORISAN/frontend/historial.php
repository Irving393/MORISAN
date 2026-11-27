<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/lib/Consultas.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$conexion = conectar();
verificar_esquema($conexion);
$filas = listar_conciliaciones($conexion, (int) usuario_actual()['id']);
$conexion->close();

$periodos = [];
$cuentas = ['Conciliado' => 0, 'Con diferencias' => 0, 'Con omisiones' => 0];
foreach ($filas as $fila) {
    $periodo = $fila['mes'] . ' ' . $fila['anio'];
    $periodos[$periodo] = $periodo;
    if (isset($cuentas[$fila['estado']])) {
        $cuentas[$fila['estado']]++;
    }
}

pagina_inicio('Historial de conciliaciones', 'historial');
?>
<section class="tarjeta bloque filtros">
    <div class="row g-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label" for="filtro-periodo">Periodo</label>
            <select class="form-select" id="filtro-periodo">
                <option value="">Todos los periodos</option>
                <?php foreach ($periodos as $periodo): ?>
                    <option value="<?= h($periodo) ?>"><?= h($periodo) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="filtro-rfc">RFC</label>
            <input class="form-control" type="text" id="filtro-rfc" placeholder="Buscar por RFC...">
        </div>
        <div class="col-md-2">
            <label class="form-label" for="filtro-estado">Estatus</label>
            <select class="form-select" id="filtro-estado">
                <option value="">Todos</option>
                <option>Conciliado</option>
                <option value="Con diferencias">Con inconsistencias</option>
                <option>Con omisiones</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="filtro-buscar">Buscar</label>
            <div class="filtros-botones">
                <input class="form-control" type="text" id="filtro-buscar" placeholder="RFC">
                <button class="btn btn-primario" type="button" id="btn-filtrar"><i class="bi bi-search"></i> Filtrar</button>
                <button class="btn btn-contorno" type="button" id="btn-limpiar"><i class="bi bi-x-lg"></i> Limpiar</button>
            </div>
        </div>
    </div>
    <div class="resumen-filtros">
        <span class="chip"><i class="bi bi-list-ul"></i> Total: <strong id="cuenta-total"><?= count($filas) ?></strong> conciliaciones</span>
        <span class="chip ok"><i class="bi bi-check-circle"></i> Conciliadas: <strong id="cuenta-ok"><?= (int) $cuentas['Conciliado'] ?></strong></span>
        <span class="chip warn"><i class="bi bi-exclamation-triangle"></i> Con inconsistencias: <strong id="cuenta-warn"><?= (int) $cuentas['Con diferencias'] ?></strong></span>
        <span class="chip danger"><i class="bi bi-x-circle"></i> Con omisiones: <strong id="cuenta-danger"><?= (int) $cuentas['Con omisiones'] ?></strong></span>
    </div>
</section>

<section class="tarjeta bloque">
    <div class="bloque-titulo">
        <h2>Conciliaciones registradas</h2>
        <span id="rango-tabla"><?= count($filas) === 0 ? 'Sin resultados' : 'Mostrando ' . count($filas) . ' registro' . (count($filas) === 1 ? '' : 's') ?></span>
    </div>
    <div class="tabla-contenedor">
        <table class="tabla" id="tabla-historial">
            <thead>
                <tr>
                    <th class="numero-centro">ID</th>
                    <th>Contribuyente</th>
                    <th>RFC</th>
                    <th>Periodo</th>
                    <th>Fecha de conciliación</th>
                    <th class="numero-centro">Registros SAT</th>
                    <th class="numero-centro">Registros contables</th>
                    <th class="numero-centro">Inconsistencias</th>
                    <th>Estatus</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($filas === []): ?>
                    <tr><td colspan="10">Todavía no hay conciliaciones. Crea la primera en Nueva conciliación.</td></tr>
                <?php endif; ?>
                <?php foreach ($filas as $fila): ?>
                    <tr
                        data-periodo="<?= h($fila['mes'] . ' ' . $fila['anio']) ?>"
                        data-rfc="<?= h($fila['rfc']) ?>"
                        data-estado="<?= h($fila['estado']) ?>"
                        data-texto="<?= h(mb_strtolower(($fila['contribuyente'] ?? '') . ' ' . $fila['rfc'] . ' ' . $fila['mes'] . ' ' . $fila['anio'], 'UTF-8')) ?>"
                    >
                        <td class="id-fila numero-centro">#<?= (int) $fila['id'] ?></td>
                        <td><?= h($fila['contribuyente'] ?? $fila['rfc']) ?></td>
                        <td><?= h($fila['rfc']) ?></td>
                        <td><?= h($fila['mes'] . ' ' . $fila['anio']) ?></td>
                        <td><?= fecha_visible($fila['fecha']) ?></td>
                        <td class="numero numero-centro"><?= (int) $fila['registros_sat'] ?></td>
                        <td class="numero numero-centro"><?= (int) $fila['registros_contables'] ?></td>
                        <td class="numero numero-centro <?= (int) $fila['diferencias'] > 0 ? 'numero-alerta' : '' ?>"><?= (int) $fila['diferencias'] ?></td>
                        <td><?= etiqueta_estado($fila['estado']) ?></td>
                        <td><a class="btn btn-ver" href="resultados.php?id=<?= (int) $fila['id'] ?>">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="vacio oculto" id="historial-vacio">No hay conciliaciones con esos filtros.</p>
</section>
<?php
pagina_fin();
