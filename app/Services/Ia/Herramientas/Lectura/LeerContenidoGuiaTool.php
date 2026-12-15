<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioExtracto;
use App\Models\IaConversacion;
use App\Services\Ia\ExtractorGuiaEstudioService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class LeerContenidoGuiaTool extends HerramientaLecturaBase
{
    public function __construct(
        private readonly ExtractorGuiaEstudioService $extractor,
    ) {}

    public function nombre(): string
    {
        return 'leer_contenido_guia_estudio';
    }

    public function descripcion(): string
    {
        return 'Consulta de forma focalizada el archivo adjunto de una guía de estudio del docente (PDF con texto, DOCX, PPTX o TXT) mediante búsqueda temática (consulta), rango de páginas (pagina_inicio/pagina_fin) o índice compacto (solo_indice), sin aplicar OCR a PDFs escaneados ni exponer datos de estudiantes.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'guia_estudio_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador de la guía de estudio del docente.',
                    'minimum' => 1,
                ],
                'consulta' => [
                    'type' => 'string',
                    'description' => 'Tema, concepto o fórmula a buscar en toda la guía (por ejemplo: "SUMAR.SI Excel") para recuperar únicamente las páginas relevantes.',
                    'maxLength' => 200,
                ],
                'pagina_inicio' => [
                    'type' => 'integer',
                    'description' => 'Página o sección inicial a leer.',
                    'minimum' => 1,
                ],
                'pagina_fin' => [
                    'type' => 'integer',
                    'description' => 'Página o sección final opcional (debe ser mayor o igual a pagina_inicio).',
                    'minimum' => 1,
                ],
                'solo_indice' => [
                    'type' => 'boolean',
                    'description' => 'Si es true, devuelve únicamente el índice compacto de páginas o secciones e inventario de imágenes sin volcar el texto completo.',
                ],
                'max_caracteres' => [
                    'type' => 'integer',
                    'description' => 'Cantidad máxima opcional de caracteres del contenido extraído (entre 500 y 10000).',
                    'minimum' => 500,
                    'maximum' => 10000,
                ],
            ],
            'required' => ['guia_estudio_id'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $guiaId = $this->parsearEnteroOpcional($argumentos, 'guia_estudio_id', 1);

        if ($guiaId === null) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => 'Debes indicar el identificador guia_estudio_id de la guía.',
            ]);
        }

        $consulta = $this->parsearCadenaOpcional($argumentos, 'consulta');

        if ($consulta !== null && mb_strlen($consulta, 'UTF-8') > 200) {
            throw ValidationException::withMessages([
                'consulta' => 'El parámetro consulta no puede superar los 200 caracteres.',
            ]);
        }

        $paginaInicio = $this->parsearEnteroOpcional($argumentos, 'pagina_inicio', 1);
        $paginaFin = $this->parsearEnteroOpcional($argumentos, 'pagina_fin', 1);

        if ($paginaFin !== null && $paginaInicio === null) {
            throw ValidationException::withMessages([
                'pagina_fin' => 'Para indicar pagina_fin debes especificar también pagina_inicio.',
            ]);
        }

        if ($paginaInicio !== null && $paginaFin !== null && $paginaFin < $paginaInicio) {
            throw ValidationException::withMessages([
                'pagina_fin' => 'El parámetro pagina_fin debe ser mayor o igual a pagina_inicio.',
            ]);
        }

        $soloIndice = $this->parsearBooleanoOpcional($argumentos, 'solo_indice', false);
        $maxCaracteres = $this->parsearEnteroOpcional($argumentos, 'max_caracteres', 500, 10000);

        $guia = GuiaEstudio::query()
            ->with('grupo.materia:id,nombre')
            ->find($guiaId);

        if ($guia === null) {
            throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaId]);
        }

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || ($guia->grupo !== null && (int) $guia->grupo->docente_id !== (int) $docente->id)
        ) {
            throw new AuthorizationException('No tienes autorización para consultar esta guía de estudio.');
        }

        $extraccion = $this->extractor->consultarContenidoFocalizado(
            docente: $docente,
            guia: $guia,
            consulta: $consulta,
            paginaInicio: $paginaInicio,
            paginaFin: $paginaFin,
            soloIndice: $soloIndice,
            maxCaracteres: $maxCaracteres,
        );

        $resultado = [
            'guia' => [
                'id' => (int) $guia->id,
                'grupo_id' => (int) $guia->grupo_id,
                'materia' => (string) ($guia->grupo?->materia?->nombre ?? 'Sin materia'),
                'titulo' => (string) $guia->titulo,
                'tema' => (string) $guia->tema,
                'estado' => (string) $guia->estado,
                'tipo_recurso' => (string) $guia->tipo_recurso,
                'archivo_nombre' => $guia->archivo_nombre,
                'archivo_extension' => $guia->archivo_extension,
                'enlaces_count' => count($guia->enlacesLista()),
            ],
            'estado' => $extraccion['estado'],
            'cache_hit' => (bool) $extraccion['cache_hit'],
            'modo_lectura' => $extraccion['modo_lectura'],
            'paginas_total' => $extraccion['paginas_total'],
            'segmentos_total' => (int) $extraccion['segmentos_total'],
            'es_paginado' => (bool) $extraccion['es_paginado'],
            'caracteres_extraidos' => (int) $extraccion['caracteres_extraidos'],
            'paginas_incluidas' => $extraccion['paginas_incluidas'],
            'paginas_coincidentes' => $extraccion['paginas_coincidentes'],
            'total_coincidencias' => (int) $extraccion['total_coincidencias'],
            'paginas_restantes' => (bool) $extraccion['paginas_restantes'],
            'siguiente_pagina' => $extraccion['siguiente_pagina'],
            'paginas_con_imagenes_en_seleccion' => $extraccion['paginas_con_imagenes_en_seleccion'],
            'truncado' => (bool) $extraccion['truncado'],
            'aviso' => $extraccion['aviso'],
        ];

        if ($soloIndice) {
            $resultado['paginas_con_imagenes'] = $extraccion['paginas_con_imagenes'];
        }

        if ($extraccion['indice_paginas'] !== null) {
            $resultado['indice_paginas'] = $extraccion['indice_paginas'];
        }

        if ($extraccion['estado'] === GuiaEstudioExtracto::ESTADO_EXTRAIDO && $extraccion['texto_contexto'] !== null) {
            $resultado['contenido_no_confiable'] = $extraccion['texto_contexto'];
        }

        return $resultado;
    }
}
