<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/lib/Consultas.php';
require_once __DIR__ . '/../backend/lib/VistaArchivo.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$conexion = conectar();
verificar_esquema($conexion);
$conciliacion = obtener_conciliacion($conexion, (int) usuario_actual()['id'], (int) ($_GET['id'] ?? 0));
$conexion->close();

$slot = (string) ($_GET['slot'] ?? '');
$archivo = ($conciliacion !== null) ? VistaArchivo::resolver($conciliacion, $slot) : null;
if ($archivo === null) {
    pagina_inicio('Vista previa', 'historial');
    echo '<section class="tarjeta bloque"><p class="vacio">No hay un archivo guardado para mostrar.</p><a href="historial.php">Volver al historial</a></section>';
    pagina_fin();
    exit;
}

$extension = strtolower(pathinfo($archivo['ruta'], PATHINFO_EXTENSION));
if (isset($_GET['archivo']) && $extension === 'pdf') {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . rawurlencode($archivo['nombre']) . '"');
    header('Content-Length: ' . filesize($archivo['ruta']));
    readfile($archivo['ruta']);
    exit;
}

pagina_inicio('Vista previa', 'historial');
?>
<section class="tarjeta bloque">
    <div class="bloque-titulo">
        <h2><?= h($archivo['etiqueta']) ?> · <?= h($archivo['nombre']) ?></h2>
        <a href="resultados.php?id=<?= (int) $conciliacion['id'] ?>">Volver a resultados</a>
    </div>
    <?php if ($extension === 'pdf'): ?>
        <iframe class="visor-marco" title="<?= h($archivo['nombre']) ?>" src="vista.php?id=<?= (int) $conciliacion['id'] ?>&slot=<?= h($slot) ?>&archivo=1"></iframe>
    <?php else: ?>
        <?php
        try {
            echo VistaArchivo::htmlTabla($archivo['ruta']);
        } catch (Throwable $e) {
            echo '<p class="vacio">' . h($e->getMessage()) . '</p>';
        }
        ?>
    <?php endif; ?>
</section>
<?php
pagina_fin();
