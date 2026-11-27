<?php

require_once __DIR__ . '/SimpleXLS.php';

use Shuchkin\SimpleXLS;

class LectorTabla
{
    public static function hojas(string $ruta): array
    {
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        return match ($ext) {
            'xlsx' => self::leerXlsx($ruta),
            'xls' => self::leerXls($ruta),
            'csv', 'txt' => self::leerCsv($ruta),
            'xml' => self::leerXml($ruta),
            default => throw new RuntimeException('Formato de tabla no reconocido. Usa xlsx, xls o csv.'),
        };
    }

    public static function leer(string $ruta): array
    {
        $hojas = self::hojas($ruta);

        $registros = [];
        $avisos = [];
        foreach ($hojas as $nombre => $filas) {
            $encontrados = self::registrosDeHoja($filas, (string) $nombre);
            if ($encontrados === []) {
                $avisos[] = 'La hoja "' . $nombre . '" no tiene una fila de títulos reconocible.';
                continue;
            }
            $registros = array_merge($registros, $encontrados);
        }

        if ($registros === []) {
            throw new RuntimeException('No se reconocieron columnas útiles. ' . implode(' ', $avisos));
        }

        return $registros;
    }

    private static function leerXls(string $ruta): array
    {
        $libro = SimpleXLS::parse($ruta);
        if ($libro === false) {
            throw new RuntimeException('No se pudo leer el archivo Excel. ' . SimpleXLS::parseError());
        }
        $hojas = [];
        foreach ($libro->sheetNames() as $indice => $nombre) {
            $hojas[$nombre !== '' ? $nombre : ('Hoja ' . ($indice + 1))] = $libro->rows($indice);
        }
        return $hojas;
    }

    private static function leerXlsx(string $ruta): array
    {
        $archivos = self::zipLeer($ruta);
        $compartidas = self::textosCompartidos($archivos['xl/sharedStrings.xml'] ?? '');
        $hojas = [];
        foreach ($archivos as $nombre => $xml) {
            if (!preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $nombre, $coincidencia)) {
                continue;
            }
            $hojas[(int) $coincidencia[1]] = self::filasXlsx($xml, $compartidas);
        }
        ksort($hojas);
        $nombres = self::nombresHojasXlsx($archivos['xl/workbook.xml'] ?? '');
        $resultado = [];
        $n = 1;
        foreach ($hojas as $filas) {
            $resultado[$nombres[$n] ?? ('Hoja ' . $n)] = $filas;
            $n++;
        }
        return $resultado;
    }

    private static function leerCsv(string $ruta): array
    {
        $contenido = file_get_contents($ruta);
        if ($contenido === false) {
            throw new RuntimeException('No se pudo abrir el archivo.');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        $lineas = preg_split('/\r\n|\n|\r/', $contenido) ?: [];
        $separador = substr_count($lineas[0] ?? '', ';') > substr_count($lineas[0] ?? '', ',') ? ';' : ',';
        $filas = [];
        foreach ($lineas as $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $filas[] = str_getcsv($linea, $separador);
        }
        return ['Archivo' => $filas];
    }

    private static function leerXml(string $ruta): array
    {
        $xml = @simplexml_load_file($ruta);
        if ($xml === false) {
            throw new RuntimeException('No se pudo leer el XML.');
        }
        $comprobante = null;
        foreach (['http://www.sat.gob.mx/cfd/4', 'http://www.sat.gob.mx/cfd/3'] as $espacio) {
            if (strcasecmp($xml->getName(), 'Comprobante') === 0) {
                $comprobante = $xml;
                break;
            }
            $hijos = $xml->children($espacio);
            if (isset($hijos->Comprobante)) {
                $comprobante = $hijos->Comprobante;
                break;
            }
        }
        if ($comprobante === null) {
            throw new RuntimeException('El XML no parece un CFDI del SAT.');
        }
        $emisor = null;
        foreach (['http://www.sat.gob.mx/cfd/4', 'http://www.sat.gob.mx/cfd/3', ''] as $espacio) {
            $hijos = $espacio === '' ? $comprobante->children() : $comprobante->children($espacio);
            if (isset($hijos->Emisor)) {
                $emisor = $hijos->Emisor;
                break;
            }
        }
        $atributos = $comprobante->attributes();
        $emisorAtributos = $emisor !== null ? $emisor->attributes() : null;
        $fila = [[
            'Fecha',
            'RfcEmisor',
            'NombreEmisor',
            'Folio',
            'Monto',
            'EfectoComprobante',
            'Descripcion',
        ], [
            (string) ($atributos['Fecha'] ?? ''),
            (string) ($emisorAtributos['Rfc'] ?? ''),
            (string) ($emisorAtributos['Nombre'] ?? ''),
            (string) (($atributos['Serie'] ?? '') . ($atributos['Folio'] ?? '')),
            (string) ($atributos['Total'] ?? ''),
            (string) ($atributos['TipoDeComprobante'] ?? ''),
            'CFDI',
        ]];
        return ['CFDI' => $fila];
    }

    private static function registrosDeHoja(array $filas, string $hoja): array
    {
        $encabezado = self::buscarEncabezado($filas);
        if ($encabezado === null) {
            return [];
        }
        [$indice, $mapa] = $encabezado;
        $registros = [];
        for ($i = $indice + 1, $total = count($filas); $i < $total; $i++) {
            $fila = $filas[$i];
            if (!is_array($fila) || self::filaVacia($fila)) {
                continue;
            }
            $registro = self::registro($fila, $mapa, $hoja);
            if ($registro !== null) {
                $registros[] = $registro;
            }
        }
        return $registros;
    }

    private static function buscarEncabezado(array $filas): ?array
    {
        $mejor = null;
        $limite = min(25, count($filas));
        for ($i = 0; $i < $limite; $i++) {
            $fila = $filas[$i] ?? null;
            if (!is_array($fila)) {
                continue;
            }
            $mapa = [];
            $puntos = 0;
            foreach ($fila as $columna => $valor) {
                $campo = self::campoDeTitulo(self::texto($valor));
                if ($campo === null || isset($mapa[$campo])) {
                    continue;
                }
                $mapa[$campo] = $columna;
                $puntos++;
            }
            if ($puntos >= 2 && ($mejor === null || $puntos > $mejor[0])) {
                $mejor = [$puntos, $i, $mapa];
            }
        }
        if ($mejor === null) {
            return null;
        }
        return [$mejor[1], $mejor[2]];
    }

    private static function campoDeTitulo(string $titulo): ?string
    {
        $clave = self::normalizar($titulo);
        $grupos = [
            'fecha' => ['fecha', 'fechaemision', 'fechacomprobante', 'fechamovimiento', 'fechamov', 'date'],
            'rfc' => ['rfc', 'rfcemisor', 'rfcreceptor', 'rfccliente', 'rfcproveedor'],
            'folio' => ['uuid', 'folio', 'foliofiscal', 'factura', 'foliocomprobante', 'nodefactura'],
            'nombre' => ['nombreemisor', 'nombrereceptor', 'nombre', 'cliente', 'razonsocial', 'proveedor', 'beneficiario'],
            'monto' => ['monto', 'total', 'importe', 'montototal'],
            'concepto' => ['descripcion', 'concepto', 'notas', 'tipogasto', 'referencia'],
            'efecto' => ['efectocomprobante', 'efecto', 'tipocomprobante'],
            'relacionado' => ['uuidrelacionado', 'cfdirelacionado', 'foliorelacionado', 'documentorelacionado'],
            'deposito' => ['deposito', 'depositos', 'abono', 'abonos'],
            'retiro' => ['retiro', 'retiros', 'cargo', 'cargos'],
            'banco' => ['banco'],
        ];
        foreach ($grupos as $campo => $alias) {
            if (in_array($clave, $alias, true)) {
                return $campo;
            }
        }
        return null;
    }

    private static function registro(array $fila, array $mapa, string $hoja): ?array
    {
        $leer = function (string $campo) use ($fila, $mapa): string {
            if (!isset($mapa[$campo])) {
                return '';
            }
            return self::texto($fila[$mapa[$campo]] ?? '');
        };

        $deposito = self::numero($leer('deposito'));
        $retiro = self::numero($leer('retiro'));
        $monto = self::numero($leer('monto'));
        $banco = self::numero($leer('banco'));
        if ($monto === null && $deposito !== null) {
            $monto = $deposito;
        }
        if ($monto === null && $retiro !== null) {
            $monto = $retiro;
        }
        if ($monto === null || $monto == 0.0) {
            return null;
        }

        $signo = 0;
        if ($deposito !== null && $deposito > 0 && ($retiro === null || $retiro == 0.0)) {
            $signo = 1;
        } elseif ($retiro !== null && $retiro > 0 && ($deposito === null || $deposito == 0.0)) {
            $signo = -1;
        }

        $efecto = strtoupper($leer('efecto'));
        if ($efecto === 'E' || $efecto === 'N' || $efecto === 'P') {
            $signo = -1;
        }

        $textoCompleto = strtoupper(implode(' ', array_map([self::class, 'texto'], $fila)));
        if (str_contains($textoCompleto, 'TOTAL')) {
            return null;
        }

        return [
            'fecha' => self::fecha($leer('fecha')),
            'rfc' => self::rfc($leer('rfc')),
            'folio' => self::folio($leer('folio')),
            'nombre' => $leer('nombre'),
            'concepto' => $leer('concepto'),
            'monto' => round($monto, 2),
            'monto_banco' => $banco !== null ? round($banco, 2) : null,
            'signo' => $signo,
            'efecto' => $efecto,
            'relacionado' => self::folio($leer('relacionado')),
            'hoja' => $hoja,
        ];
    }

    public static function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]/', '', $texto) ?? '';
    }

    private static function texto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }
        if (is_float($valor) || is_int($valor)) {
            $texto = rtrim(rtrim(sprintf('%.6F', (float) $valor), '0'), '.');
            return $texto === '' ? '0' : $texto;
        }
        return trim(preg_replace('/\s+/', ' ', (string) $valor) ?? '');
    }

    private static function numero(string $valor): ?float
    {
        $limpio = trim($valor);
        if ($limpio === '' || $limpio === '-' || $limpio === '—') {
            return null;
        }
        $limpio = str_replace(['$', ' ', 'MXN'], '', $limpio);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $limpio)) {
            $limpio = str_replace('.', '', $limpio);
            $limpio = str_replace(',', '.', $limpio);
        } else {
            $limpio = str_replace(',', '', $limpio);
        }
        if (!is_numeric($limpio)) {
            return null;
        }
        return abs((float) $limpio);
    }

    private static function fecha(string $valor): ?string
    {
        if ($valor === '') {
            return null;
        }
        if (is_numeric($valor)) {
            $serial = (float) $valor;
            if ($serial > 20000 && $serial < 80000) {
                $unix = (int) round(($serial - 25569) * 86400);
                return gmdate('Y-m-d', $unix);
            }
        }
        if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $valor, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/(\d{2})[\/\-](\d{2})[\/\-](\d{4})/', $valor, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        if (preg_match('/(\d{2})-([A-Za-z]{3})-(\d{4})/', $valor, $m)) {
            $meses = ['ENE' => '01', 'FEB' => '02', 'MAR' => '03', 'ABR' => '04', 'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AGO' => '08', 'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DIC' => '12'];
            $mes = $meses[strtoupper($m[2])] ?? null;
            if ($mes !== null) {
                return $m[3] . '-' . $mes . '-' . $m[1];
            }
        }
        return null;
    }

    private static function rfc(string $valor): string
    {
        $valor = strtoupper(preg_replace('/[^A-Z0-9&Ñ]/i', '', $valor) ?? '');
        return preg_match('/^[A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3}$/', $valor) ? $valor : '';
    }

    private static function folio(string $valor): string
    {
        $valor = trim($valor);
        if (preg_match('/^[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}$/', $valor)) {
            return strtoupper($valor);
        }
        return $valor;
    }

    private static function filaVacia(array $fila): bool
    {
        foreach ($fila as $valor) {
            if (self::texto($valor) !== '') {
                return false;
            }
        }
        return true;
    }

    private static function zipLeer(string $ruta): array
    {
        $fh = fopen($ruta, 'rb');
        if ($fh === false) {
            throw new RuntimeException('No se pudo abrir el archivo de Excel.');
        }
        $archivos = [];
        while (!feof($fh)) {
            $firma = fread($fh, 4);
            if ($firma !== "PK\x03\x04") {
                break;
            }
            $cabecera = fread($fh, 26);
            if (strlen($cabecera) < 26) {
                break;
            }
            $datos = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vname/vextra', $cabecera);
            $nombre = fread($fh, $datos['name']);
            if ($datos['extra'] > 0) {
                fread($fh, $datos['extra']);
            }
            $comprimido = $datos['comp'] > 0 ? fread($fh, $datos['comp']) : '';
            if (($datos['flags'] & 8) && $datos['comp'] === 0) {
                $comprimido = '';
                while (!feof($fh)) {
                    $byte = fread($fh, 1);
                    $comprimido .= $byte;
                    if (str_ends_with($comprimido, "PK\x07\x08")) {
                        $comprimido = substr($comprimido, 0, -4);
                        fread($fh, 12);
                        break;
                    }
                }
            }
            $contenido = $datos['method'] === 0 ? $comprimido : @gzinflate($comprimido);
            if ($contenido === false) {
                $contenido = @gzuncompress($comprimido) ?: '';
            }
            $archivos[$nombre] = $contenido;
        }
        fclose($fh);
        if (!isset($archivos['xl/workbook.xml'])) {
            throw new RuntimeException('El archivo xlsx no tiene la estructura esperada.');
        }
        return $archivos;
    }

    private static function textosCompartidos(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $documento = self::xml($xml);
        if ($documento === false) {
            return [];
        }
        $textos = [];
        foreach ($documento->xpath('//si') ?: [] as $si) {
            $partes = $si->xpath('.//t') ?: [];
            $texto = '';
            foreach ($partes as $parte) {
                $texto .= (string) $parte;
            }
            $textos[] = $texto;
        }
        return $textos;
    }

    private static function nombresHojasXlsx(string $xml): array
    {
        $documento = self::xml($xml);
        if ($documento === false) {
            return [];
        }
        $nombres = [];
        $n = 1;
        foreach ($documento->xpath('//sheet') ?: [] as $hoja) {
            $nombres[$n] = (string) $hoja['name'];
            $n++;
        }
        return $nombres;
    }

    private static function filasXlsx(string $xml, array $compartidas): array
    {
        $documento = self::xml($xml);
        if ($documento === false) {
            return [];
        }
        $filas = [];
        foreach ($documento->xpath('//sheetData/row') ?: [] as $fila) {
            $valores = [];
            $maximo = 0;
            foreach ($fila->c as $celda) {
                $referencia = (string) $celda['r'];
                preg_match('/^([A-Z]+)/', $referencia, $columna);
                $indice = self::columnaIndice($columna[1] ?? 'A');
                $tipo = (string) $celda['t'];
                $valor = (string) $celda->v;
                if ($tipo === 's') {
                    $valor = $compartidas[(int) $valor] ?? '';
                } elseif ($tipo === 'inlineStr') {
                    $valor = (string) $celda->is->t;
                }
                $valores[$indice] = $valor;
                $maximo = max($maximo, $indice);
            }
            $linea = [];
            for ($i = 0; $i <= $maximo; $i++) {
                $linea[] = $valores[$i] ?? '';
            }
            $filas[] = $linea;
        }
        return $filas;
    }

    private static function xml(string $xml): SimpleXMLElement|false
    {
        $xml = preg_replace('/\sxmlns(?::\w+)?="[^"]*"/', '', $xml) ?? $xml;
        $xml = preg_replace('/(<\/?)[\w.\-]+:/', '$1', $xml) ?? $xml;
        return @simplexml_load_string($xml);
    }

    private static function columnaIndice(string $letras): int
    {
        $indice = 0;
        foreach (str_split($letras) as $letra) {
            $indice = $indice * 26 + (ord($letra) - 64);
        }
        return $indice - 1;
    }
}
