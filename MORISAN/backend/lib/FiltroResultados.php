<?php

class FiltroResultados
{
    public static function opciones(): array
    {
        return [
            'duplicado' => 'Duplicados',
            'diferencia' => 'Inconsistencias de importe',
            'omision' => 'Omisiones',
            'coincidencia' => 'Coincidencias',
        ];
    }

    public static function seleccionadas(mixed $tipos = null): array
    {
        $validas = array_keys(self::opciones());
        if ($tipos === null) {
            return array_values(array_diff($validas, ['coincidencia']));
        }

        if (!is_array($tipos)) {
            $tipos = [$tipos];
        }

        return array_values(array_unique(array_filter(
            $tipos,
            static fn ($tipo) => is_string($tipo) && in_array($tipo, $validas, true)
        )));
    }

    public static function categoria(array $fila): ?string
    {
        return match ($fila['clase'] ?? '') {
            'duplicado' => 'duplicado',
            'importe' => 'diferencia',
            'omision' => 'omision',
            'pago' => 'coincidencia',
            default => null,
        };
    }

    public static function filtrar(array $filas, array $seleccionadas): array
    {
        return array_values(array_filter(
            $filas,
            static fn (array $fila) => in_array(self::categoria($fila), $seleccionadas, true)
        ));
    }
}
