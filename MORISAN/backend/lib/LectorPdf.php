<?php

class LectorPdf
{
    public static function leerEstadoCuenta(string $ruta): array
    {
        $raw = file_get_contents($ruta);
        if ($raw === false || !str_starts_with($raw, '%PDF')) {
            throw new RuntimeException('El archivo no es un PDF válido.');
        }
        if (str_contains(substr($raw, 0, 20000), '/Encrypt')) {
            throw new RuntimeException('El PDF está protegido con contraseña y no se puede leer.');
        }

        $objetos = self::objetos($raw);
        $mapas = self::mapas($objetos);
        $fuentes = self::fuentes($objetos, $mapas);
        $piezas = self::piezas($objetos, $fuentes);
        if ($piezas === []) {
            throw new RuntimeException('El PDF no tiene texto que se pueda extraer. Si es un escaneo, hace falta un archivo con texto o un Excel del banco.');
        }

        $lineas = self::lineas($piezas);
        $movimientos = self::movimientos($lineas);
        if ($movimientos === []) {
            $muestra = [];
            foreach (array_slice($lineas, 0, 12) as $linea) {
                $muestra[] = implode(' ', array_column($linea, 'texto'));
            }
            throw new RuntimeException('Se leyó el PDF, pero no se encontraron movimientos. Muestra: ' . implode(' | ', $muestra));
        }
        return $movimientos;
    }

    private static function objetos(string $raw): array
    {
        $objetos = [];
        $longitud = strlen($raw);
        $offset = 0;
        while ($offset < $longitud && preg_match('/(\d+)\s+\d+\s+obj/', $raw, $coincidencia, PREG_OFFSET_CAPTURE, $offset)) {
            $inicio = $coincidencia[0][1] + strlen($coincidencia[0][0]);
            $fin = self::finObjeto($raw, $inicio);
            if ($fin === null) {
                break;
            }
            $objetos[(int) $coincidencia[1][0]] = substr($raw, $inicio, $fin - $inicio);
            $offset = $fin + 6;
        }
        return $objetos;
    }

    private static function finObjeto(string $raw, int $inicio): ?int
    {
        $posicion = $inicio;
        $longitud = strlen($raw);
        while ($posicion < $longitud) {
            $stream = strpos($raw, 'stream', $posicion);
            $endobj = strpos($raw, 'endobj', $posicion);
            if ($endobj === false) {
                return null;
            }
            if ($stream === false || $endobj < $stream) {
                return $endobj;
            }
            $anterior = $stream > 0 ? $raw[$stream - 1] : "\n";
            if (!ctype_space($anterior)) {
                $posicion = $stream + 6;
                continue;
            }
            $despues = $stream + 6;
            if (substr($raw, $despues, 2) === "\r\n") {
                $despues += 2;
            } elseif (($raw[$despues] ?? '') === "\n" || ($raw[$despues] ?? '') === "\r") {
                $despues++;
            }
            $endstream = strpos($raw, 'endstream', $despues);
            if ($endstream === false) {
                return null;
            }
            $posicion = $endstream + 9;
        }
        return null;
    }

    private static function mapas(array $objetos): array
    {
        $mapas = [];
        foreach ($objetos as $id => $cuerpo) {
            $flujo = self::flujo($cuerpo);
            if ($flujo === null || !str_contains($flujo, 'beginbfrange') && !str_contains($flujo, 'beginbfchar')) {
                continue;
            }
            $mapa = [];
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $flujo, $rangos, PREG_SET_ORDER);
            foreach ($rangos as $rango) {
                $inicio = hexdec($rango[1]);
                $fin = hexdec($rango[2]);
                $destino = hexdec($rango[3]);
                $ancho = max(1, intdiv(strlen($rango[3]), 4));
                if ($fin < $inicio || $fin - $inicio > 500) {
                    continue;
                }
                for ($codigo = $inicio; $codigo <= $fin; $codigo++) {
                    $valor = $destino + ($codigo - $inicio);
                    $hex = str_pad(dechex($valor), $ancho * 4, '0', STR_PAD_LEFT);
                    $binario = @hex2bin($hex);
                    if ($binario === false) {
                        continue;
                    }
                    $mapa[$codigo] = mb_convert_encoding($binario, 'UTF-8', 'UTF-16BE');
                }
            }
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?=<|endbfchar)/', $flujo, $chars, PREG_SET_ORDER);
            foreach ($chars as $char) {
                if (isset($mapa[hexdec($char[1])])) {
                    continue;
                }
                $binario = @hex2bin(str_pad($char[2], (int) (ceil(strlen($char[2]) / 4) * 4), '0', STR_PAD_LEFT));
                if ($binario !== false) {
                    $mapa[hexdec($char[1])] = mb_convert_encoding($binario, 'UTF-8', 'UTF-16BE');
                }
            }
            if ($mapa !== []) {
                $mapas[$id] = $mapa;
            }
        }
        return $mapas;
    }

    private static function fuentes(array $objetos, array $mapas): array
    {
        $fuenteAMapa = [];
        foreach ($objetos as $id => $cuerpo) {
            if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $cuerpo, $m) && isset($mapas[(int) $m[1]])) {
                $fuenteAMapa[$id] = $mapas[(int) $m[1]];
            }
        }
        $nombres = [];
        foreach ($objetos as $cuerpo) {
            if (!str_contains($cuerpo, '/Font')) {
                continue;
            }
            preg_match_all('/\/(F\d+)\s+(\d+)\s+0\s+R/', $cuerpo, $refs, PREG_SET_ORDER);
            foreach ($refs as $ref) {
                $id = (int) $ref[2];
                if (isset($fuenteAMapa[$id])) {
                    $nombres[$ref[1]] = $fuenteAMapa[$id];
                }
            }
        }
        return $nombres;
    }

    private static function piezas(array $objetos, array $fuentes): array
    {
        $piezas = [];
        foreach ($objetos as $id => $cuerpo) {
            if (!preg_match('/\/Type\s*\/Page(?![a-zA-Z])/', $cuerpo)) {
                continue;
            }
            $flujo = self::contenido($objetos, $cuerpo);
            if ($flujo === null || (!str_contains($flujo, 'Tj') && !str_contains($flujo, 'TJ'))) {
                continue;
            }
            $fuente = '';
            $x = 0.0;
            $y = 0.0;
            $tamano = 8.0;
            preg_match_all('/\/(F\d+)\s+[\d.]+\s+Tf|([-+0-9.]+)\s+([-+0-9.]+)\s+([-+0-9.]+)\s+([-+0-9.]+)\s+([-+0-9.]+)\s+([-+0-9.]+)\s+Tm|([-+0-9.]+)\s+([-+0-9.]+)\s+Td|(\((?:\\\\.|[^\\\\)])*\))\s*Tj|\[(.*?)\]\s*TJ/s', $flujo, $tokens, PREG_SET_ORDER);
            foreach ($tokens as $token) {
                if ($token[1] !== '') {
                    $fuente = $token[1];
                    continue;
                }
                if ($token[2] !== '') {
                    $tamano = abs((float) $token[2]) ?: $tamano;
                    $x = (float) $token[6];
                    $y = (float) $token[7];
                    continue;
                }
                if ($token[8] !== '') {
                    $x += (float) $token[8] * $tamano;
                    $y += (float) $token[9] * $tamano;
                    continue;
                }
                $cadenas = [];
                if ($token[10] !== '') {
                    $cadenas[] = self::cadenaPdf($token[10]);
                } elseif ($token[11] !== '') {
                    preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/', $token[11], $partes);
                    foreach ($partes[0] as $parte) {
                        $cadenas[] = self::cadenaPdf($parte);
                    }
                }
                $mapa = $fuentes[$fuente] ?? [];
                foreach ($cadenas as $cadena) {
                    $texto = self::aplicar($cadena, $mapa);
                    $texto = trim(preg_replace('/\s+/', ' ', $texto) ?? '');
                    if ($texto === '') {
                        continue;
                    }
                    $piezas[] = ['x' => $x, 'y' => $y, 'texto' => $texto, 'pagina' => $id];
                }
            }
        }
        return $piezas;
    }

    private static function contenido(array $objetos, string $pagina): ?string
    {
        $referencias = [];
        if (preg_match('/\/Contents\s*\[(.*?)\]/s', $pagina, $lista)) {
            preg_match_all('/(\d+)\s+0\s+R/', $lista[1], $refs);
            $referencias = $refs[1];
        } elseif (preg_match('/\/Contents\s+(\d+)\s+0\s+R/', $pagina, $unica)) {
            $referencias = [$unica[1]];
        }
        $flujo = '';
        foreach ($referencias as $referencia) {
            $flujo .= self::flujo($objetos[(int) $referencia] ?? '') ?? '';
        }
        return $flujo === '' ? null : $flujo;
    }

    private static function lineas(array $piezas): array
    {
        $grupos = [];
        foreach ($piezas as $pieza) {
            $y = (int) round($pieza['y']);
            $base = ((int) $pieza['pagina']) * 10000;
            $clave = null;
            foreach (array_keys($grupos) as $existente) {
                if (intdiv($existente, 10000) === (int) $pieza['pagina'] && abs(($existente % 10000) - $y) <= 2) {
                    $clave = $existente;
                    break;
                }
            }
            $clave ??= $base + $y;
            $x = round($pieza['x'], 1);
            $marca = $x . '|' . $pieza['texto'];
            if (isset($grupos[$clave]['_marcas'][$marca])) {
                continue;
            }
            $grupos[$clave]['_marcas'][$marca] = true;
            $grupos[$clave]['palabras'][] = ['x' => $pieza['x'], 'texto' => $pieza['texto']];
            $grupos[$clave]['orden'] = $base - $y;
        }
        uasort($grupos, fn ($a, $b) => $a['orden'] <=> $b['orden']);
        $lineas = [];
        foreach ($grupos as $grupo) {
            $palabras = $grupo['palabras'];
            usort($palabras, fn ($a, $b) => $a['x'] <=> $b['x']);
            $lineas[] = $palabras;
        }
        return $lineas;
    }

    private static function movimientos(array $lineas): array
    {
        $candidatos = [];
        $actual = null;
        $extra = false;
        $cerrar = function () use (&$actual, &$candidatos, &$extra) {
            if ($actual !== null && $actual['importe'] !== null) {
                $candidatos[] = $actual;
            }
            $actual = null;
            $extra = false;
        };

        foreach ($lineas as $palabras) {
            $fecha = self::fechaEn($palabras);
            if ($fecha !== null) {
                $cerrar();
                $importes = [];
                $concepto = '';
                $folio = '';
                $rfc = '';
                foreach ($palabras as $palabra) {
                    if ($palabra['x'] <= $fecha['x'] + 4) {
                        continue;
                    }
                    $importe = self::importe($palabra['texto']);
                    if ($importe !== null && $palabra['x'] > $fecha['x'] + 80) {
                        $importes[] = ['x' => $palabra['x'], 'monto' => $importe];
                        continue;
                    }
                    if ($folio === '' && preg_match('/^\d{4,12}$/', $palabra['texto']) && !preg_match('/^0+$/', $palabra['texto'])) {
                        $folio = $palabra['texto'];
                        continue;
                    }
                    if (preg_match('/\b([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})\b/', strtoupper($palabra['texto']), $m)) {
                        $rfc = $m[1];
                    }
                    if ($importe === null && !preg_match('/^\d{1,2}$/', $palabra['texto'])) {
                        $concepto = trim($concepto . ' ' . $palabra['texto']);
                    }
                }
                usort($importes, fn ($a, $b) => $a['x'] <=> $b['x']);
                $movimiento = null;
                if (count($importes) >= 2) {
                    $movimiento = $importes[count($importes) - 2];
                } elseif (count($importes) === 1) {
                    $movimiento = $importes[0];
                }
                $actual = [
                    'fecha' => $fecha['fecha'],
                    'folio' => $folio,
                    'concepto' => $concepto,
                    'rfc' => $rfc,
                    'importe' => $movimiento['monto'] ?? null,
                    'x' => $movimiento['x'] ?? 0,
                ];
                continue;
            }
            if ($actual === null || $extra) {
                continue;
            }
            $extra = true;
            $textoLinea = strtoupper(implode(' ', array_column($palabras, 'texto')));
            if (preg_match('/ESTADO DE CUENTA|SANTANDER|PERIODO|CODIGO DE CLIENTE|PAGINA|GINA|P-P/', $textoLinea)) {
                continue;
            }
            foreach ($palabras as $palabra) {
                if (self::importe($palabra['texto']) !== null || self::fechaEn([$palabra]) !== null) {
                    continue;
                }
                if (preg_match('/\b([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})\b/', strtoupper($palabra['texto']), $m)) {
                    $actual['rfc'] = $m[1];
                }
                $actual['concepto'] = trim($actual['concepto'] . ' ' . $palabra['texto']);
            }
        }
        $cerrar();

        $movimientos = [];
        foreach ($candidatos as $candidato) {
            if (str_contains(strtoupper($candidato['concepto']), 'TOTAL')) {
                continue;
            }
            $signo = self::signo($candidato['concepto'], (float) $candidato['x'], $candidatos);
            $movimientos[] = [
                'fecha' => $candidato['fecha'],
                'rfc' => $candidato['rfc'],
                'folio' => $candidato['folio'],
                'nombre' => '',
                'concepto' => trim($candidato['concepto']),
                'monto' => round((float) $candidato['importe'], 2),
                'monto_banco' => round((float) $candidato['importe'], 2),
                'signo' => $signo,
                'efecto' => $signo < 0 ? 'RETIRO' : 'DEPOSITO',
                'hoja' => 'Estado de cuenta',
            ];
        }
        return $movimientos;
    }

    private static function signo(string $concepto, float $x, array $candidatos): int
    {
        $texto = strtoupper($concepto);
        if (preg_match('/\bABONO\b/', $texto)) {
            return 1;
        }
        if (preg_match('/\b(CARGO|RETIRO|COMISION)\b/', $texto)) {
            return -1;
        }
        $posiciones = array_map(fn ($c) => (float) $c['x'], array_filter($candidatos, fn ($c) => $c['x'] > 0));
        if ($posiciones === []) {
            return -1;
        }
        sort($posiciones);
        $medio = $posiciones[(int) floor(count($posiciones) / 2)];
        return $x <= $medio ? 1 : -1;
    }

    private static function fechaEn(array $palabras): ?array
    {
        $meses = ['ENE' => '01', 'FEB' => '02', 'MAR' => '03', 'ABR' => '04', 'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AGO' => '08', 'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DIC' => '12'];
        foreach ($palabras as $palabra) {
            if (preg_match('/^(\d{2})-([A-Z]{3})-(\d{4})$/', strtoupper($palabra['texto']), $m) && isset($meses[$m[2]])) {
                return ['fecha' => $m[3] . '-' . $meses[$m[2]] . '-' . $m[1], 'x' => $palabra['x']];
            }
            if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/', $palabra['texto'], $m)) {
                return ['fecha' => $m[3] . '-' . $m[2] . '-' . $m[1], 'x' => $palabra['x']];
            }
        }
        return null;
    }

    private static function importe(string $texto): ?float
    {
        $limpio = str_replace(['$', ' '], '', $texto);
        if (!preg_match('/^\d{1,3}(?:,\d{3})*(?:\.\d{2})$|^\d+\.\d{2}$/', $limpio)) {
            return null;
        }
        return (float) str_replace(',', '', $limpio);
    }

    private static function flujo(string $cuerpo): ?string
    {
        if (!preg_match('/stream\r?\n(.*)endstream/s', $cuerpo, $m)) {
            return null;
        }
        $datos = $m[1];
        if (str_ends_with($datos, "\r\n")) {
            $datos = substr($datos, 0, -2);
        } elseif (str_ends_with($datos, "\n") || str_ends_with($datos, "\r")) {
            $datos = substr($datos, 0, -1);
        }

        $filtros = [];
        if (preg_match('/\/Filter\s*\[(.*?)\]/s', $cuerpo, $lista)) {
            preg_match_all('/\/([A-Za-z0-9]+)/', $lista[1], $nombres);
            $filtros = $nombres[1];
        } elseif (preg_match('/\/Filter\s*\/([A-Za-z0-9]+)/', $cuerpo, $unico)) {
            $filtros = [$unico[1]];
        }
        if ($filtros === []) {
            $filtros = ['FlateDecode'];
        }

        foreach ($filtros as $filtro) {
            if ($filtro === 'ASCII85Decode') {
                $datos = self::ascii85($datos);
                if ($datos === null) {
                    return null;
                }
                continue;
            }
            if ($filtro === 'FlateDecode') {
                $texto = @gzuncompress($datos);
                if ($texto === false) {
                    $texto = @gzinflate($datos);
                }
                if ($texto === false) {
                    return str_contains($datos, 'Tj') || str_contains($datos, 'TJ') ? $datos : null;
                }
                $datos = $texto;
            }
        }
        return $datos;
    }

    private static function ascii85(string $datos): ?string
    {
        $datos = preg_replace('/\s+/', '', $datos) ?? '';
        if (str_ends_with($datos, '~>')) {
            $datos = substr($datos, 0, -2);
        }
        $salida = '';
        $longitud = strlen($datos);
        for ($i = 0; $i < $longitud; $i += 5) {
            if ($datos[$i] === 'z') {
                $salida .= "\0\0\0\0";
                $i -= 4;
                continue;
            }
            $grupo = substr($datos, $i, 5);
            $faltan = 5 - strlen($grupo);
            if ($grupo === '') {
                break;
            }
            if ($faltan > 0) {
                $grupo .= str_repeat('u', $faltan);
            }
            $valor = 0;
            for ($k = 0; $k < 5; $k++) {
                $codigo = ord($grupo[$k]) - 33;
                if ($codigo < 0 || $codigo > 84) {
                    return null;
                }
                $valor = $valor * 85 + $codigo;
            }
            $bytes = chr(($valor >> 24) & 255) . chr(($valor >> 16) & 255) . chr(($valor >> 8) & 255) . chr($valor & 255);
            $salida .= $faltan > 0 ? substr($bytes, 0, 4 - $faltan) : $bytes;
            if ($faltan > 0) {
                break;
            }
        }
        return $salida;
    }

    private static function cadenaPdf(string $token): string
    {
        $texto = substr($token, 1, -1);
        $salida = '';
        $longitud = strlen($texto);
        for ($i = 0; $i < $longitud; $i++) {
            if ($texto[$i] !== '\\') {
                $salida .= $texto[$i];
                continue;
            }
            $siguiente = $texto[++$i] ?? '';
            $salida .= match ($siguiente) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                '(', ')', '\\' => $siguiente,
                default => (ctype_digit($siguiente) ? chr(octdec($siguiente . self::octal($texto, $i))) : $siguiente),
            };
        }
        return $salida;
    }

    private static function octal(string $texto, int &$i): string
    {
        $extra = '';
        for ($k = 0; $k < 2; $k++) {
            $caracter = $texto[$i + 1] ?? '';
            if ($caracter < '0' || $caracter > '7') {
                break;
            }
            $extra .= $caracter;
            $i++;
        }
        return $extra;
    }

    private static function aplicar(string $bytes, array $mapa): string
    {
        if ($mapa === []) {
            return $bytes;
        }
        $texto = '';
        $longitud = strlen($bytes);
        for ($i = 0; $i < $longitud; $i++) {
            $codigo = ord($bytes[$i]);
            if ($i + 1 < $longitud) {
                $doble = ($codigo << 8) | ord($bytes[$i + 1]);
                if (isset($mapa[$doble]) && !isset($mapa[$codigo])) {
                    $texto .= $mapa[$doble];
                    $i++;
                    continue;
                }
            }
            $texto .= $mapa[$codigo] ?? ( ($codigo >= 32 && $codigo < 127) ? $bytes[$i] : '');
        }
        return $texto;
    }
}
