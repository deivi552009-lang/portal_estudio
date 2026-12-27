<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\InformeFinanciero;
use App\Support\CobrosPresentacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

class InformeFinancieroExportService
{
    public const PREFIJO_INFORMES = 'informes_financieros/';

    private const ZONA_HORARIA = 'America/Bogota';

    /**
     * Genera el archivo en el formato indicado, lo almacena en el disco privado `local`
     * bajo `informes_financieros/` y persiste el registro `InformeFinanciero`.
     *
     * @param  array<string, mixed>  $datosInforme
     */
    public function generarYGuardar(
        Docente $docente,
        array $datosInforme,
        string $formato,
        string $origen,
        ?string $titulo = null
    ): InformeFinanciero {
        $formatoNormalizado = strtolower(trim($formato));
        if (! in_array($formatoNormalizado, InformeFinanciero::FORMATOS, true)) {
            throw new InvalidArgumentException("Formato de informe no soportado: {$formato}");
        }

        $origenNormalizado = strtolower(trim($origen));
        if (! in_array($origenNormalizado, InformeFinanciero::ORIGENES, true)) {
            throw new InvalidArgumentException("Origen de informe no válido: {$origen}");
        }

        $datosNormalizados = $this->normalizarDatosInforme($datosInforme);
        $tituloFinal = trim((string) ($titulo ?? ''));
        if ($tituloFinal === '') {
            $tituloFinal = $datosNormalizados['titulo'];
        }
        $tituloFinal = mb_substr($tituloFinal, 0, 180, 'UTF-8');
        $datosNormalizados['titulo'] = $tituloFinal;

        $bytes = $this->renderizarBytes($datosNormalizados, $formatoNormalizado);

        $timestamp = Carbon::now(self::ZONA_HORARIA)->format('Ymd_His');
        $token = Str::lower(Str::random(12));
        $archivoNombre = $this->construirNombreArchivo($tituloFinal, $formatoNormalizado, $timestamp);
        $archivoRuta = self::PREFIJO_INFORMES.'docente-'.(int) $docente->id."-{$timestamp}-{$token}.{$formatoNormalizado}";

        $disco = Storage::disk('local');
        if (! $disco->put($archivoRuta, $bytes)) {
            throw new RuntimeException('No se pudo almacenar el archivo del informe financiero.');
        }

        $opciones = $datosNormalizados['opciones'];
        $resumenIaTexto = $datosNormalizados['resumen_ia_texto'];
        $incluirResumenIa = (bool) ($opciones['incluir_resumen_ia'] ?? false) && $resumenIaTexto !== null && $resumenIaTexto !== '';

        $semestreClave = $this->extraerTextoNullable($datosInforme['semestre_clave'] ?? null, 20);
        $conceptoFiltro = $this->extraerTextoNullable($datosInforme['concepto_filtro'] ?? null, 40);
        $grupoId = isset($datosInforme['grupo_id']) && is_numeric($datosInforme['grupo_id']) && (int) $datosInforme['grupo_id'] > 0
            ? (int) $datosInforme['grupo_id']
            : null;

        try {
            return InformeFinanciero::query()->create([
                'docente_id' => (int) $docente->id,
                'titulo' => $tituloFinal,
                'origen' => $origenNormalizado,
                'formato' => $formatoNormalizado,
                'semestre_clave' => $semestreClave,
                'fecha_inicio' => $this->normalizarFechaParaBd($datosNormalizados['fecha_inicio']),
                'fecha_fin' => $this->normalizarFechaParaBd($datosNormalizados['fecha_fin']),
                'grupo_id' => $grupoId,
                'concepto_filtro' => $conceptoFiltro,
                'incluir_resumen_ia' => $incluirResumenIa,
                'resumen_ia_texto' => $incluirResumenIa ? $resumenIaTexto : null,
                'opciones_json' => $opciones,
                'archivo_ruta' => $archivoRuta,
                'archivo_nombre' => $archivoNombre,
                'archivo_tamano' => strlen($bytes),
                'enviado_correo' => false,
            ]);
        } catch (\Throwable $e) {
            if (self::esRutaValida($archivoRuta) && $disco->exists($archivoRuta)) {
                $disco->delete($archivoRuta);
            }

            throw $e;
        }
    }

    /**
     * Renderiza el informe en memoria según el formato solicitado.
     *
     * @param  array<string, mixed>  $datosInforme
     */
    public function renderizarBytes(array $datosInforme, string $formato): string
    {
        return match (strtolower(trim($formato))) {
            InformeFinanciero::FORMATO_PDF => $this->renderizarPdfBytes($datosInforme),
            InformeFinanciero::FORMATO_XLSX => $this->renderizarXlsxBytes($datosInforme),
            InformeFinanciero::FORMATO_CSV => $this->renderizarCsvBytes($datosInforme),
            default => throw new InvalidArgumentException("Formato de informe no soportado: {$formato}"),
        };
    }

    /**
     * Renderiza el informe ejecutivo en PDF usando DomPDF con opciones seguras.
     *
     * @param  array<string, mixed>  $datosInforme
     */
    public function renderizarPdfBytes(array $datosInforme): string
    {
        $datos = $this->normalizarDatosInforme($datosInforme);

        $pdf = Pdf::loadView('pdf.informe-financiero', $datos)
            ->setPaper('letter', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
            ]);

        return $pdf->output();
    }

    /**
     * Renderiza el informe en CSV UTF-8 con BOM y separador punto y coma.
     *
     * @param  array<string, mixed>  $datosInforme
     */
    public function renderizarCsvBytes(array $datosInforme): string
    {
        $datos = $this->normalizarDatosInforme($datosInforme);
        $opciones = $datos['opciones'];

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('No se pudo crear el flujo temporal para exportar el CSV.');
        }

        try {
            fwrite($handle, "\xEF\xBB\xBF");

            $this->escribirFilaCsv($handle, ['Aula Digital — Portal Estudio', 'Informe Financiero y Analítica']);
            $this->escribirFilaCsv($handle, ['Título', $datos['titulo']]);
            $this->escribirFilaCsv($handle, ['Docente', $datos['docente_nombre']]);
            $this->escribirFilaCsv($handle, ['Semestre', $datos['semestre_etiqueta']]);
            $this->escribirFilaCsv($handle, ['Rango de fechas', $this->formatearRangoFechas($datos['fecha_inicio'], $datos['fecha_fin'])]);
            $this->escribirFilaCsv($handle, ['Grupo', $datos['grupo_etiqueta']]);
            $this->escribirFilaCsv($handle, ['Concepto', $datos['concepto_etiqueta']]);
            $this->escribirFilaCsv($handle, ['Generado en', $datos['generado_en']]);

            if ($opciones['incluir_resumen']) {
                $kpis = $datos['kpis'];
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['RESUMEN EJECUTIVO Y KPIs']);
                $this->escribirFilaCsv($handle, ['Indicador', 'Valor', 'Detalle']);
                $this->escribirFilaCsv($handle, ['Ingresos recaudados (COP)', $kpis['ingresos_recaudados'], $kpis['pagos_count'].' pagos registrados']);
                $this->escribirFilaCsv($handle, ['Meta de recaudo (COP)', $kpis['meta'], number_format($kpis['porcentaje_meta'], 1, ',', '.').'% de cumplimiento']);
                $this->escribirFilaCsv($handle, ['Cumplimiento de meta (%)', number_format($kpis['porcentaje_meta'], 1, '.', ''), '']);
                $this->escribirFilaCsv($handle, ['Por vencer (COP)', $kpis['por_vencer'], $kpis['cuotas_por_vencer'].' cuotas vigentes']);
                $this->escribirFilaCsv($handle, ['Cartera en mora (COP)', $kpis['cartera_mora'], $kpis['estudiantes_en_mora'].' estudiantes en mora']);
                $this->escribirFilaCsv($handle, ['Estudiantes con saldo pendiente', $kpis['estudiantes_saldo_pendiente'], '']);
            }

            if ($opciones['incluir_resumen_ia'] && $datos['resumen_ia_texto'] !== null && $datos['resumen_ia_texto'] !== '') {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['RESUMEN EJECUTIVO GENERADO POR IA']);
                $this->escribirFilaCsv($handle, [$datos['resumen_ia_texto']]);
            }

            if ($opciones['incluir_arqueo']) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['ARQUEO POR MEDIO DE PAGO']);
                $this->escribirFilaCsv($handle, ['Medio de pago', 'Cantidad de pagos', 'Total (COP)', 'Participación (%)']);

                if ($datos['arqueo_medios'] === []) {
                    $this->escribirFilaCsv($handle, ['Sin pagos registrados en el período', 0, 0, '0.0']);
                } else {
                    foreach ($datos['arqueo_medios'] as $medio) {
                        $this->escribirFilaCsv($handle, [
                            $medio['etiqueta'],
                            $medio['cantidad'],
                            $medio['total'],
                            number_format($medio['porcentaje'], 1, '.', ''),
                        ]);
                    }
                }
            }

            if ($opciones['incluir_auditoria']) {
                $aud = $datos['auditoria'];
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['AUDITORÍA DE CAJA']);
                $this->escribirFilaCsv($handle, ['Concepto', 'Cantidad', 'Total (COP)']);
                $this->escribirFilaCsv($handle, ['Descuentos aplicados', $aud['descuentos_count'], $aud['descuentos_total']]);
                $this->escribirFilaCsv($handle, ['Becas aplicadas', $aud['becas_count'], $aud['becas_total']]);
                $this->escribirFilaCsv($handle, ['Abonos parciales', $aud['abonos_count'], 0]);
            }

            if ($opciones['incluir_recaudos']) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['DETALLE DE RECAUDOS']);
                $this->escribirFilaCsv($handle, ['Fecha', 'N° Recibo', 'Estudiante', 'Concepto', 'Método de pago', 'Descuento (COP)', 'Monto pagado (COP)']);

                if ($datos['recaudos'] === []) {
                    $this->escribirFilaCsv($handle, ['Sin recaudos registrados para los filtros seleccionados']);
                } else {
                    foreach ($datos['recaudos'] as $rec) {
                        $this->escribirFilaCsv($handle, [
                            $rec['fecha'],
                            $rec['numero_recibo'],
                            $rec['estudiante'],
                            $rec['concepto'],
                            $rec['metodo'],
                            $rec['descuento'],
                            $rec['monto'],
                        ]);
                    }
                }
            }

            if ($opciones['incluir_cartera']) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['CARTERA VENCIDA Y MOROSIDAD POR ANTIGÜEDAD']);
                $this->escribirFilaCsv($handle, ['Estudiante', 'Grupo', 'Concepto', 'Fecha de vencimiento', 'Días de mora', 'Rango de antigüedad', 'Saldo (COP)']);

                if ($datos['cartera'] === []) {
                    $this->escribirFilaCsv($handle, ['Sin cartera vencida para los filtros seleccionados']);
                } else {
                    foreach ($datos['cartera'] as $item) {
                        $this->escribirFilaCsv($handle, [
                            $item['estudiante'],
                            $item['grupo'],
                            $item['concepto'],
                            $item['fecha_vencimiento'],
                            $item['dias_mora'],
                            $item['rango_etiqueta'],
                            $item['saldo'],
                        ]);
                    }
                }
            }

            rewind($handle);
            $contenido = stream_get_contents($handle);

            return is_string($contenido) ? $contenido : '';
        } finally {
            fclose($handle);
        }
    }

    /**
     * Renderiza un libro Excel `.xlsx` (OOXML válido) usando únicamente `ZipArchive`.
     *
     * @param  array<string, mixed>  $datosInforme
     */
    public function renderizarXlsxBytes(array $datosInforme): string
    {
        $datos = $this->normalizarDatosInforme($datosInforme);
        $opciones = $datos['opciones'];

        $hojas = [];
        $hojas[] = [
            'nombre' => 'Resumen',
            'xml' => $this->construirHojaResumenXml($datos),
        ];

        if ($opciones['incluir_recaudos']) {
            $hojas[] = [
                'nombre' => 'Recaudos',
                'xml' => $this->construirHojaRecaudosXml($datos['recaudos']),
            ];
        }

        if ($opciones['incluir_cartera']) {
            $hojas[] = [
                'nombre' => 'Cartera y Mora',
                'xml' => $this->construirHojaCarteraXml($datos['cartera']),
            ];
        }

        $rutaTemporal = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($rutaTemporal === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal para generar el Excel (.xlsx).');
        }

        try {
            $zip = new ZipArchive;
            $resultado = $zip->open($rutaTemporal, ZipArchive::OVERWRITE);
            if ($resultado !== true) {
                throw new RuntimeException('No se pudo abrir el contenedor ZIP para generar el Excel (.xlsx).');
            }

            $zip->addFromString('[Content_Types].xml', $this->construirContentTypesXml(count($hojas)));
            $zip->addFromString('_rels/.rels', $this->construirRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->construirWorkbookXml($hojas));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->construirWorkbookRelsXml(count($hojas)));
            $zip->addFromString('xl/styles.xml', $this->construirStylesXml());

            foreach ($hojas as $indice => $hoja) {
                $numero = $indice + 1;
                $zip->addFromString("xl/worksheets/sheet{$numero}.xml", $hoja['xml']);
            }

            if (! $zip->close()) {
                throw new RuntimeException('No se pudo finalizar el archivo Excel (.xlsx).');
            }

            $bytes = file_get_contents($rutaTemporal);
            if (! is_string($bytes) || $bytes === '') {
                throw new RuntimeException('El archivo Excel (.xlsx) generado está vacío.');
            }

            return $bytes;
        } finally {
            if (is_file($rutaTemporal)) {
                @unlink($rutaTemporal);
            }
        }
    }

    /**
     * Renderiza la comparativa entre semestres en CSV UTF-8 con BOM.
     *
     * @param  array<string, mixed>  $comparativa
     */
    public function renderizarComparativaCsvBytes(array $comparativa): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('No se pudo crear el flujo temporal para exportar la comparativa.');
        }

        try {
            fwrite($handle, "\xEF\xBB\xBF");

            $titulo = trim((string) ($comparativa['titulo'] ?? 'Comparativa Financiera entre Semestres'));
            $generadoEn = trim((string) ($comparativa['generado_en'] ?? Carbon::now(self::ZONA_HORARIA)->format('d/m/Y H:i')));

            $this->escribirFilaCsv($handle, ['Aula Digital — Portal Estudio', $titulo]);
            $this->escribirFilaCsv($handle, ['Generado en', $generadoEn]);

            $etiquetaA = (string) ($comparativa['etiqueta_a'] ?? $comparativa['semestre_a']['etiqueta'] ?? $comparativa['periodo_a']['etiqueta'] ?? 'Semestre A');
            $etiquetaB = (string) ($comparativa['etiqueta_b'] ?? $comparativa['semestre_b']['etiqueta'] ?? $comparativa['periodo_b']['etiqueta'] ?? 'Semestre B');

            if (isset($comparativa['base'], $comparativa['comparativo']) && is_array($comparativa['base']) && is_array($comparativa['comparativo'])) {
                $base = $comparativa['base'];
                $comp = $comparativa['comparativo'];
                $etiquetaBase = (string) ($base['etiqueta_rango'] ?? $base['etiqueta'] ?? 'Semestre Base');
                $etiquetaComp = (string) ($comp['etiqueta_rango'] ?? $comp['etiqueta'] ?? 'Semestre Comparativo');

                $rangoBase = trim((string) ($base['fecha_inicio_activa'] ?? $base['fecha_inicio'] ?? ''))
                    .' al '
                    .trim((string) ($base['fecha_fin_activa'] ?? $base['fecha_fin'] ?? ''));
                $rangoComp = trim((string) ($comp['fecha_inicio_activa'] ?? $comp['fecha_inicio'] ?? ''))
                    .' al '
                    .trim((string) ($comp['fecha_fin_activa'] ?? $comp['fecha_fin'] ?? ''));

                $this->escribirFilaCsv($handle, ['Semestre Base', $etiquetaBase, trim($rangoBase)]);
                $this->escribirFilaCsv($handle, ['Semestre Comparativo', $etiquetaComp, trim($rangoComp)]);
                if (! empty($comparativa['grupo_etiqueta'])) {
                    $this->escribirFilaCsv($handle, ['Grupo', (string) $comparativa['grupo_etiqueta']]);
                }

                $kpis = is_array($comparativa['kpis'] ?? null) ? $comparativa['kpis'] : [];
                if ($kpis !== []) {
                    $this->escribirFilaCsv($handle, []);
                    $this->escribirFilaCsv($handle, ['RESUMEN DE KPIs']);
                    $this->escribirFilaCsv($handle, ['Indicador', $etiquetaBase, $etiquetaComp, 'Diferencia', 'Variación (%)']);

                    $filasKpis = [
                        'recaudado' => ['label' => 'Ingresos recaudados (COP)', 'es_pct' => false],
                        'cartera' => ['label' => 'Cartera en mora (COP)', 'es_pct' => false],
                        'en_mora' => ['label' => 'Estudiantes en mora', 'es_pct' => false],
                        'meta_lograda' => ['label' => 'Meta lograda (%)', 'es_pct' => true],
                    ];

                    foreach ($filasKpis as $clave => $meta) {
                        $item = is_array($kpis[$clave] ?? null) ? $kpis[$clave] : [];
                        $valBase = (float) ($item['base'] ?? 0);
                        $valComp = (float) ($item['comparativo'] ?? 0);
                        $delta = (float) ($item['delta'] ?? ($valBase - $valComp));
                        $varPct = (float) ($item['variacion_pct'] ?? 0);

                        $this->escribirFilaCsv($handle, [
                            $meta['label'],
                            $meta['es_pct'] ? number_format($valBase, 1, '.', '') : (int) round($valBase),
                            $meta['es_pct'] ? number_format($valComp, 1, '.', '') : (int) round($valComp),
                            $meta['es_pct'] ? number_format($delta, 1, '.', '') : (int) round($delta),
                            number_format($varPct, 1, '.', ''),
                        ]);
                    }
                }

                $evolucion = is_array($comparativa['evolucion_mensual'] ?? null) ? $comparativa['evolucion_mensual'] : [];
                if ($evolucion !== []) {
                    $this->escribirFilaCsv($handle, []);
                    $this->escribirFilaCsv($handle, ['EVOLUCIÓN MENSUAL']);
                    $this->escribirFilaCsv($handle, [
                        'Posición',
                        'Mes Base',
                        $etiquetaBase.' (COP)',
                        'Mes Comparativo',
                        $etiquetaComp.' (COP)',
                        'Diferencia (COP)',
                    ]);

                    foreach ($evolucion as $mes) {
                        if (! is_array($mes)) {
                            continue;
                        }
                        $recBase = (int) ($mes['base_recaudado'] ?? 0);
                        $recComp = (int) ($mes['comp_recaudado'] ?? 0);

                        $this->escribirFilaCsv($handle, [
                            (int) ($mes['posicion'] ?? 0),
                            (string) ($mes['etiqueta_base'] ?? ''),
                            $recBase,
                            (string) ($mes['etiqueta_comp'] ?? ''),
                            $recComp,
                            $recBase - $recComp,
                        ]);
                    }
                }

                $porConcepto = is_array($comparativa['por_concepto'] ?? null) ? $comparativa['por_concepto'] : [];
                if ($porConcepto !== []) {
                    $this->escribirFilaCsv($handle, []);
                    $this->escribirFilaCsv($handle, ['COMPARATIVA POR CONCEPTO']);
                    $this->escribirFilaCsv($handle, [
                        'Concepto',
                        $etiquetaBase.' (COP)',
                        $etiquetaComp.' (COP)',
                        'Variación (%)',
                        'Meta Base (%)',
                        'Meta Comparativo (%)',
                    ]);

                    foreach ($porConcepto as $concepto) {
                        if (! is_array($concepto)) {
                            continue;
                        }

                        $this->escribirFilaCsv($handle, [
                            (string) ($concepto['etiqueta'] ?? ''),
                            (int) ($concepto['base'] ?? 0),
                            (int) ($concepto['comparativo'] ?? 0),
                            number_format((float) ($concepto['variacion_pct'] ?? 0), 1, '.', ''),
                            number_format((float) ($concepto['meta_base_pct'] ?? 0), 1, '.', ''),
                            number_format((float) ($concepto['meta_comp_pct'] ?? 0), 1, '.', ''),
                        ]);
                    }
                }
            } elseif (isset($comparativa['metricas']) && is_array($comparativa['metricas'])) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['Métrica', $etiquetaA, $etiquetaB, 'Diferencia', 'Variación (%)']);

                foreach ($comparativa['metricas'] as $metrica) {
                    if (! is_array($metrica)) {
                        continue;
                    }

                    $this->escribirFilaCsv($handle, [
                        (string) ($metrica['etiqueta'] ?? $metrica['nombre'] ?? ''),
                        $metrica['valor_a'] ?? 0,
                        $metrica['valor_b'] ?? 0,
                        $metrica['diferencia'] ?? 0,
                        isset($metrica['variacion_porcentaje']) && is_numeric($metrica['variacion_porcentaje'])
                            ? number_format((float) $metrica['variacion_porcentaje'], 1, '.', '')
                            : (string) ($metrica['variacion'] ?? '—'),
                    ]);
                }
            } elseif (isset($comparativa['semestres']) && is_array($comparativa['semestres'])) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, [
                    'Semestre',
                    'Ingresos recaudados (COP)',
                    'Meta (COP)',
                    'Cumplimiento (%)',
                    'Cartera en mora (COP)',
                    'Pagos registrados',
                    'Estudiantes en mora',
                ]);

                foreach ($comparativa['semestres'] as $semestre) {
                    if (! is_array($semestre)) {
                        continue;
                    }

                    $this->escribirFilaCsv($handle, [
                        (string) ($semestre['etiqueta'] ?? $semestre['clave'] ?? ''),
                        (int) ($semestre['ingresos_recaudados'] ?? $semestre['recaudo'] ?? 0),
                        (int) ($semestre['meta'] ?? 0),
                        number_format((float) ($semestre['porcentaje_meta'] ?? 0), 1, '.', ''),
                        (int) ($semestre['cartera_mora'] ?? $semestre['mora'] ?? 0),
                        (int) ($semestre['pagos_count'] ?? 0),
                        (int) ($semestre['estudiantes_en_mora'] ?? 0),
                    ]);
                }
            } elseif (isset($comparativa['filas']) && is_array($comparativa['filas'])) {
                $this->escribirFilaCsv($handle, []);
                if (isset($comparativa['columnas']) && is_array($comparativa['columnas'])) {
                    $this->escribirFilaCsv($handle, array_values($comparativa['columnas']));
                }

                foreach ($comparativa['filas'] as $fila) {
                    if (is_array($fila)) {
                        $this->escribirFilaCsv($handle, array_values($fila));
                    }
                }
            } elseif (isset($comparativa['semestre_a'], $comparativa['semestre_b']) && is_array($comparativa['semestre_a']) && is_array($comparativa['semestre_b'])) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['Indicador', $etiquetaA, $etiquetaB, 'Diferencia']);

                $claves = [
                    'ingresos_recaudados' => 'Ingresos recaudados (COP)',
                    'meta' => 'Meta (COP)',
                    'porcentaje_meta' => 'Cumplimiento de meta (%)',
                    'pagos_count' => 'Pagos registrados',
                    'por_vencer' => 'Por vencer (COP)',
                    'cartera_mora' => 'Cartera en mora (COP)',
                    'estudiantes_en_mora' => 'Estudiantes en mora',
                ];

                foreach ($claves as $clave => $label) {
                    if (! array_key_exists($clave, $comparativa['semestre_a']) && ! array_key_exists($clave, $comparativa['semestre_b'])) {
                        continue;
                    }

                    $valA = (float) ($comparativa['semestre_a'][$clave] ?? 0);
                    $valB = (float) ($comparativa['semestre_b'][$clave] ?? 0);
                    $diff = $valB - $valA;

                    $this->escribirFilaCsv($handle, [
                        $label,
                        $clave === 'porcentaje_meta' ? number_format($valA, 1, '.', '') : (int) round($valA),
                        $clave === 'porcentaje_meta' ? number_format($valB, 1, '.', '') : (int) round($valB),
                        $clave === 'porcentaje_meta' ? number_format($diff, 1, '.', '') : (int) round($diff),
                    ]);
                }
            }

            if (isset($comparativa['conceptos']) && is_array($comparativa['conceptos']) && $comparativa['conceptos'] !== []) {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['COMPARATIVA POR CONCEPTO']);
                $this->escribirFilaCsv($handle, ['Concepto', $etiquetaA.' (COP)', $etiquetaB.' (COP)', 'Diferencia (COP)', 'Variación (%)']);

                foreach ($comparativa['conceptos'] as $concepto) {
                    if (! is_array($concepto)) {
                        continue;
                    }

                    $this->escribirFilaCsv($handle, [
                        (string) ($concepto['etiqueta'] ?? $concepto['nombre'] ?? ''),
                        (int) ($concepto['valor_a'] ?? 0),
                        (int) ($concepto['valor_b'] ?? 0),
                        (int) ($concepto['diferencia'] ?? ((int) ($concepto['valor_b'] ?? 0) - (int) ($concepto['valor_a'] ?? 0))),
                        isset($concepto['variacion_porcentaje']) && is_numeric($concepto['variacion_porcentaje'])
                            ? number_format((float) $concepto['variacion_porcentaje'], 1, '.', '')
                            : '—',
                    ]);
                }
            }

            $resumen = trim((string) ($comparativa['resumen'] ?? $comparativa['resumen_ia_texto'] ?? ''));
            if ($resumen !== '') {
                $this->escribirFilaCsv($handle, []);
                $this->escribirFilaCsv($handle, ['OBSERVACIONES / RESUMEN']);
                $this->escribirFilaCsv($handle, [$resumen]);
            }

            rewind($handle);
            $contenido = stream_get_contents($handle);

            return is_string($contenido) ? $contenido : '';
        } finally {
            fclose($handle);
        }
    }

    /**
     * Valida propiedad del docente, elimina el archivo privado de forma segura y borra el registro en BD.
     */
    public function eliminarInforme(Docente $docente, int $informeId): void
    {
        $informe = InformeFinanciero::query()->findOrFail($informeId);

        abort_unless((int) $informe->docente_id === (int) $docente->id, 403);

        $ruta = trim((string) ($informe->archivo_ruta ?? ''));
        if (self::esRutaValida($ruta) && Storage::disk('local')->exists($ruta)) {
            Storage::disk('local')->delete($ruta);
        }

        $informe->delete();
    }

    /**
     * Valida que la ruta pertenezca estrictamente al directorio privado `informes_financieros/`
     * sin secuencias de traversal ni bytes nulos.
     */
    public static function esRutaValida(?string $ruta): bool
    {
        if (! is_string($ruta) || $ruta === '') {
            return false;
        }

        if (! str_starts_with($ruta, self::PREFIJO_INFORMES)) {
            return false;
        }

        if (str_contains($ruta, '..') || str_contains($ruta, '\\') || str_contains($ruta, "\0")) {
            return false;
        }

        return strlen($ruta) > strlen(self::PREFIJO_INFORMES);
    }

    public static function mimeParaFormato(string $formato): string
    {
        return match (strtolower(trim($formato))) {
            InformeFinanciero::FORMATO_PDF => 'application/pdf',
            InformeFinanciero::FORMATO_XLSX => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            InformeFinanciero::FORMATO_CSV => 'text/csv; charset=UTF-8',
            default => 'application/octet-stream',
        };
    }

    public static function etiquetaFormato(string $formato): string
    {
        return match (strtolower(trim($formato))) {
            InformeFinanciero::FORMATO_PDF => 'PDF',
            InformeFinanciero::FORMATO_XLSX => 'Excel (.xlsx)',
            InformeFinanciero::FORMATO_CSV => 'CSV',
            default => strtoupper(trim($formato)),
        };
    }

    public static function sanitizarNombreDescarga(?string $nombre, string $formato, int $fallbackId = 0): string
    {
        $ext = strtolower(trim($formato));
        if (! in_array($ext, InformeFinanciero::FORMATOS, true)) {
            $ext = InformeFinanciero::FORMATO_PDF;
        }

        $limpio = str_replace(["\r", "\n", "\0", '"', '\\', '/', ';'], '', trim((string) ($nombre ?? '')));
        $base = basename($limpio);

        if ($base === '' || $base === '.' || $base === '..') {
            $base = $fallbackId > 0 ? "informe-financiero-{$fallbackId}.{$ext}" : "informe-financiero.{$ext}";
        }

        if (! str_ends_with(strtolower($base), '.'.$ext)) {
            $base .= '.'.$ext;
        }

        if (strlen($base) > 180) {
            $sufijo = '.'.$ext;
            $base = substr($base, 0, 180 - strlen($sufijo)).$sufijo;
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $datosInforme
     * @return array<string, mixed>
     */
    private function normalizarDatosInforme(array $datosInforme): array
    {
        $opcionesRaw = is_array($datosInforme['opciones'] ?? null) ? $datosInforme['opciones'] : [];
        $opciones = [
            'incluir_resumen' => (bool) ($opcionesRaw['incluir_resumen'] ?? true),
            'incluir_recaudos' => (bool) ($opcionesRaw['incluir_recaudos'] ?? true),
            'incluir_cartera' => (bool) ($opcionesRaw['incluir_cartera'] ?? true),
            'incluir_arqueo' => (bool) ($opcionesRaw['incluir_arqueo'] ?? true),
            'incluir_auditoria' => (bool) ($opcionesRaw['incluir_auditoria'] ?? true),
            'incluir_resumen_ia' => (bool) ($opcionesRaw['incluir_resumen_ia'] ?? false),
        ];

        $kpisRaw = is_array($datosInforme['kpis'] ?? null) ? $datosInforme['kpis'] : [];
        $kpis = [
            'ingresos_recaudados' => (int) ($kpisRaw['ingresos_recaudados'] ?? 0),
            'meta' => (int) ($kpisRaw['meta'] ?? 0),
            'porcentaje_meta' => (float) ($kpisRaw['porcentaje_meta'] ?? 0.0),
            'pagos_count' => (int) ($kpisRaw['pagos_count'] ?? 0),
            'por_vencer' => (int) ($kpisRaw['por_vencer'] ?? 0),
            'cuotas_por_vencer' => (int) ($kpisRaw['cuotas_por_vencer'] ?? 0),
            'cartera_mora' => (int) ($kpisRaw['cartera_mora'] ?? 0),
            'estudiantes_en_mora' => (int) ($kpisRaw['estudiantes_en_mora'] ?? 0),
            'estudiantes_saldo_pendiente' => (int) ($kpisRaw['estudiantes_saldo_pendiente'] ?? 0),
        ];

        $auditoriaRaw = is_array($datosInforme['auditoria'] ?? null) ? $datosInforme['auditoria'] : [];
        $auditoria = [
            'descuentos_count' => (int) ($auditoriaRaw['descuentos_count'] ?? 0),
            'descuentos_total' => (int) ($auditoriaRaw['descuentos_total'] ?? 0),
            'becas_count' => (int) ($auditoriaRaw['becas_count'] ?? 0),
            'becas_total' => (int) ($auditoriaRaw['becas_total'] ?? 0),
            'abonos_count' => (int) ($auditoriaRaw['abonos_count'] ?? 0),
        ];

        $arqueo = [];
        foreach ((array) ($datosInforme['arqueo_medios'] ?? []) as $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $arqueo[] = [
                'etiqueta' => (string) ($fila['etiqueta'] ?? 'Otro'),
                'total' => (int) ($fila['total'] ?? 0),
                'cantidad' => (int) ($fila['cantidad'] ?? 0),
                'porcentaje' => (float) ($fila['porcentaje'] ?? 0.0),
            ];
        }

        $recaudos = [];
        foreach ((array) ($datosInforme['recaudos'] ?? []) as $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $recaudos[] = [
                'fecha' => (string) ($fila['fecha'] ?? ''),
                'numero_recibo' => (string) ($fila['numero_recibo'] ?? ''),
                'estudiante' => (string) ($fila['estudiante'] ?? ''),
                'concepto' => (string) ($fila['concepto'] ?? ''),
                'metodo' => (string) ($fila['metodo'] ?? ''),
                'monto' => (int) ($fila['monto'] ?? 0),
                'descuento' => (int) ($fila['descuento'] ?? 0),
            ];
        }

        $cartera = [];
        foreach ((array) ($datosInforme['cartera'] ?? []) as $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $cartera[] = [
                'estudiante' => (string) ($fila['estudiante'] ?? ''),
                'grupo' => (string) ($fila['grupo'] ?? ''),
                'concepto' => (string) ($fila['concepto'] ?? ''),
                'fecha_vencimiento' => (string) ($fila['fecha_vencimiento'] ?? ''),
                'dias_mora' => (int) ($fila['dias_mora'] ?? 0),
                'rango_etiqueta' => (string) ($fila['rango_etiqueta'] ?? ''),
                'saldo' => (int) ($fila['saldo'] ?? 0),
            ];
        }

        $resumenIaRaw = $datosInforme['resumen_ia_texto'] ?? null;
        $resumenIa = is_string($resumenIaRaw) ? trim($resumenIaRaw) : '';

        return [
            'titulo' => trim((string) ($datosInforme['titulo'] ?? '')) ?: 'Informe Financiero',
            'docente_nombre' => trim((string) ($datosInforme['docente_nombre'] ?? '')) ?: 'Docente',
            'semestre_etiqueta' => trim((string) ($datosInforme['semestre_etiqueta'] ?? '')) ?: 'Todos los semestres',
            'fecha_inicio' => trim((string) ($datosInforme['fecha_inicio'] ?? '')),
            'fecha_fin' => trim((string) ($datosInforme['fecha_fin'] ?? '')),
            'grupo_etiqueta' => trim((string) ($datosInforme['grupo_etiqueta'] ?? '')) ?: 'Todos los grupos',
            'concepto_etiqueta' => trim((string) ($datosInforme['concepto_etiqueta'] ?? '')) ?: 'Todos los conceptos',
            'generado_en' => trim((string) ($datosInforme['generado_en'] ?? '')) ?: Carbon::now(self::ZONA_HORARIA)->format('d/m/Y H:i'),
            'opciones' => $opciones,
            'kpis' => $kpis,
            'arqueo_medios' => $arqueo,
            'auditoria' => $auditoria,
            'recaudos' => $recaudos,
            'cartera' => $cartera,
            'resumen_ia_texto' => $resumenIa !== '' ? $resumenIa : null,
        ];
    }

    private function construirNombreArchivo(string $titulo, string $formato, string $timestamp): string
    {
        $slug = Str::slug($titulo);
        if ($slug === '') {
            $slug = 'informe-financiero';
        }
        $slug = substr($slug, 0, 120);

        return self::sanitizarNombreDescarga("{$slug}-{$timestamp}.{$formato}", $formato);
    }

    private function formatearRangoFechas(string $inicio, string $fin): string
    {
        if ($inicio !== '' && $fin !== '') {
            return "{$inicio} al {$fin}";
        }
        if ($inicio !== '') {
            return "Desde {$inicio}";
        }
        if ($fin !== '') {
            return "Hasta {$fin}";
        }

        return 'Período completo';
    }

    private function normalizarFechaParaBd(string $fecha): ?string
    {
        $limpia = trim($fecha);
        if ($limpia === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $limpia) === 1) {
                return Carbon::createFromFormat('d/m/Y', $limpia)->format('Y-m-d');
            }

            return Carbon::parse($limpia)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function extraerTextoNullable(mixed $valor, int $maxLongitud): ?string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $limpio = trim((string) $valor);
        if ($limpio === '') {
            return null;
        }

        return mb_substr($limpio, 0, $maxLongitud, 'UTF-8');
    }

    /**
     * @param  resource  $handle
     * @param  array<int, mixed>  $fila
     */
    private function escribirFilaCsv($handle, array $fila): void
    {
        $sanitizada = array_map(fn (mixed $valor): string|int|float => $this->sanitizarCeldaCsv($valor), $fila);
        fputcsv($handle, $sanitizada, ';');
    }

    private function sanitizarCeldaCsv(mixed $valor): string|int|float
    {
        if (is_int($valor) || is_float($valor)) {
            return $valor;
        }

        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }

        $texto = (string) ($valor ?? '');
        if ($texto === '') {
            return '';
        }

        $primerCaracter = $texto[0];
        if (in_array($primerCaracter, ['=', '+', '@', "\t", "\r"], true)) {
            return "'".$texto;
        }

        if ($primerCaracter === '-' && ! preg_match('/^-\d+([.,]\d+)?$/', $texto)) {
            return "'".$texto;
        }

        return $texto;
    }

    /**
     * Construye la hoja 1 ("Resumen"): encabezado, metadatos, KPIs, arqueo, auditoría y resumen IA.
     *
     * @param  array<string, mixed>  $datos
     */
    private function construirHojaResumenXml(array $datos): string
    {
        $opciones = $datos['opciones'];
        $filas = [];
        $r = 1;

        $filas[] = $this->xlsxFila($r++, [
            $this->xlsxTexto('A', $r - 1, 'Aula Digital — Portal Estudio | '.$datos['titulo'], 1),
            $this->xlsxTexto('B', $r - 1, '', 1),
            $this->xlsxTexto('C', $r - 1, '', 1),
            $this->xlsxTexto('D', $r - 1, '', 1),
        ], 26);

        $metadatos = [
            ['Docente', $datos['docente_nombre'], 'Semestre', $datos['semestre_etiqueta']],
            ['Rango de fechas', $this->formatearRangoFechas($datos['fecha_inicio'], $datos['fecha_fin']), 'Grupo', $datos['grupo_etiqueta']],
            ['Concepto', $datos['concepto_etiqueta'], 'Generado en', $datos['generado_en']],
        ];

        foreach ($metadatos as $meta) {
            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, $meta[0], 4),
                $this->xlsxTexto('B', $rowNum, $meta[1], 5),
                $this->xlsxTexto('C', $rowNum, $meta[2], 4),
                $this->xlsxTexto('D', $rowNum, $meta[3], 5),
            ], 18);
        }

        $r++;

        if ($opciones['incluir_resumen']) {
            $kpis = $datos['kpis'];
            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'RESUMEN EJECUTIVO Y KPIs', 2),
                $this->xlsxTexto('B', $rowNum, '', 2),
                $this->xlsxTexto('C', $rowNum, '', 2),
                $this->xlsxTexto('D', $rowNum, '', 2),
            ], 21);

            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'Indicador', 3),
                $this->xlsxTexto('B', $rowNum, 'Valor', 3),
                $this->xlsxTexto('C', $rowNum, 'Detalle', 3),
                $this->xlsxTexto('D', $rowNum, '', 3),
            ], 20);

            $kpiRows = [
                ['Ingresos recaudados (COP)', $kpis['ingresos_recaudados'], 6, $kpis['pagos_count'].' pagos registrados'],
                ['Meta de recaudo (COP)', $kpis['meta'], 6, number_format($kpis['porcentaje_meta'], 1, ',', '.').'% de cumplimiento'],
                ['Cumplimiento de meta', $kpis['porcentaje_meta'], 7, 'Meta vs. recaudo'],
                ['Por vencer (COP)', $kpis['por_vencer'], 6, $kpis['cuotas_por_vencer'].' cuotas por vencer'],
                ['Cartera en mora (COP)', $kpis['cartera_mora'], 6, $kpis['estudiantes_en_mora'].' estudiantes en mora'],
                ['Estudiantes con saldo pendiente', $kpis['estudiantes_saldo_pendiente'], 8, 'Incluye vigentes y en mora'],
            ];

            foreach ($kpiRows as $idx => $kpi) {
                $rowNum = $r++;
                $esZebra = $idx % 2 === 1;
                $estiloLabel = $esZebra ? 9 : 5;
                $estiloValor = match ($kpi[2]) {
                    6 => $esZebra ? 10 : 6,
                    default => $kpi[2],
                };
                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, $kpi[0], $estiloLabel),
                    $this->xlsxNumero('B', $rowNum, $kpi[1], $estiloValor),
                    $this->xlsxTexto('C', $rowNum, $kpi[3], $estiloLabel),
                    $this->xlsxTexto('D', $rowNum, '', $estiloLabel),
                ], 18);
            }

            $r++;
        }

        if ($opciones['incluir_arqueo']) {
            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'ARQUEO POR MEDIO DE PAGO', 2),
                $this->xlsxTexto('B', $rowNum, '', 2),
                $this->xlsxTexto('C', $rowNum, '', 2),
                $this->xlsxTexto('D', $rowNum, '', 2),
            ], 21);

            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'Medio de pago', 3),
                $this->xlsxTexto('B', $rowNum, 'Transacciones', 3),
                $this->xlsxTexto('C', $rowNum, 'Total recaudado (COP)', 3),
                $this->xlsxTexto('D', $rowNum, 'Participación (%)', 3),
            ], 20);

            if ($datos['arqueo_medios'] === []) {
                $rowNum = $r++;
                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, 'Sin pagos registrados en el período', 5),
                    $this->xlsxNumero('B', $rowNum, 0, 8),
                    $this->xlsxNumero('C', $rowNum, 0, 6),
                    $this->xlsxNumero('D', $rowNum, 0, 7),
                ], 18);
            } else {
                foreach ($datos['arqueo_medios'] as $idx => $medio) {
                    $rowNum = $r++;
                    $esZebra = $idx % 2 === 1;
                    $filas[] = $this->xlsxFila($rowNum, [
                        $this->xlsxTexto('A', $rowNum, $medio['etiqueta'], $esZebra ? 9 : 5),
                        $this->xlsxNumero('B', $rowNum, $medio['cantidad'], 8),
                        $this->xlsxNumero('C', $rowNum, $medio['total'], $esZebra ? 10 : 6),
                        $this->xlsxNumero('D', $rowNum, $medio['porcentaje'], 7),
                    ], 18);
                }
            }

            $r++;
        }

        if ($opciones['incluir_auditoria']) {
            $aud = $datos['auditoria'];
            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'AUDITORÍA DE CAJA', 2),
                $this->xlsxTexto('B', $rowNum, '', 2),
                $this->xlsxTexto('C', $rowNum, '', 2),
                $this->xlsxTexto('D', $rowNum, '', 2),
            ], 21);

            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'Indicador', 3),
                $this->xlsxTexto('B', $rowNum, 'Cantidad', 3),
                $this->xlsxTexto('C', $rowNum, 'Monto total (COP)', 3),
                $this->xlsxTexto('D', $rowNum, 'Observación', 3),
            ], 20);

            $audRows = [
                ['Descuentos aplicados', $aud['descuentos_count'], $aud['descuentos_total'], 'Reducciones por descuento'],
                ['Becas aplicadas', $aud['becas_count'], $aud['becas_total'], 'Reducciones por beca'],
                ['Abonos parciales', $aud['abonos_count'], 0, 'Pagos registrados como abono'],
            ];

            foreach ($audRows as $idx => $audRow) {
                $rowNum = $r++;
                $esZebra = $idx % 2 === 1;
                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, $audRow[0], $esZebra ? 9 : 5),
                    $this->xlsxNumero('B', $rowNum, $audRow[1], 8),
                    $this->xlsxNumero('C', $rowNum, $audRow[2], $esZebra ? 10 : 6),
                    $this->xlsxTexto('D', $rowNum, $audRow[3], $esZebra ? 9 : 5),
                ], 18);
            }

            $r++;
        }

        if ($opciones['incluir_resumen_ia'] && $datos['resumen_ia_texto'] !== null && $datos['resumen_ia_texto'] !== '') {
            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'RESUMEN EJECUTIVO GENERADO POR IA', 2),
                $this->xlsxTexto('B', $rowNum, '', 2),
                $this->xlsxTexto('C', $rowNum, '', 2),
                $this->xlsxTexto('D', $rowNum, '', 2),
            ], 21);

            $lineasIa = preg_split('/\R+/', $datos['resumen_ia_texto']) ?: [$datos['resumen_ia_texto']];
            foreach ($lineasIa as $linea) {
                $textoLinea = trim($linea);
                if ($textoLinea === '') {
                    continue;
                }
                $rowNum = $r++;
                $altura = max(20, min(140, (int) (ceil(mb_strlen($textoLinea, 'UTF-8') / 85) * 16)));
                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, $textoLinea, 11),
                ], $altura);
            }
        }

        return $this->envolverWorksheetXml($filas, [34, 24, 28, 24]);
    }

    /**
     * @param  array<int, array{fecha: string, numero_recibo: string, estudiante: string, concepto: string, metodo: string, monto: int, descuento: int}>  $recaudos
     */
    private function construirHojaRecaudosXml(array $recaudos): string
    {
        $filas = [];
        $r = 1;

        $filas[] = $this->xlsxFila($r++, [
            $this->xlsxTexto('A', 1, 'Fecha', 3),
            $this->xlsxTexto('B', 1, 'N° Recibo', 3),
            $this->xlsxTexto('C', 1, 'Estudiante', 3),
            $this->xlsxTexto('D', 1, 'Concepto', 3),
            $this->xlsxTexto('E', 1, 'Método de pago', 3),
            $this->xlsxTexto('F', 1, 'Descuento (COP)', 3),
            $this->xlsxTexto('G', 1, 'Monto pagado (COP)', 3),
        ], 22);

        $totalDescuentos = 0;
        $totalMonto = 0;

        if ($recaudos === []) {
            $filas[] = $this->xlsxFila($r++, [
                $this->xlsxTexto('A', 2, 'Sin recaudos registrados para los filtros seleccionados', 5),
            ], 18);
        } else {
            foreach ($recaudos as $idx => $rec) {
                $rowNum = $r++;
                $esZebra = $idx % 2 === 1;
                $estiloTxt = $esZebra ? 9 : 5;
                $estiloCur = $esZebra ? 10 : 6;
                $totalDescuentos += $rec['descuento'];
                $totalMonto += $rec['monto'];

                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, $rec['fecha'], $estiloTxt),
                    $this->xlsxTexto('B', $rowNum, $rec['numero_recibo'], $estiloTxt),
                    $this->xlsxTexto('C', $rowNum, $rec['estudiante'], $estiloTxt),
                    $this->xlsxTexto('D', $rowNum, $rec['concepto'], $estiloTxt),
                    $this->xlsxTexto('E', $rowNum, $rec['metodo'], $estiloTxt),
                    $this->xlsxNumero('F', $rowNum, $rec['descuento'], $estiloCur),
                    $this->xlsxNumero('G', $rowNum, $rec['monto'], $estiloCur),
                ], 18);
            }

            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'TOTAL', 4),
                $this->xlsxTexto('B', $rowNum, '', 4),
                $this->xlsxTexto('C', $rowNum, count($recaudos).' pagos', 4),
                $this->xlsxTexto('D', $rowNum, '', 4),
                $this->xlsxTexto('E', $rowNum, '', 4),
                $this->xlsxNumero('F', $rowNum, $totalDescuentos, 6),
                $this->xlsxNumero('G', $rowNum, $totalMonto, 6),
            ], 20);
        }

        return $this->envolverWorksheetXml($filas, [14, 18, 30, 26, 20, 18, 20]);
    }

    /**
     * @param  array<int, array{estudiante: string, grupo: string, concepto: string, fecha_vencimiento: string, dias_mora: int, rango_etiqueta: string, saldo: int}>  $cartera
     */
    private function construirHojaCarteraXml(array $cartera): string
    {
        $filas = [];
        $r = 1;

        $filas[] = $this->xlsxFila($r++, [
            $this->xlsxTexto('A', 1, 'Estudiante', 3),
            $this->xlsxTexto('B', 1, 'Grupo', 3),
            $this->xlsxTexto('C', 1, 'Concepto', 3),
            $this->xlsxTexto('D', 1, 'Vencimiento', 3),
            $this->xlsxTexto('E', 1, 'Días mora', 3),
            $this->xlsxTexto('F', 1, 'Antigüedad', 3),
            $this->xlsxTexto('G', 1, 'Saldo (COP)', 3),
        ], 22);

        $totalSaldo = 0;

        if ($cartera === []) {
            $filas[] = $this->xlsxFila($r++, [
                $this->xlsxTexto('A', 2, 'Sin cartera vencida para los filtros seleccionados', 5),
            ], 18);
        } else {
            foreach ($cartera as $idx => $item) {
                $rowNum = $r++;
                $esZebra = $idx % 2 === 1;
                $estiloTxt = $esZebra ? 9 : 5;
                $estiloCur = $esZebra ? 10 : 6;
                $totalSaldo += $item['saldo'];

                $filas[] = $this->xlsxFila($rowNum, [
                    $this->xlsxTexto('A', $rowNum, $item['estudiante'], $estiloTxt),
                    $this->xlsxTexto('B', $rowNum, $item['grupo'], $estiloTxt),
                    $this->xlsxTexto('C', $rowNum, $item['concepto'], $estiloTxt),
                    $this->xlsxTexto('D', $rowNum, $item['fecha_vencimiento'], $estiloTxt),
                    $this->xlsxNumero('E', $rowNum, $item['dias_mora'], 8),
                    $this->xlsxTexto('F', $rowNum, $item['rango_etiqueta'], $estiloTxt),
                    $this->xlsxNumero('G', $rowNum, $item['saldo'], $estiloCur),
                ], 18);
            }

            $rowNum = $r++;
            $filas[] = $this->xlsxFila($rowNum, [
                $this->xlsxTexto('A', $rowNum, 'TOTAL CARTERA', 4),
                $this->xlsxTexto('B', $rowNum, '', 4),
                $this->xlsxTexto('C', $rowNum, count($cartera).' registros', 4),
                $this->xlsxTexto('D', $rowNum, '', 4),
                $this->xlsxTexto('E', $rowNum, '', 4),
                $this->xlsxTexto('F', $rowNum, '', 4),
                $this->xlsxNumero('G', $rowNum, $totalSaldo, 6),
            ], 20);
        }

        return $this->envolverWorksheetXml($filas, [30, 22, 26, 15, 12, 18, 20]);
    }

    /**
     * @param  array<int, string>  $filasXml
     * @param  array<int, int|float>  $anchos
     */
    private function envolverWorksheetXml(array $filasXml, array $anchos): string
    {
        $colsXml = '<cols>';
        foreach ($anchos as $idx => $ancho) {
            $colNum = $idx + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$ancho.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .'<sheetData>'
            .implode('', $filasXml)
            .'</sheetData>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, string>  $celdasXml
     */
    private function xlsxFila(int $numero, array $celdasXml, int $altura = 0): string
    {
        $attrAltura = $altura > 0 ? ' ht="'.$altura.'" customHeight="1"' : '';

        return '<row r="'.$numero.'"'.$attrAltura.'>'.implode('', $celdasXml).'</row>';
    }

    private function xlsxTexto(string $columna, int $fila, string $texto, int $estilo = 0): string
    {
        $escapado = $this->escaparXml($texto);

        return '<c r="'.$columna.$fila.'" t="inlineStr" s="'.$estilo.'"><is><t xml:space="preserve">'.$escapado.'</t></is></c>';
    }

    private function xlsxNumero(string $columna, int $fila, int|float $valor, int $estilo = 0): string
    {
        $numero = is_float($valor)
            ? (is_finite($valor) ? number_format($valor, 2, '.', '') : '0')
            : (string) $valor;

        return '<c r="'.$columna.$fila.'" s="'.$estilo.'"><v>'.$numero.'</v></c>';
    }

    private function escaparXml(string $texto): string
    {
        $limpio = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto);
        if (! is_string($limpio)) {
            $limpio = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $texto) ?? '';
        }

        return htmlspecialchars($limpio, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function sanitizarNombreHoja(string $nombre): string
    {
        $limpio = str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', trim($nombre));
        $limpio = preg_replace('/\s+/', ' ', $limpio) ?? 'Hoja';

        return mb_substr(trim($limpio) !== '' ? trim($limpio) : 'Hoja', 0, 31, 'UTF-8');
    }

    private function construirContentTypesXml(int $totalHojas): string
    {
        $overrides = '';
        for ($i = 1; $i <= $totalHojas; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function construirRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  array<int, array{nombre: string, xml: string}>  $hojas
     */
    private function construirWorkbookXml(array $hojas): string
    {
        $sheetsXml = '';
        foreach ($hojas as $indice => $hoja) {
            $numero = $indice + 1;
            $nombre = $this->escaparXml($this->sanitizarNombreHoja($hoja['nombre']));
            $sheetsXml .= '<sheet name="'.$nombre.'" sheetId="'.$numero.'" r:id="rId'.$numero.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetsXml.'</sheets>'
            .'</workbook>';
    }

    private function construirWorkbookRelsXml(int $totalHojas): string
    {
        $rels = '';
        for ($i = 1; $i <= $totalHojas; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $stylesRid = $totalHojas + 1;
        $rels .= '<Relationship Id="rId'.$stylesRid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function construirStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2">'
            .'<numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0"/>'
            .'<numFmt numFmtId="165" formatCode="0.0&quot;%&quot;"/>'
            .'</numFmts>'
            .'<fonts count="4">'
            .'<font><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="12">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    public static function formatearCop(int $valor): string
    {
        return CobrosPresentacion::formatearCop($valor, true);
    }
}
