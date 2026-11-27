<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$anios = array_map('strval', range(2020, 2028));
$codigos = [
    'periodo' => 'Selecciona un mes y un año válidos.',
    'rfc' => 'Escribe un RFC de 12 o 13 caracteres.',
    'archivos' => 'Carga al menos un archivo.',
    'tamano' => 'Uno de los archivos es demasiado grande o no se pudo subir.',
    'guardar' => 'No se pudo guardar el archivo en el servidor.',
    'proceso' => 'No se pudo guardar la conciliación. Revisa que MySQL esté encendido.',
];
$codigo = $_GET['error'] ?? '';
$mensaje = $codigos[$codigo] ?? ($codigo !== '' ? $codigo : '');

pagina_inicio('Nueva conciliación', 'nueva');
?>
<form id="form-nueva" class="form-nueva" action="../backend/procesar.php" method="post" enctype="multipart/form-data">
    <section class="tarjeta bloque">
        <h2 class="paso"><span>1</span> Periodo a conciliar</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="mes">Mes</label>
                <select class="form-select" id="mes" name="mes" required>
                    <?php foreach ($meses as $mes): ?>
                        <option value="<?= h($mes) ?>" <?= $mes === 'Octubre' ? 'selected' : '' ?>><?= h($mes) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="anio">Año</label>
                <select class="form-select" id="anio" name="anio" required>
                    <?php foreach ($anios as $anio): ?>
                        <option value="<?= h($anio) ?>" <?= $anio === '2026' ? 'selected' : '' ?>><?= h($anio) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="rfc">RFC del contribuyente</label>
                <input class="form-control" type="text" id="rfc" name="rfc" maxlength="13" placeholder="Ej. JIVH671201DE3" required>
            </div>
            <div class="col-12">
                <label class="form-label" for="nombre">Nombre o razón social</label>
                <input class="form-control" type="text" id="nombre" name="nombre" maxlength="200" placeholder="Opcional. Si lo omites se guarda el RFC">
            </div>
        </div>
    </section>

    <section class="tarjeta bloque">
        <h2 class="paso"><span>2</span> Archivos a comparar</h2>
        <div class="row g-3">
            <?php
            $archivos = [
                ['fiscal', 'Archivo fiscal (SAT)'],
                ['contable', 'Archivo contable'],
                ['bancario', 'Estado de cuenta bancario'],
            ];
            foreach ($archivos as [$clave, $etiqueta]):
            ?>
                <div class="col-md-4">
                    <div class="zona-archivo">
                        <input class="archivo-input" type="file" id="archivo-<?= h($clave) ?>" name="<?= h($clave) ?>" accept=".xml,.xlsx,.xls,.csv,.txt,.pdf">
                        <label class="zona-selector" for="archivo-<?= h($clave) ?>">
                            <i class="bi bi-cloud-arrow-up icono-archivo"></i>
                            <strong class="archivo-etiqueta">Seleccionar archivo</strong>
                            <span class="archivo-detalle"><?= h($etiqueta) ?></span>
                            <span class="archivo-formato">xlsx, xls, csv, xml o pdf</span>
                        </label>
                        <div class="archivo-cargado oculto">
                            <button class="archivo-nombre" type="button">
                                <i class="bi bi-file-earmark-text"></i>
                                <span class="archivo-nombre-texto"></span>
                            </button>
                            <button class="archivo-quitar" type="button" aria-label="Quitar archivo"><i class="bi bi-x-lg"></i></button>
                        </div>
                        <span class="archivo-listo">Clic en el nombre azul para verlo</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <p class="aviso<?= $mensaje === '' ? ' oculto' : '' ?>" id="aviso-proceso"><?= h($mensaje) ?></p>
    <p class="archivo-formato">Puedes cargar uno, dos o los tres archivos. Si las columnas cambian de lugar, se reconocen por el título. El estado de cuenta puede ir en PDF.</p>

    <div class="acciones-formulario">
        <a class="btn btn-contorno" href="dashboard.php"><i class="bi bi-arrow-left"></i> Cancelar</a>
        <button class="btn btn-primario" type="submit" id="btn-procesar"><i class="bi bi-play-fill"></i> Procesar conciliación</button>
    </div>
</form>
<div class="visor oculto" id="visor" role="dialog" aria-modal="true" aria-labelledby="visor-titulo">
    <div class="visor-panel">
        <div class="bloque-titulo">
            <h2 id="visor-titulo">Vista previa</h2>
            <button class="btn btn-contorno" type="button" id="visor-cerrar">Cerrar</button>
        </div>
        <div class="visor-cuerpo" id="visor-cuerpo"></div>
    </div>
</div>
<?php
pagina_fin();
