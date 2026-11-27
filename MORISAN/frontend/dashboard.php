<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/lib/Consultas.php';
require_once __DIR__ . '/../backend/lib/Terminologia.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$conexion = conectar();
verificar_esquema($conexion);
$usuarioId = (int) usuario_actual()['id'];
$lista = listar_conciliaciones($conexion, $usuarioId);
$recientes = array_slice($lista, 0, 5);
$ultima = $lista[0] ?? null;
$diferencias = [];
if ($ultima !== null) {
    foreach (listar_resultados($conexion, (int) $ultima['id']) as $fila) {
        if ($fila['tipo'] === 'Coincidencia') {
            continue;
        }
        $diferencias[] = $fila;
        if (count($diferencias) >= 8) {
            break;
        }
    }
}
$totales = ['conciliaciones' => count($lista), 'diferencias' => 0, 'omisiones' => 0];
foreach ($lista as $fila) {
    $totales['diferencias'] += (int) $fila['diferencias'];
    $totales['omisiones'] += (int) $fila['omisiones'];
}
$conexion->close();

pagina_inicio('Dashboard', 'dashboard');
?>
<section class="resumen">
    <article class="tarjeta indicador">
        <span class="icono-ind ok"><i class="bi bi-check-circle-fill"></i></span>
        <div>
            <strong><?= (int) $totales['conciliaciones'] ?></strong>
            <span>Conciliaciones</span>
        </div>
    </article>
    <article class="tarjeta indicador">
        <span class="icono-ind warn"><i class="bi bi-exclamation-triangle-fill"></i></span>
        <div>
            <strong><?= (int) $totales['diferencias'] ?></strong>
            <span>Inconsistencias pendientes</span>
        </div>
    </article>
    <article class="tarjeta indicador">
        <span class="icono-ind danger"><i class="bi bi-x-circle-fill"></i></span>
        <div>
            <strong><?= (int) $totales['omisiones'] ?></strong>
            <span>Omisiones detectadas</span>
        </div>
    </article>
</section>

<div class="acciones-pagina">
    <a class="btn btn-primario" href="nueva-conciliacion.php"><i class="bi bi-plus-lg"></i> Nueva conciliación</a>
    <?php if ($ultima): ?>
        <div class="exportar">
            <button class="btn btn-contorno" type="button" data-exportar>
                <i class="bi bi-download"></i> Exportar
            </button>
            <div class="exportar-barra oculto">
                <a href="../backend/exportar.php?id=<?= (int) $ultima['id'] ?>&formato=pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                <a href="../backend/exportar.php?id=<?= (int) $ultima['id'] ?>&formato=word"><i class="bi bi-file-earmark-word"></i> Word</a>
                <a href="../backend/exportar.php?id=<?= (int) $ultima['id'] ?>&formato=csv"><i class="bi bi-filetype-csv"></i> CSV</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($lista === []): ?>
    <p class="aviso">Todavía no hay conciliaciones. Crea la primera desde Nueva conciliación.</p>
<?php endif; ?>

<section class="tarjeta bloque">
    <div class="bloque-titulo">
        <h2>Hallazgos de conciliación<?= $ultima ? ' · ' . h($ultima['mes'] . ' ' . $ultima['anio']) : '' ?></h2>
        <span><?= count($diferencias) ?> registros</span>
    </div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Folio</th>
                    <th>RFC</th>
                    <th>Fecha</th>
                    <th>Monto SAT</th>
                    <th>Monto contable</th>
                    <th>Monto banco</th>
                    <th>Estatus</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($diferencias as $fila): ?>
                    <tr>
                        <td><span class="tipo <?= h($fila['clase']) ?>"><?= h(Terminologia::tipoResultado((string) $fila['tipo'])) ?></span></td>
                        <td><?= h($fila['folio']) ?></td>
                        <td><?= h($fila['rfc']) ?></td>
                        <td><?= fecha_visible($fila['fecha']) ?></td>
                        <td><?= dinero($fila['monto_sat']) ?></td>
                        <td><?= dinero($fila['monto_contable']) ?></td>
                        <td><?= dinero($fila['monto_banco']) ?></td>
                        <td><?= etiqueta_estado($ultima['estado']) ?></td>
                        <td><a class="btn btn-ver" href="resultados.php?id=<?= (int) $ultima['id'] ?>">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="tarjeta bloque">
    <div class="bloque-titulo">
        <h2>Conciliaciones recientes</h2>
        <a href="historial.php">Ver todas</a>
    </div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead>
                <tr>
                    <th>Contribuyente</th>
                    <th>RFC</th>
                    <th>Periodo</th>
                    <th>Fecha de conciliación</th>
                    <th class="numero-centro">Inconsistencias</th>
                    <th>Estatus</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recientes as $fila): ?>
                    <tr>
                        <td><a class="enlace-fila" href="resultados.php?id=<?= (int) $fila['id'] ?>"><?= h($fila['contribuyente'] ?? $fila['rfc']) ?></a></td>
                        <td><?= h($fila['rfc']) ?></td>
                        <td><?= h($fila['mes'] . ' ' . $fila['anio']) ?></td>
                        <td><?= fecha_visible($fila['fecha']) ?></td>
                        <td class="numero numero-centro"><?= (int) $fila['diferencias'] ?></td>
                        <td><?= etiqueta_estado($fila['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
pagina_fin();
