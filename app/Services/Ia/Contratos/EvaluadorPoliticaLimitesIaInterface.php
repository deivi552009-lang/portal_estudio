<?php

namespace App\Services\Ia\Contratos;

use App\Models\Docente;
use App\Models\IaConversacion;
use App\Services\Ia\DTOs\ResultadoEvaluacionLimiteIa;

interface EvaluadorPoliticaLimitesIaInterface
{
    /**
     * Evalúa una política personalizada de límites antes de ejecutar una llamada al proveedor de IA.
     */
    public function evaluar(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): ResultadoEvaluacionLimiteIa;
}
