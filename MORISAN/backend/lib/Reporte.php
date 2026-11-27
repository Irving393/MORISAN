<?php

require_once __DIR__ . '/Terminologia.php';

class Reporte
{
    public static function pdf(array $conciliacion, array $filas): string
    {
        $filasPreparadas = self::filasPdf($filas);
        $paginas = self::paginarPdf($filasPreparadas);
        $conteos = self::contarTipos($filas);

        $objetos = [
            '',
            "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
            "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
        ];
        $paginaIds = [];
        foreach ($paginas as $indice => $contenido) {
            $flujo = self::paginaReportePdf(
                $conciliacion,
                $contenido,
                $indice + 1,
                count($paginas),
                count($filas),
                $conteos
            );
            $objetos[] = "<< /Length " . strlen($flujo) . " >>\nstream\n" . $flujo . "\nendstream";
            $flujoId = count($objetos) - 1;
            $objetos[] = "<< /Type /Page /Parent PAGES 0 R /MediaBox [0 0 842 595] /Contents {$flujoId} 0 R /Resources << /Font << /F1 1 0 R /F2 2 0 R >> >> >>";
            $paginaIds[] = count($objetos) - 1;
        }
        $kids = implode(' ', array_map(fn ($id) => $id . ' 0 R', $paginaIds));
        $objetos[] = "<< /Type /Pages /Count " . count($paginaIds) . " /Kids [{$kids}] >>";
        $paginasId = count($objetos) - 1;
        $objetos[] = "<< /Type /Catalog /Pages {$paginasId} 0 R >>";
        $catalogoId = count($objetos) - 1;

        $salida = "%PDF-1.4\n";
        $offsets = [0];
        $resto = '';
        foreach ($objetos as $indice => $objeto) {
            if ($indice === 0) {
                continue;
            }
            $objeto = str_replace('PAGES 0 R', $paginasId . ' 0 R', $objeto);
            $offsets[$indice] = strlen($salida) + strlen($resto);
            $resto .= $indice . " 0 obj\n" . $objeto . "\nendobj\n";
        }
        $salida .= $resto;
        $xref = strlen($salida);
        $salida .= "xref\n0 " . count($objetos) . "\n";
        $salida .= "0000000000 65535 f \n";
        for ($i = 1; $i < count($objetos); $i++) {
            $salida .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $salida .= "trailer << /Size " . count($objetos) . " /Root {$catalogoId} 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $salida;
    }

    private static function filasPdf(array $filas): array
    {
        $anchos = [110, 95, 89, 63, 90, 100, 90, 133];
        $preparadas = [];
        foreach ($filas as $fila) {
            $valores = [
                Terminologia::tipoResultado((string) $fila['tipo']),
                (string) $fila['folio'],
                (string) $fila['rfc'],
                (string) $fila['fecha'],
                self::montoPdf($fila['monto_sat']),
                self::montoPdf($fila['monto_contable']),
                self::montoPdf($fila['monto_banco']),
                (string) $fila['detalle'],
            ];
            $celdas = [];
            foreach ($valores as $indice => $valor) {
                $celdas[] = self::envolverPdf($valor, $anchos[$indice] - 12, 8);
            }
            $renglones = max(array_map('count', $celdas));
            $preparadas[] = [
                'celdas' => $celdas,
                'tipo' => Terminologia::tipoResultado((string) $fila['tipo']),
                'alto' => max(34, 14 + $renglones * 10),
            ];
        }
        return $preparadas;
    }

    private static function paginarPdf(array $filas): array
    {
        if ($filas === []) {
            return [[]];
        }

        $paginas = [];
        $actual = [];
        $altoActual = 0;
        foreach ($filas as $fila) {
            if ($actual !== [] && $altoActual + $fila['alto'] > 386) {
                $paginas[] = $actual;
                $actual = [];
                $altoActual = 0;
            }
            $actual[] = $fila;
            $altoActual += $fila['alto'];
        }
        $paginas[] = $actual;
        return $paginas;
    }

    private static function paginaReportePdf(
        array $conciliacion,
        array $filas,
        int $numero,
        int $total,
        int $totalFilas,
        array $conteos
    ): string {
        $anchos = [110, 95, 89, 63, 90, 100, 90, 133];
        $titulos = ['Tipo', 'Folio', 'RFC', 'Fecha', 'Monto SAT', 'Monto contable', 'Monto banco', 'Detalle'];
        $xInicial = 36;
        $anchoTabla = array_sum($anchos);
        $flujo = self::pdfRect(0, 477, 842, 118, '#1A2230');
        $flujo .= self::pdfRect(0, 477, 842, 4, '#2F6FED');
        $flujo .= self::pdfTextoEn(40, 565, 'MORISAN', 10, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(40, 537, 'Reporte de conciliación', 21, '#FFFFFF', true);
        $flujo .= self::pdfTextoEn(
            40,
            513,
            'RFC ' . $conciliacion['rfc'] . '  ·  Periodo ' . $conciliacion['mes'] . ' ' . $conciliacion['anio']
                . '  ·  Estado ' . Terminologia::estado((string) $conciliacion['estado']),
            9,
            '#E5ECF5'
        );
        $flujo .= self::pdfTextoEn(40, 496, 'REGISTROS INCLUIDOS', 7, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(40, 485, (string) $totalFilas, 10, '#FFFFFF', true);
        $flujo .= self::pdfTextoEn(180, 496, 'COINCIDENCIAS', 7, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(180, 485, (string) $conteos['coincidencias'], 10, '#FFFFFF', true);
        $flujo .= self::pdfTextoEn(310, 496, 'INCONSISTENCIAS', 7, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(310, 485, (string) $conteos['inconsistencias'], 10, '#FFFFFF', true);
        $flujo .= self::pdfTextoEn(455, 496, 'OMISIONES', 7, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(455, 485, (string) $conteos['omisiones'], 10, '#FFFFFF', true);
        $flujo .= self::pdfTextoEn(600, 496, 'FECHA DEL REPORTE', 7, '#BFD0E8', true);
        $flujo .= self::pdfTextoEn(600, 485, date('d/m/Y'), 9, '#FFFFFF');

        $altoEncabezado = 26;
        $topeTabla = 460;
        $yEncabezado = $topeTabla - $altoEncabezado;
        $flujo .= self::pdfRect($xInicial, $yEncabezado, $anchoTabla, $altoEncabezado, '#26364B');
        $x = $xInicial;
        foreach ($titulos as $indice => $titulo) {
            $flujo .= self::pdfTextoEn($x + 6, $yEncabezado + 9, $titulo, 7.2, '#FFFFFF', true);
            $x += $anchos[$indice];
        }

        $y = $yEncabezado;
        if ($filas === []) {
            $flujo .= self::pdfRect($xInicial, $y - 38, $anchoTabla, 38, '#F8FAFC');
            $flujo .= self::pdfTextoEn($xInicial + 10, $y - 23, 'No hay registros con los filtros seleccionados.', 9, '#64748B');
            $y -= 38;
        } else {
            foreach ($filas as $indiceFila => $fila) {
                $alto = $fila['alto'];
                $yAbajo = $y - $alto;
                $fondo = $indiceFila % 2 === 0 ? '#FFFFFF' : '#F8FAFC';
                $flujo .= self::pdfRect($xInicial, $yAbajo, $anchoTabla, $alto, $fondo);
                $flujo .= self::pdfLinea($xInicial, $yAbajo, $xInicial + $anchoTabla, $yAbajo, '#E2E8F0');

                $paleta = self::paletaPdf($fila['tipo']);
                $altoEtiqueta = min($alto - 8, max(18, count($fila['celdas'][0]) * 10 + 4));
                $flujo .= self::pdfRect($xInicial + 5, $y - $altoEtiqueta - 4, $anchos[0] - 10, $altoEtiqueta, $paleta[0]);

                $x = $xInicial;
                foreach ($fila['celdas'] as $indiceCelda => $lineas) {
                    $color = $indiceCelda === 0 ? $paleta[1] : '#263244';
                    foreach ($lineas as $indiceLinea => $linea) {
                        $flujo .= self::pdfTextoEn($x + 7, $y - 14 - $indiceLinea * 10, $linea, 8, $color, $indiceCelda === 0);
                    }
                    $x += $anchos[$indiceCelda];
                }
                $y = $yAbajo;
            }
        }

        $flujo .= self::pdfLinea(36, 40, 806, 40, '#DCE3EC');
        $flujo .= self::pdfTextoEn(36, 23, 'MORISAN  ·  Reporte de conciliación', 7, '#64748B');
        $flujo .= self::pdfTextoEn(745, 23, 'Página ' . $numero . ' de ' . $total, 7, '#64748B');
        return $flujo;
    }

    private static function paletaPdf(string $tipo): array
    {
        return match ($tipo) {
            'Coincidencia' => ['#E9F8EF', '#15803D'],
            'Inconsistencia de importe' => ['#FFF6E6', '#B45309'],
            'Duplicado' => ['#FDECEC', '#BE123C'],
            default => ['#E8F0FF', '#1D4ED8'],
        };
    }

    private static function contarTipos(array $filas): array
    {
        $conteos = ['coincidencias' => 0, 'inconsistencias' => 0, 'omisiones' => 0];
        foreach ($filas as $fila) {
            $tipo = Terminologia::tipoResultado((string) ($fila['tipo'] ?? ''));
            if ($tipo === 'Coincidencia') {
                $conteos['coincidencias']++;
            } elseif ($tipo === 'Omisión') {
                $conteos['omisiones']++;
            } else {
                $conteos['inconsistencias']++;
            }
        }
        return $conteos;
    }

    private static function envolverPdf(string $texto, float $ancho, float $tamano): array
    {
        $maximo = max(1, (int) floor($ancho / ($tamano * 0.52)));
        $palabras = preg_split('/\s+/', self::limpiar($texto)) ?: [];
        $lineas = [];
        $actual = '';
        foreach ($palabras as $palabra) {
            while (mb_strlen($palabra) > $maximo) {
                if ($actual !== '') {
                    $lineas[] = $actual;
                    $actual = '';
                }
                $lineas[] = mb_substr($palabra, 0, $maximo);
                $palabra = mb_substr($palabra, $maximo);
            }
            $candidato = trim($actual . ' ' . $palabra);
            if (mb_strlen($candidato) > $maximo && $actual !== '') {
                $lineas[] = $actual;
                $actual = $palabra;
            } else {
                $actual = $candidato;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }
        return $lineas === [] ? [''] : $lineas;
    }

    private static function montoPdf(mixed $valor): string
    {
        return $valor === null || $valor === '' ? '—' : '$' . number_format((float) $valor, 2, '.', ',');
    }

    private static function pdfRect(float $x, float $y, float $ancho, float $alto, string $color): string
    {
        return 'q ' . self::pdfColor($color) . ' rg ' . self::pdfNumero($x) . ' ' . self::pdfNumero($y) . ' '
            . self::pdfNumero($ancho) . ' ' . self::pdfNumero($alto) . " re f Q\n";
    }

    private static function pdfLinea(float $x1, float $y1, float $x2, float $y2, string $color): string
    {
        return 'q ' . self::pdfColor($color) . ' RG 0.6 w ' . self::pdfNumero($x1) . ' ' . self::pdfNumero($y1)
            . ' m ' . self::pdfNumero($x2) . ' ' . self::pdfNumero($y2) . " l S Q\n";
    }

    private static function pdfTextoEn(
        float $x,
        float $y,
        string $texto,
        float $tamano,
        string $color,
        bool $negrita = false
    ): string {
        $fuente = $negrita ? 'F2' : 'F1';
        return 'BT /' . $fuente . ' ' . self::pdfNumero($tamano) . ' Tf ' . self::pdfColor($color) . ' rg 1 0 0 1 '
            . self::pdfNumero($x) . ' ' . self::pdfNumero($y) . ' Tm (' . self::pdfTexto($texto) . ") Tj ET\n";
    }

    private static function pdfColor(string $color): string
    {
        $color = ltrim($color, '#');
        return implode(' ', [
            self::pdfNumero(hexdec(substr($color, 0, 2)) / 255),
            self::pdfNumero(hexdec(substr($color, 2, 2)) / 255),
            self::pdfNumero(hexdec(substr($color, 4, 2)) / 255),
        ]);
    }

    private static function pdfNumero(float $numero): string
    {
        return rtrim(rtrim(number_format($numero, 3, '.', ''), '0'), '.');
    }

    public static function word(array $conciliacion, array $filas): string
    {
        $documento = self::documentoWord($conciliacion, $filas);
        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                . '</Relationships>',
            'word/document.xml' => $documento,
        ]);
    }

    private static function pdfTexto(string $texto): string
    {
        $texto = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::ansi($texto));
        return $texto;
    }

    private static function ansi(string $texto): string
    {
        $convertido = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
        return $convertido === false ? preg_replace('/[^\x20-\x7E]/', '', $texto) ?? '' : $convertido;
    }

    private static function documentoWord(array $conciliacion, array $filas): string
    {
        $cuerpo = self::parrafo('MORISAN', true, 32);
        $cuerpo .= self::parrafo('Reporte de conciliación', true, 28);
        $cuerpo .= self::parrafo(
            'RFC ' . $conciliacion['rfc'] . ' · ' . $conciliacion['mes'] . ' ' . $conciliacion['anio']
                . ' · ' . Terminologia::estado((string) $conciliacion['estado']),
            false,
            22
        );
        $conteos = self::contarTipos($filas);
        $cuerpo .= self::parrafo(
            'Registros incluidos: ' . count($filas)
            . '    Coincidencias: ' . $conteos['coincidencias']
            . '    Inconsistencias: ' . $conteos['inconsistencias']
            . '    Omisiones: ' . $conteos['omisiones'],
            false,
            22
        );
        $cuerpo .= self::parrafo(
            'Registros fiscal: ' . $conciliacion['registros_sat']
            . '    Contable: ' . $conciliacion['registros_contables']
            . '    Banco: ' . $conciliacion['registros_banco'],
            false,
            22
        );
        $aviso = trim((string) ($conciliacion['aviso'] ?? ''));
        if ($aviso !== '') {
            $cuerpo .= self::parrafo($aviso, false, 20);
        }
        if ($filas === []) {
            $cuerpo .= self::parrafo('No hay registros con los filtros seleccionados.', false, 20);
        }

        $encabezados = ['Tipo', 'Folio', 'RFC', 'Fecha', 'Monto SAT', 'Monto contable', 'Monto banco', 'Detalle'];
        $filasXml = '<w:tr>' . implode('', array_map(fn ($texto) => self::celda($texto, true), $encabezados)) . '</w:tr>';
        foreach ($filas as $fila) {
            $filasXml .= '<w:tr>' . implode('', array_map(
                fn ($texto) => self::celda((string) $texto, false),
                [
                    Terminologia::tipoResultado((string) $fila['tipo']),
                    $fila['folio'],
                    $fila['rfc'],
                    $fila['fecha'],
                    self::monto($fila['monto_sat']),
                    self::monto($fila['monto_contable']),
                    self::monto($fila['monto_banco']),
                    $fila['detalle'],
                ]
            )) . '</w:tr>';
        }
        $cuerpo .= '<w:tbl><w:tblPr><w:tblW w:w="15000" w:type="dxa"/></w:tblPr>' . $filasXml . '</w:tbl>';
        $cuerpo .= '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
            . '<w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720"/></w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $cuerpo . '</w:body></w:document>';
    }

    private static function parrafo(string $texto, bool $negrita, int $tamano): string
    {
        $marca = $negrita ? '<w:b/>' : '';
        return '<w:p><w:pPr><w:spacing w:after="80"/></w:pPr><w:r><w:rPr>' . $marca
            . '<w:sz w:val="' . $tamano . '"/></w:rPr><w:t xml:space="preserve">'
            . self::xml($texto) . '</w:t></w:r></w:p>';
    }

    private static function celda(string $texto, bool $encabezado): string
    {
        $relleno = $encabezado ? '<w:shd w:val="clear" w:color="auto" w:fill="1A2230"/>' : '';
        $color = $encabezado ? '<w:color w:val="FFFFFF"/>' : '';
        $negrita = $encabezado ? '<w:b/>' : '';
        return '<w:tc><w:tcPr><w:tcW w:w="1800" w:type="dxa"/>' . $relleno . '</w:tcPr><w:p><w:r><w:rPr>'
            . $negrita . $color . '<w:sz w:val="16"/></w:rPr><w:t xml:space="preserve">'
            . self::xml($texto) . '</w:t></w:r></w:p></w:tc>';
    }

    private static function xml(string $texto): string
    {
        return htmlspecialchars(self::limpiar($texto), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function limpiar(string $texto): string
    {
        $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto) ?? $texto;
        return trim(preg_replace('/\s+/', ' ', $texto) ?? $texto);
    }

    private static function monto(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }
        return number_format((float) $valor, 2, '.', ',');
    }

    private static function zip(array $archivos): string
    {
        $local = '';
        $central = '';
        $offset = 0;
        foreach ($archivos as $nombre => $contenido) {
            $crc = hexdec(hash('crc32b', $contenido));
            $tamano = strlen($contenido);
            $largo = strlen($nombre);
            $cabecera = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $tamano, $tamano, $largo, 0) . $nombre;
            $local .= $cabecera . $contenido;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $tamano, $tamano, $largo, 0, 0, 0, 0, 0, $offset) . $nombre;
            $offset += strlen($cabecera) + $tamano;
        }
        $centralInicio = $offset;
        $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, count($archivos), count($archivos), strlen($central), $centralInicio, 0);
        return $local . $central . $eocd;
    }
}
