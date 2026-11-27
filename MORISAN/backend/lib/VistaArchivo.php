<?php

require_once __DIR__ . '/LectorTabla.php';

class VistaArchivo
{
    public static function resolver(array $conciliacion, string $slot): ?array
    {
        $mapa = [
            'fiscal' => ['nombre_fiscal', 'ruta_fiscal', 'Archivo fiscal'],
            'contable' => ['nombre_contable', 'ruta_contable', 'Archivo contable'],
            'banco' => ['nombre_banco', 'ruta_banco', 'Estado de cuenta'],
        ];
        if (!isset($mapa[$slot])) {
            return null;
        }
        [$campoNombre, $campoRuta, $etiqueta] = $mapa[$slot];
        $nombreGuardado = basename(str_replace('\\', '/', (string) ($conciliacion[$campoRuta] ?? '')));
        if ($nombreGuardado === '') {
            return null;
        }
        $directorio = realpath(dirname(__DIR__, 2) . '/storage/uploads');
        $archivo = $directorio === false ? false : realpath($directorio . DIRECTORY_SEPARATOR . $nombreGuardado);
        if ($directorio === false || $archivo === false || !str_starts_with($archivo, $directorio . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $nombre = trim((string) ($conciliacion[$campoNombre] ?? ''));
        return [
            'nombre' => $nombre !== '' ? $nombre : $nombreGuardado,
            'ruta' => $archivo,
            'etiqueta' => $etiqueta,
        ];
    }

    public static function htmlTabla(string $ruta): string
    {
        $hojas = LectorTabla::hojas($ruta);
        $html = '';
        foreach ($hojas as $nombre => $filas) {
            $total = count($filas);
            $visibles = array_slice($filas, 0, 40);
            $html .= '<h3>' . self::texto((string) $nombre) . '</h3>';
            $html .= '<p class="archivo-formato">Mostrando ' . count($visibles) . ' de ' . $total . ' filas.</p>';
            $html .= '<div class="tabla-contenedor"><table class="tabla"><tbody>';
            foreach ($visibles as $fila) {
                $html .= '<tr>';
                $celdas = is_array($fila) ? array_slice($fila, 0, 12) : [$fila];
                foreach ($celdas as $celda) {
                    $html .= '<td>' . self::texto(self::valor($celda)) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';
        }
        return $html !== '' ? $html : '<p class="vacio">El archivo no tiene filas para mostrar.</p>';
    }

    private static function valor(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }
        if (is_float($valor) || is_int($valor)) {
            $texto = rtrim(rtrim(sprintf('%.4F', (float) $valor), '0'), '.');
            return $texto === '' ? '0' : $texto;
        }
        return trim((string) $valor);
    }

    private static function texto(string $valor): string
    {
        return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
    }
}
