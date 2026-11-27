<?php

require_once __DIR__ . '/../backend/sesion.php';
require_once __DIR__ . '/includes/layout.php';

requerir_sesion();

$usuario = usuario_actual();

pagina_inicio('Ajustes', 'ajustes');
?>
<section class="tarjeta bloque ficha-cuenta">
    <h2>Cuenta</h2>
    <dl class="datos-cuenta">
        <div>
            <dt>Nombre</dt>
            <dd><?= h($usuario['nombre']) ?></dd>
        </div>
        <div>
            <dt>Correo</dt>
            <dd><?= h($usuario['correo']) ?></dd>
        </div>
    </dl>
</section>
<?php
pagina_fin();
