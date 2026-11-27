<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/lib/Consultas.php';
require_once __DIR__ . '/../backend/lib/FiltroResultados.php';
require_once __DIR__ . '/../backend/lib/Terminologia.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$conexion = conectar();
verificar_esquema($conexion);
$conciliacion = obtener_conciliacion($conexion, (int) usuario_actual()['id'], (int) ($_GET['id'] ?? 0));
$filas = $conciliacion ? listar_resultados($conexion, (int) $conciliacion['id']) : [];
$conexion->close();
$tiposFiltro = FiltroResultados::seleccionadas(
    isset($_GET['filtros']) ? ($_GET['tipo'] ?? []) : null
);
$parametrosFiltro = http_build_query([
    'filtros' => '1',
    'tipo' => $tiposFiltro,
]);

pagina_inicio('Resultados de la conciliación', 'historial');
?>
<?php if ($conciliacion === null): ?>
    <section class="tarjeta bloque">
        <p class="vacio">No se encontró esa conciliación.</p>
        <a href="historial.php">Volver al historial</a>
    </section>
<?php else: ?>
    <section class="resumen">
        <article class="tarjeta indicador">
            <span class="icono-ind ok"><i class="bi bi-check-circle-fill"></i></span>
            <div>
                <strong><?= (int) $conciliacion['coincidencias'] ?></strong>
                <span>Coincidencias</span>
            </div>
        </article>
        <article class="tarjeta indicador">
            <span class="icono-ind warn"><i class="bi bi-exclamation-triangle-fill"></i></span>
            <div>
                <strong><?= (int) $conciliacion['diferencias'] ?></strong>
                <span>Inconsistencias</span>
            </div>
        </article>
        <article class="tarjeta indicador">
            <span class="icono-ind danger"><i class="bi bi-x-circle-fill"></i></span>
            <div>
                <strong><?= (int) $conciliacion['omisiones'] ?></strong>
                <span>Omisiones</span>
            </div>
        </article>
    </section>

    <section class="tarjeta bloque">
        <div class="bloque-titulo">
            <h2><?= h(($conciliacion['contribuyente'] ?? '') !== '' && ($conciliacion['contribuyente'] ?? '') !== $conciliacion['rfc'] ? $conciliacion['contribuyente'] . ' · ' . $conciliacion['rfc'] : $conciliacion['rfc']) ?> · <?= h($conciliacion['mes'] . ' ' . $conciliacion['anio']) ?></h2>
            <div class="acciones-resultado">
                <?= etiqueta_estado($conciliacion['estado']) ?>
                <div class="exportar">
                    <button class="btn btn-contorno" type="button" data-exportar>
                        <i class="bi bi-download"></i> Exportar
                    </button>
                    <div class="exportar-barra oculto">
                        <a data-exportar-filtrado href="../backend/exportar.php?id=<?= (int) $conciliacion['id'] ?>&formato=pdf&<?= h($parametrosFiltro) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                        <a data-exportar-filtrado href="../backend/exportar.php?id=<?= (int) $conciliacion['id'] ?>&formato=word&<?= h($parametrosFiltro) ?>"><i class="bi bi-file-earmark-word"></i> Word</a>
                        <a data-exportar-filtrado href="../backend/exportar.php?id=<?= (int) $conciliacion['id'] ?>&formato=csv&<?= h($parametrosFiltro) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
                    </div>
                </div>
                <a class="btn btn-contorno" href="historial.php">Volver</a>
            </div>
        </div>
        <?php if ($conciliacion['aviso'] !== '' && $conciliacion['aviso'] !== null): ?>
            <p class="aviso"><?= h($conciliacion['aviso']) ?></p>
        <?php endif; ?>
        <p class="archivo-formato">
            Fiscal: <?= (int) $conciliacion['registros_sat'] ?>
            · Contable: <?= (int) $conciliacion['registros_contables'] ?>
            · Banco: <?= (int) $conciliacion['registros_banco'] ?>
        </p>
        <?php
        $cargados = [
            'fiscal' => ['Fiscal', $conciliacion['nombre_fiscal'] ?? ''],
            'contable' => ['Contable', $conciliacion['nombre_contable'] ?? ''],
            'banco' => ['Banco', $conciliacion['nombre_banco'] ?? ''],
        ];
        $hayArchivo = false;
        foreach ($cargados as [, $nombreArchivo]) {
            if ($nombreArchivo !== '' && $nombreArchivo !== null) {
                $hayArchivo = true;
            }
        }
        ?>
        <?php if ($hayArchivo): ?>
            <div class="archivos-cargados">
                <span>Archivos</span>
                <?php foreach ($cargados as $slotArchivo => [$etiquetaArchivo, $nombreArchivo]): ?>
                    <?php if ($nombreArchivo !== '' && $nombreArchivo !== null): ?>
                        <a class="archivo-chip" href="vista.php?id=<?= (int) $conciliacion['id'] ?>&slot=<?= h($slotArchivo) ?>">
                            <i class="bi bi-file-earmark-text"></i>
                            <?= h($etiquetaArchivo) ?> · <?= h($nombreArchivo) ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($filas === []): ?>
            <p class="vacio">No hay registros comparados.</p>
        <?php else: ?>
            <fieldset class="filtros-resultados" data-filtros-resultados>
                <legend>Filtrar resultados</legend>
                <div class="filtros-resultados-opciones">
                    <?php foreach (FiltroResultados::opciones() as $tipoFiltro => $etiquetaFiltro): ?>
                        <label class="filtro-resultado">
                            <input
                                type="checkbox"
                                name="tipo[]"
                                value="<?= h($tipoFiltro) ?>"
                                data-filtro-tipo
                                <?= in_array($tipoFiltro, $tiposFiltro, true) ? 'checked' : '' ?>
                            >
                            <span><?= h($etiquetaFiltro) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="resultado-conteo" data-resultado-conteo aria-live="polite"></p>
            </fieldset>
            <div class="tabla-contenedor">
                <table class="tabla tabla-resultados" data-resultados-tabla>
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Folio</th>
                            <th>RFC</th>
                            <th>Fecha</th>
                            <th>Monto SAT</th>
                            <th>Monto contable</th>
                            <th>Monto banco</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filas as $fila): ?>
                            <?php $categoriaFila = FiltroResultados::categoria($fila); ?>
                            <tr
                                data-tipo="<?= h($categoriaFila ?? '') ?>"
                                <?= $categoriaFila === null || !in_array($categoriaFila, $tiposFiltro, true) ? 'hidden' : '' ?>
                            >
                                <td><span class="tipo <?= h($fila['clase']) ?>"><?= h(Terminologia::tipoResultado((string) $fila['tipo'])) ?></span></td>
                                <td><?= h($fila['folio']) ?></td>
                                <td><?= h($fila['rfc']) ?></td>
                                <td><?= fecha_visible($fila['fecha']) ?></td>
                                <td><?= dinero($fila['monto_sat']) ?></td>
                                <td><?= dinero($fila['monto_contable']) ?></td>
                                <td><?= dinero($fila['monto_banco']) ?></td>
                                <td><?= h($fila['detalle']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="vacio oculto" data-resultado-vacio role="status">No hay registros con los filtros seleccionados.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php
pagina_fin();
