<?php

class Conciliar
{
    public static function ejecutar(array $fiscal, array $contable, array $banco): array
    {
        $grupos = [];
        foreach (['fiscal' => $fiscal, 'contable' => $contable, 'banco' => $banco] as $origen => $filas) {
            foreach ($filas as &$fila) {
                $fila['origen'] = $origen;
            }
            unset($fila);
            $grupos[$origen] = self::sinDuplicados($filas);
        }
        $duplicados = array_merge($grupos['fiscal']['duplicados'], $grupos['contable']['duplicados'], $grupos['banco']['duplicados']);

        $porId = [];
        foreach ($grupos as $origen => $grupo) {
            foreach ($grupo['filas'] as $indice => $fila) {
                $id = $origen[0] . $indice;
                $fila['id'] = $id;
                $fila['origen'] = $origen;
                $porId[$id] = $fila;
                $grupos[$origen]['filas'][$indice] = $fila;
            }
        }

        $pares = [];
        $origenes = array_keys($grupos);
        for ($i = 0; $i < count($origenes); $i++) {
            for ($j = $i + 1; $j < count($origenes); $j++) {
                foreach ($grupos[$origenes[$i]]['filas'] as $izquierda) {
                    foreach ($grupos[$origenes[$j]]['filas'] as $derecha) {
                        $puntos = self::puntaje($izquierda, $derecha);
                        if ($puntos >= 60) {
                            $pares[] = [$puntos, $izquierda['id'], $derecha['id']];
                        }
                    }
                }
            }
        }
        usort($pares, fn ($a, $b) => $b[0] <=> $a[0]);

        $enlace = [];
        foreach ($pares as [$puntos, $izq, $der]) {
            $origenDer = $porId[$der]['origen'];
            $origenIzq = $porId[$izq]['origen'];
            if (isset($enlace[$izq][$origenDer]) || isset($enlace[$der][$origenIzq])) {
                continue;
            }
            $enlace[$izq][$origenDer] = $der;
            $enlace[$der][$origenIzq] = $izq;
        }

        $visitados = [];
        $resultados = [];
        foreach ($porId as $id => $fila) {
            if (isset($visitados[$id])) {
                continue;
            }
            $miembros = [];
            $pendientes = [$id];
            while ($pendientes !== []) {
                $actual = array_pop($pendientes);
                if (isset($visitados[$actual])) {
                    continue;
                }
                $visitados[$actual] = true;
                $miembros[] = $porId[$actual];
                foreach ($enlace[$actual] ?? [] as $vecino) {
                    $pendientes[] = $vecino;
                }
            }
            $resultados[] = self::filaResultado($miembros);
        }

        foreach ($duplicados as $fila) {
            $resultados[] = self::filaSola($fila, 'Duplicado', 'duplicado', 'El folio y el importe ya aparecieron en el mismo archivo.');
        }

        usort($resultados, function ($a, $b) {
            $orden = ['Coincidencia' => 0, 'Inconsistencia de importe' => 1, 'Duplicado' => 2, 'Omisión' => 3];
            return [$orden[$a['tipo']] ?? 9, $a['fecha'] ?? ''] <=> [$orden[$b['tipo']] ?? 9, $b['fecha'] ?? ''];
        });

        $conteos = ['coincidencias' => 0, 'diferencias' => 0, 'omisiones' => 0];
        $importes = 0;
        foreach ($resultados as $fila) {
            if ($fila['tipo'] === 'Coincidencia') {
                $conteos['coincidencias']++;
            } elseif ($fila['tipo'] === 'Omisión') {
                $conteos['omisiones']++;
            } else {
                $conteos['diferencias']++;
                if ($fila['tipo'] === 'Inconsistencia de importe') {
                    $importes++;
                }
            }
        }

        if ($importes > 0) {
            $estado = 'Con diferencias';
        } elseif ($conteos['omisiones'] > 0) {
            $estado = 'Con omisiones';
        } elseif ($conteos['diferencias'] > 0) {
            $estado = 'Revisar';
        } else {
            $estado = 'Conciliado';
        }

        return [
            'estado' => $estado,
            'aviso' => self::aviso(array_filter([
                'fiscal' => $fiscal,
                'contable' => $contable,
                'banco' => $banco,
            ])),
            'resultados' => $resultados,
            'conteos' => $conteos,
        ];
    }

    private static function sinDuplicados(array $filas): array
    {
        $vistos = [];
        $limpios = [];
        $duplicados = [];
        foreach ($filas as $fila) {
            $folio = strtoupper(preg_replace('/\s+/', '', (string) ($fila['folio'] ?? '')) ?? '');
            $clave = $folio . '|' . number_format((float) $fila['monto'], 2, '.', '');
            if ($folio !== '' && isset($vistos[$clave])) {
                $duplicados[] = $fila;
                continue;
            }
            if ($folio !== '') {
                $vistos[$clave] = true;
            }
            $limpios[] = $fila;
        }
        return ['filas' => $limpios, 'duplicados' => $duplicados];
    }

    private static function puntaje(array $a, array $b): int
    {
        if ((int) $a['signo'] !== 0 && (int) $b['signo'] !== 0 && (int) $a['signo'] !== (int) $b['signo']) {
            return 0;
        }

        $puntos = 0;
        $rfcA = strtoupper((string) $a['rfc']);
        $rfcB = strtoupper((string) $b['rfc']);
        if ($rfcA !== '' && $rfcA === $rfcB) {
            $puntos += 45;
        }
        $textoA = strtoupper($a['concepto'] . ' ' . $a['nombre']);
        $textoB = strtoupper($b['concepto'] . ' ' . $b['nombre']);
        if ($rfcA !== '' && $rfcA !== $rfcB && str_contains($textoB, $rfcA)) {
            $puntos += 35;
        }
        if ($rfcB !== '' && $rfcA !== $rfcB && str_contains($textoA, $rfcB)) {
            $puntos += 35;
        }

        $folioA = strtoupper(preg_replace('/\s+/', '', (string) $a['folio']) ?? '');
        $folioB = strtoupper(preg_replace('/\s+/', '', (string) $b['folio']) ?? '');
        if (strlen($folioA) >= 6 && strlen($folioB) >= 6 && ($folioA === $folioB || str_contains($folioA, $folioB) || str_contains($folioB, $folioA))) {
            $puntos += 70;
        }

        $diferencia = abs((float) $a['monto'] - (float) $b['monto']);
        $base = max((float) $a['monto'], (float) $b['monto']);
        if ($diferencia <= 0.05) {
            $puntos += 40;
        } elseif ($diferencia <= 1) {
            $puntos += 25;
        } elseif ($base > 0 && ($diferencia / $base) <= 0.02) {
            $puntos += 15;
        }

        $dias = self::dias($a['fecha'] ?? '', $b['fecha'] ?? '');
        if ($dias !== null && $dias > 31) {
            return 0;
        }
        if ($dias === 0) {
            $puntos += 20;
        } elseif ($dias !== null && $dias <= 3) {
            $puntos += 12;
        } elseif ($dias !== null && $dias <= 7) {
            $puntos += 6;
        }

        return $puntos;
    }

    private static function dias(string $a, string $b): ?int
    {
        if ($a === '' || $b === '') {
            return null;
        }
        $inicio = date_create($a);
        $fin = date_create($b);
        if ($inicio === false || $fin === false) {
            return null;
        }
        return (int) $inicio->diff($fin)->days;
    }

    private static function filaResultado(array $miembros): array
    {
        if (count($miembros) === 1) {
            return self::filaSola($miembros[0], 'Omisión', 'omision', 'No se encontró un movimiento equivalente en los otros archivos.');
        }

        $montos = array_map(fn ($fila) => round((float) $fila['monto'], 2), $miembros);
        $diferencia = max($montos) - min($montos);
        $tipo = $diferencia <= 0.05 ? 'Coincidencia' : 'Inconsistencia de importe';
        $clase = $tipo === 'Coincidencia' ? 'pago' : 'importe';
        $detalle = $tipo === 'Coincidencia'
            ? 'Coincide por folio, RFC, importe o fecha.'
            : 'Se relacionaron, pero los importes no coinciden.';

        return self::armar($miembros, $tipo, $clase, $detalle);
    }

    private static function filaSola(array $fila, string $tipo, string $clase, string $detalle): array
    {
        return self::armar([$fila], $tipo, $clase, $detalle);
    }

    private static function armar(array $miembros, string $tipo, string $clase, string $detalle): array
    {
        $porOrigen = [];
        foreach ($miembros as $fila) {
            $porOrigen[$fila['origen'] ?? 'fiscal'] = $fila;
        }
        $primero = $miembros[0];
        foreach ($miembros as $fila) {
            if (($fila['folio'] ?? '') !== '') {
                $primero = $fila;
                break;
            }
        }

        return [
            'tipo' => $tipo,
            'clase' => $clase,
            'folio' => (string) ($primero['folio'] ?? ''),
            'rfc' => (string) (self::primero($miembros, 'rfc')),
            'fecha' => self::primero($miembros, 'fecha'),
            'monto_sat' => isset($porOrigen['fiscal']) ? round((float) $porOrigen['fiscal']['monto'], 2) : null,
            'monto_contable' => isset($porOrigen['contable']) ? round((float) $porOrigen['contable']['monto'], 2) : null,
            'monto_banco' => isset($porOrigen['banco']) ? round((float) $porOrigen['banco']['monto'], 2) : null,
            'detalle' => $detalle,
            'id_cfdi' => $porOrigen['fiscal']['id_cfdi'] ?? null,
            'id_pago' => $porOrigen['fiscal']['id_pago'] ?? null,
            'id_registro' => $porOrigen['contable']['id_registro'] ?? null,
            'id_movimiento' => $porOrigen['banco']['id_movimiento'] ?? null,
        ];
    }

    private static function primero(array $miembros, string $campo): string
    {
        foreach ($miembros as $fila) {
            if (($fila[$campo] ?? '') !== '') {
                return (string) $fila[$campo];
            }
        }
        return '';
    }

    private static function aviso(array $archivos): string
    {
        $nombres = ['fiscal' => 'fiscal', 'contable' => 'contable', 'banco' => 'banco'];
        $rangos = [];
        foreach ($archivos as $origen => $filas) {
            $fechas = array_values(array_filter(array_column($filas, 'fecha')));
            if ($fechas === []) {
                continue;
            }
            sort($fechas);
            $rangos[$origen] = [$fechas[0], $fechas[count($fechas) - 1]];
        }
        $claves = array_keys($rangos);
        $cruces = [];
        for ($i = 0; $i < count($claves); $i++) {
            for ($j = $i + 1; $j < count($claves); $j++) {
                [$a0, $a1] = $rangos[$claves[$i]];
                [$b0, $b1] = $rangos[$claves[$j]];
                if ($a0 > $b1 || $b0 > $a1) {
                    $cruces[] = $nombres[$claves[$i]] . ' (' . self::corta($a0) . ' a ' . self::corta($a1) . ') y '
                        . $nombres[$claves[$j]] . ' (' . self::corta($b0) . ' a ' . self::corta($b1) . ')';
                }
            }
        }
        if ($cruces === []) {
            return '';
        }
        return 'Estos archivos no cubren el mismo periodo, así que la mayoría de los movimientos queda como omisión: ' . implode('; ', $cruces) . '.';
    }

    private static function corta(string $fecha): string
    {
        $momento = date_create($fecha);
        return $momento === false ? $fecha : $momento->format('d/m/Y');
    }
}
