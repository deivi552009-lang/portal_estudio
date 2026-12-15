<?php

namespace App\Services\Ia\Herramientas;

use App\Models\Docente;
use App\Models\IaConversacion;

interface HerramientaEscrituraIaInterface extends HerramientaIaInterface
{
    /**
     * Valida argumentos y prepara una propuesta sin ejecutar cambios persistentes en el dominio.
     *
     * @param  array<string, mixed>  $argumentos
     * @return array{resumen_docente: array<string, mixed>, parametros_validados: array<string, mixed>}
     */
    public function prepararPropuesta(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array;

    /**
     * Ejecuta la acción de escritura previamente confirmada por el docente tras revalidar reglas y permisos.
     *
     * @param  array<string, mixed>  $parametrosValidados
     * @return array<string, mixed>
     */
    public function ejecutarConfirmada(Docente $docente, array $parametrosValidados, ?IaConversacion $conversacion = null): array;
}
