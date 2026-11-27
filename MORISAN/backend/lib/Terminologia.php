<?php

class Terminologia
{
    public static function tipoResultado(string $tipo): string
    {
        return match ($tipo) {
            'Diferencia de importe', 'Inconsistencia de importe' => 'Inconsistencia de importe',
            'Sin correspondencia', 'Omisión', 'Omisiones' => 'Omisión',
            default => $tipo,
        };
    }

    public static function estado(string $estado): string
    {
        return match ($estado) {
            'Con diferencias', 'Con inconsistencias' => 'Con inconsistencias',
            default => $estado,
        };
    }
}
