<?php

namespace App\Services\Importacion;

use InvalidArgumentException;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class LectorHojaCalculoService
{
    private const MAX_FILAS = 1000;

    private const MAX_COLUMNAS = 40;

    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_REL_OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Lee un archivo CSV o XLSX y retorna encabezados + filas alineadas por columna.
     *
     * @return array{encabezados: array<int, string>, filas: array<int, array<int, string>>}
     */
    public function leerArchivo(string $rutaAbsoluta, string $extension): array
    {
        if (! is_file($rutaAbsoluta) || ! is_readable($rutaAbsoluta)) {
            throw new RuntimeException('No se pudo leer el archivo subido.');
        }

        $ext = strtolower(trim($extension, ". \t\n\r"));

        return match ($ext) {
            'csv', 'txt' => $this->leerCsv($rutaAbsoluta),
            'xlsx' => $this->leerXlsx($rutaAbsoluta),
            default => throw new InvalidArgumentException('Formato no soportado. Usa un archivo .xlsx o .csv.'),
        };
    }

    /**
     * @return array{encabezados: array<int, string>, filas: array<int, array<int, string>>}
     */
    private function leerCsv(string $rutaAbsoluta): array
    {
        $contenido = file_get_contents($rutaAbsoluta);

        if ($contenido === false) {
            throw new RuntimeException('No se pudo leer el contenido del archivo CSV.');
        }

        // Quitar BOM UTF-8
        if (str_starts_with($contenido, "\xEF\xBB\xBF")) {
            $contenido = substr($contenido, 3);
        }

        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'ISO-8859-1');
        }

        $lineasCrudas = preg_split("/\r\n|\n|\r/", $contenido) ?: [];
        $primeraNoVacia = '';

        foreach ($lineasCrudas as $linea) {
            if (trim($linea) !== '') {
                $primeraNoVacia = $linea;
                break;
            }
        }

        if ($primeraNoVacia === '') {
            return ['encabezados' => [], 'filas' => []];
        }

        $delimitador = $this->detectarDelimitadorCsv($primeraNoVacia);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('No se pudo procesar el archivo CSV.');
        }

        fwrite($stream, $contenido);
        rewind($stream);

        $encabezados = [];
        $filas = [];

        while (($fila = fgetcsv($stream, 0, $delimitador, '"', '\\')) !== false) {
            $filaLimpia = array_map(
                static fn (mixed $v): string => trim((string) $v),
                array_slice($fila, 0, self::MAX_COLUMNAS)
            );

            if ($this->filaVacia($filaLimpia)) {
                continue;
            }

            if ($encabezados === []) {
                $encabezados = $filaLimpia;

                continue;
            }

            if (count($filas) >= self::MAX_FILAS) {
                break;
            }

            $filas[] = $this->alinearFila($filaLimpia, count($encabezados));
        }

        fclose($stream);

        return [
            'encabezados' => $encabezados,
            'filas' => $filas,
        ];
    }

    /**
     * @return array{encabezados: array<int, string>, filas: array<int, array<int, string>>}
     */
    private function leerXlsx(string $rutaAbsoluta): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP es necesaria para leer archivos .xlsx.');
        }

        $zip = new ZipArchive;
        if ($zip->open($rutaAbsoluta) !== true) {
            throw new RuntimeException('El archivo .xlsx no es válido o está dañado.');
        }

        try {
            $sharedStrings = $this->leerSharedStrings($zip);
            $rutaHoja = $this->resolverRutaPrimeraHoja($zip);
            $xmlHoja = $zip->getFromName($rutaHoja);

            if ($xmlHoja === false || trim($xmlHoja) === '') {
                throw new RuntimeException('No se encontró la hoja principal dentro del archivo .xlsx.');
            }

            $hoja = $this->cargarXmlSeguro($xmlHoja);
            if ($hoja === null) {
                throw new RuntimeException('No se pudo analizar el XML de la hoja principal.');
            }

            $filasRaw = [];
            $maxCol = 0;

            $sheetData = $hoja->children(self::NS_MAIN)->sheetData ?? $hoja->sheetData ?? null;
            $nodosFilas = $sheetData?->row ?? [];

            foreach ($nodosFilas as $rowNode) {
                $filaMap = [];

                foreach ($rowNode->c as $cellNode) {
                    $attrs = $cellNode->attributes();
                    $ref = (string) ($attrs['r'] ?? '');
                    $tipo = (string) ($attrs['t'] ?? '');

                    $colIndex = $ref !== '' ? $this->referenciaAColumna($ref) : count($filaMap);
                    if ($colIndex < 0 || $colIndex >= self::MAX_COLUMNAS) {
                        continue;
                    }

                    $valor = $this->extraerValorCelda($cellNode, $tipo, $sharedStrings);
                    $filaMap[$colIndex] = trim($valor);

                    if ($colIndex + 1 > $maxCol) {
                        $maxCol = $colIndex + 1;
                    }
                }

                if ($filaMap === []) {
                    continue;
                }

                $filaArray = [];
                for ($c = 0; $c < $maxCol; $c++) {
                    $filaArray[$c] = $filaMap[$c] ?? '';
                }

                if ($this->filaVacia($filaArray)) {
                    continue;
                }

                $filasRaw[] = $filaArray;

                if (count($filasRaw) >= self::MAX_FILAS + 1) {
                    break;
                }
            }

            if ($filasRaw === []) {
                return ['encabezados' => [], 'filas' => []];
            }

            $encabezados = array_shift($filasRaw);
            $numCols = max(count($encabezados), $maxCol);
            $encabezados = $this->alinearFila($encabezados, $numCols);

            // Quitar columnas vacías finales sin encabezado
            while ($numCols > 0 && trim($encabezados[$numCols - 1]) === '') {
                $numCols--;
            }
            $encabezados = array_slice($encabezados, 0, $numCols);

            $filas = [];
            foreach ($filasRaw as $fila) {
                $alineada = $this->alinearFila($fila, $numCols);
                if (! $this->filaVacia($alineada)) {
                    $filas[] = $alineada;
                }
            }

            return [
                'encabezados' => $encabezados,
                'filas' => $filas,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Genera una plantilla .xlsx válida en memoria para descargar.
     */
    public function generarPlantillaXlsxBytes(bool $cobrosActivo): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP es necesaria para generar la plantilla .xlsx.');
        }

        if ($cobrosActivo) {
            $filas = [
                ['Nombre completo', 'Tipo documento', 'Documento', 'Correo', 'Celular', 'Programa', 'Semestre', 'Estado matricula'],
                ['Juan David Perez', 'CC', '1039284102', 'juan.ejemplo@aula.edu', '3124567890', 'Programacion Web', '4', 'Matriculado'],
                ['Maria Gomez', 'CC', '1042855912', 'maria.ejemplo@aula.edu', '3157891234', 'Programacion Web', '1', 'Preinscrito'],
            ];
        } else {
            $filas = [
                ['Nombre completo', 'Tipo documento', 'Documento', 'Correo', 'Celular', 'Asignatura'],
                ['Juan David Perez', 'CC', '1039284102', 'juan.ejemplo@aula.edu', '3124567890', 'Programacion Web'],
                ['Maria Gomez', 'CC', '1042855912', 'maria.ejemplo@aula.edu', '3157891234', 'Bases de datos'],
            ];
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'plantilla_est_');
        if ($tmpFile === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal para la plantilla.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('No se pudo construir la plantilla .xlsx.');
        }

        try {
            $zip->addFromString('[Content_Types].xml', $this->xmlContentTypes());
            $zip->addFromString('_rels/.rels', $this->xmlRootRels());
            $zip->addFromString('xl/workbook.xml', $this->xmlWorkbook());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xmlWorkbookRels());
            $zip->addFromString('xl/styles.xml', $this->xmlStyles());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->xmlSheet($filas));
            $zip->close();

            $bytes = file_get_contents($tmpFile);

            if ($bytes === false) {
                throw new RuntimeException('No se pudo leer la plantilla generada.');
            }

            return $bytes;
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * @return array<int, string>
     */
    private function leerSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false || trim($xml) === '') {
            return [];
        }

        $doc = $this->cargarXmlSeguro($xml);
        if ($doc === null) {
            return [];
        }

        $strings = [];
        $nodos = $doc->children(self::NS_MAIN)->si ?? $doc->si ?? [];

        foreach ($nodos as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;

                continue;
            }

            $texto = '';
            foreach ($si->r as $run) {
                $texto .= (string) ($run->t ?? '');
            }
            $strings[] = $texto;
        }

        return $strings;
    }

    private function resolverRutaPrimeraHoja(ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $wb = $this->cargarXmlSeguro($workbookXml);
            $rels = $this->cargarXmlSeguro($relsXml);

            if ($wb !== null && $rels !== null) {
                $primeraSheet = $wb->children(self::NS_MAIN)->sheets?->sheet[0] ?? null;

                if ($primeraSheet !== null) {
                    $relAttrs = $primeraSheet->attributes(self::NS_REL_OFFICE);
                    $rId = (string) ($relAttrs['id'] ?? '');

                    if ($rId !== '') {
                        foreach ($rels->Relationship as $rel) {
                            $attrs = $rel->attributes();
                            if ((string) ($attrs['Id'] ?? '') === $rId) {
                                $target = ltrim((string) ($attrs['Target'] ?? ''), '/');
                                if ($target !== '') {
                                    $ruta = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                                    if ($zip->locateName($ruta) !== false) {
                                        return $ruta;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param  array<int, string>  $sharedStrings
     */
    private function extraerValorCelda(SimpleXMLElement $cellNode, string $tipo, array $sharedStrings): string
    {
        if ($tipo === 's') {
            $idx = (int) ((string) ($cellNode->v ?? -1));

            return $sharedStrings[$idx] ?? '';
        }

        if ($tipo === 'inlineStr') {
            if (isset($cellNode->is->t)) {
                return (string) $cellNode->is->t;
            }

            $texto = '';
            if (isset($cellNode->is->r)) {
                foreach ($cellNode->is->r as $run) {
                    $texto .= (string) ($run->t ?? '');
                }
            }

            return $texto;
        }

        if ($tipo === 'b') {
            return ((string) ($cellNode->v ?? '0')) === '1' ? 'SI' : 'NO';
        }

        $valor = (string) ($cellNode->v ?? '');

        // Evitar notación científica en documentos/celulares numéricos grandes de Excel
        if ($tipo === '' && $valor !== '' && preg_match('/^\d+(\.\d+)?[eE]\+\d+$/', $valor) === 1) {
            return number_format((float) $valor, 0, '', '');
        }

        return $valor;
    }

    private function cargarXmlSeguro(string $xml): ?SimpleXMLElement
    {
        $previo = libxml_use_internal_errors(true);

        try {
            $doc = simplexml_load_string(
                $xml,
                SimpleXMLElement::class,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );

            return $doc instanceof SimpleXMLElement ? $doc : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previo);
        }
    }

    private function referenciaAColumna(string $ref): int
    {
        if (preg_match('/^([A-Za-z]+)/', $ref, $coincidencias) !== 1) {
            return -1;
        }

        $letras = strtoupper($coincidencias[1]);
        $indice = 0;
        $longitud = strlen($letras);

        for ($i = 0; $i < $longitud; $i++) {
            $indice = $indice * 26 + (ord($letras[$i]) - ord('A') + 1);
        }

        return $indice - 1;
    }

    private function detectarDelimitadorCsv(string $linea): string
    {
        $candidatos = [
            ',' => substr_count($linea, ','),
            ';' => substr_count($linea, ';'),
            "\t" => substr_count($linea, "\t"),
        ];

        arsort($candidatos);
        $mejor = array_key_first($candidatos);

        return ($mejor !== null && $candidatos[$mejor] > 0) ? $mejor : ',';
    }

    /**
     * @param  array<int, string>  $fila
     * @return array<int, string>
     */
    private function alinearFila(array $fila, int $longitud): array
    {
        $resultado = [];
        for ($i = 0; $i < $longitud; $i++) {
            $resultado[$i] = trim((string) ($fila[$i] ?? ''));
        }

        return $resultado;
    }

    /**
     * @param  array<int, string>  $fila
     */
    private function filaVacia(array $fila): bool
    {
        foreach ($fila as $celda) {
            if (trim((string) $celda) !== '') {
                return false;
            }
        }

        return true;
    }

    private function xmlContentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function xmlRootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function xmlWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Estudiantes" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function xmlWorkbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function xmlStyles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF2563EB"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, array<int, string>>  $filas
     */
    private function xmlSheet(array $filas): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($filas as $rowIdx => $celdas) {
            $numFila = $rowIdx + 1;
            $estilo = $rowIdx === 0 ? ' s="1"' : '';
            $xml .= '<row r="'.$numFila.'">';

            foreach ($celdas as $colIdx => $valor) {
                $colRef = $this->columnaALetra($colIdx).$numFila;
                $valorEscapado = htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= '<c r="'.$colRef.'" t="inlineStr"'.$estilo.'><is><t>'.$valorEscapado.'</t></is></c>';
            }

            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function columnaALetra(int $indice): string
    {
        $letra = '';
        $n = $indice + 1;

        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letra = chr(ord('A') + $mod).$letra;
            $n = intdiv($n - 1, 26);
        }

        return $letra;
    }
}
