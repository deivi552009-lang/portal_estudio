<?php

$proveedorPrincipal = strtolower(trim((string) env('IA_PROVEEDOR_PRINCIPAL', 'deepseek')));

if ($proveedorPrincipal === '') {
    $proveedorPrincipal = 'deepseek';
}

$modeloDeepseek = trim((string) env('DEEPSEEK_MODELO', 'deepseek-chat'));
$modeloDeepseek = $modeloDeepseek !== '' ? $modeloDeepseek : 'deepseek-chat';

$modeloOpenai = trim((string) env('OPENAI_MODELO', 'gpt-6-luna'));
$modeloOpenai = $modeloOpenai !== '' ? $modeloOpenai : 'gpt-6-luna';

$modeloOpenrouter = trim((string) env('OPENROUTER_MODELO', 'deepseek/deepseek-chat'));
$modeloOpenrouter = $modeloOpenrouter !== '' ? $modeloOpenrouter : 'deepseek/deepseek-chat';

$modeloPrincipal = match ($proveedorPrincipal) {
    'openai' => $modeloOpenai,
    'openrouter' => $modeloOpenrouter,
    default => $modeloDeepseek,
};

$normalizarLista = static function (mixed $valor, bool $minusculas = false): array {
    $items = is_array($valor)
        ? $valor
        : explode(',', (string) $valor);

    return array_values(array_unique(array_filter(
        array_map(
            static function (mixed $item) use ($minusculas): string {
                if (! is_scalar($item)) {
                    return '';
                }

                $limpio = trim((string) $item);

                return $minusculas ? strtolower($limpio) : $limpio;
            },
            $items
        ),
        static fn (string $item): bool => $item !== ''
    )));
};

$cadenaFallback = $normalizarLista(env('IA_FALLBACK_CADENA', ''), true);

$operacionesConfigurables = [
    'chat_simple' => 'CHAT_SIMPLE',
    'consulta_herramientas' => 'CONSULTA_HERRAMIENTAS',
    'generacion_contenido' => 'GENERACION_CONTENIDO',
    'calificacion_asistida' => 'CALIFICACION_ASISTIDA',
];

$rutasPorOperacion = [];

foreach ($operacionesConfigurables as $operacion => $sufijoEnv) {
    $proveedorRuta = strtolower(trim((string) env("IA_RUTA_{$sufijoEnv}_PROVEEDOR", '')));
    $modeloRuta = trim((string) env("IA_RUTA_{$sufijoEnv}_MODELO", ''));
    $modelosFallbackRuta = $normalizarLista(env("IA_RUTA_{$sufijoEnv}_MODELOS_FALLBACK", ''));

    if ($proveedorRuta === '' && $modeloRuta === '' && $modelosFallbackRuta === []) {
        continue;
    }

    $entradaRuta = [];

    if ($proveedorRuta !== '') {
        $entradaRuta['proveedor'] = $proveedorRuta;
    }

    if ($modeloRuta !== '') {
        $entradaRuta['modelo'] = $modeloRuta;
    }

    if ($modelosFallbackRuta !== []) {
        $entradaRuta['modelos_fallback'] = $modelosFallbackRuta;
    }

    $rutasPorOperacion[$operacion] = $entradaRuta;
}

$maxIntentosTotales = env('IA_MAX_INTENTOS_TOTALES', 4);

$limitePresupuesto = env('IA_PRESUPUESTO_TEMPORAL_USD', 5.0);
$periodoPresupuesto = strtolower(trim((string) env('IA_PRESUPUESTO_TEMPORAL_PERIODO', 'mensual')));

if (! in_array($periodoPresupuesto, ['diario', 'mensual'], true)) {
    $periodoPresupuesto = 'mensual';
}

$accionPresupuesto = strtolower(trim((string) env('IA_PRESUPUESTO_TEMPORAL_ACCION', 'bloquear')));

if (! in_array($accionPresupuesto, ['bloquear', 'alertar'], true)) {
    $accionPresupuesto = 'bloquear';
}

$rateLimitPorMinuto = env('IA_RATE_LIMIT_POR_MINUTO', 20);
$rateLimitPorMinuto = is_numeric($rateLimitPorMinuto) ? max(1, (int) $rateLimitPorMinuto) : 20;

$rateLimitPorHoraRaw = env('IA_RATE_LIMIT_POR_HORA', 120);
if ($rateLimitPorHoraRaw === null || (is_string($rateLimitPorHoraRaw) && trim($rateLimitPorHoraRaw) === '')) {
    $rateLimitPorHora = 0;
} elseif (is_numeric($rateLimitPorHoraRaw)) {
    $rateLimitPorHora = max(0, (int) $rateLimitPorHoraRaw);
} else {
    $rateLimitPorHora = 120;
}

$periodoLimitesDocente = strtolower(trim((string) env('IA_LIMITES_DOCENTE_PERIODO', 'mensual')));
if (! in_array($periodoLimitesDocente, ['diario', 'mensual'], true)) {
    $periodoLimitesDocente = 'mensual';
}

$accionLimitesDocente = strtolower(trim((string) env('IA_LIMITES_DOCENTE_ACCION', 'bloquear')));
if (! in_array($accionLimitesDocente, ['bloquear', 'alertar'], true)) {
    $accionLimitesDocente = 'bloquear';
}

$normalizarTopeEntero = static function (mixed $valor): ?int {
    if ($valor === null || (is_string($valor) && trim($valor) === '') || ! is_numeric($valor)) {
        return null;
    }

    $entero = (int) $valor;

    return $entero > 0 ? $entero : null;
};

$normalizarTopeFloat = static function (mixed $valor): ?float {
    if ($valor === null || (is_string($valor) && trim($valor) === '') || ! is_numeric($valor)) {
        return null;
    }

    $flotante = (float) $valor;

    return $flotante > 0.0 ? $flotante : null;
};

$limitesDocentePorOperacion = [];
foreach ($operacionesConfigurables as $operacion => $sufijoEnv) {
    $limitesDocentePorOperacion[$operacion] = $normalizarTopeEntero(
        env("IA_LIMITE_DOCENTE_OP_{$sufijoEnv}")
    );
}

$deepseekTimeout = env('DEEPSEEK_TIMEOUT', 30);
$deepseekConnectTimeout = env('DEEPSEEK_CONNECT_TIMEOUT', 10);
$openaiTimeout = env('OPENAI_TIMEOUT', 60);
$openaiConnectTimeout = env('OPENAI_CONNECT_TIMEOUT', 10);
$openaiReasoningEffortRaw = strtolower(trim((string) env('OPENAI_REASONING_EFFORT', 'none')));
$openaiReasoningEffort = in_array($openaiReasoningEffortRaw, ['none', 'low', 'medium', 'high', 'xhigh', 'max'], true)
    ? $openaiReasoningEffortRaw
    : 'none';
$openrouterTimeout = env('OPENROUTER_TIMEOUT', 30);
$openrouterConnectTimeout = env('OPENROUTER_CONNECT_TIMEOUT', 10);

$umbralCharsPaginaPdfRaw = env('IA_GUIA_UMBRAL_CHARS_PAGINA_PDF', 40);
$umbralCharsPaginaPdf = is_numeric($umbralCharsPaginaPdfRaw) ? max(1, (int) $umbralCharsPaginaPdfRaw) : 40;

$minCharsTotalesPdfRaw = env('IA_GUIA_MIN_CHARS_TOTALES_PDF', 40);
$minCharsTotalesPdf = is_numeric($minCharsTotalesPdfRaw) ? max(1, (int) $minCharsTotalesPdfRaw) : 40;

$maxCharsContextoGuiaRaw = env('IA_GUIA_MAX_CARACTERES_CONTEXTO', 8000);
$maxCharsContextoGuia = is_numeric($maxCharsContextoGuiaRaw) ? max(500, (int) $maxCharsContextoGuiaRaw) : 8000;

$expiracionAccionesMinutosRaw = env('IA_ACCION_EXPIRACION_MINUTOS', 30);
$expiracionAccionesMinutos = is_numeric($expiracionAccionesMinutosRaw) ? max(1, (int) $expiracionAccionesMinutosRaw) : 30;

return [
    /*
    |--------------------------------------------------------------------------
    | Habilitación general del asistente de IA
    |--------------------------------------------------------------------------
    */
    'habilitado' => filter_var(env('IA_HABILITADO', false), FILTER_VALIDATE_BOOLEAN),

    'proveedor_principal' => $proveedorPrincipal,

    'cadena_fallback' => $cadenaFallback,

    /*
    |--------------------------------------------------------------------------
    | Proveedores de IA configurables
    |--------------------------------------------------------------------------
    */
    'proveedores' => [
        'deepseek' => [
            'api_key' => env('DEEPSEEK_API_KEY'),
            'base_url' => rtrim((string) env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'), '/'),
            'modelo' => $modeloDeepseek,
            'modelos_fallback' => $normalizarLista(env('DEEPSEEK_MODELOS_FALLBACK', '')),
            'timeout' => is_numeric($deepseekTimeout) ? max(1, (int) $deepseekTimeout) : 30,
            'connect_timeout' => is_numeric($deepseekConnectTimeout) ? max(1, (int) $deepseekConnectTimeout) : 10,
        ],

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'base_url' => rtrim((string) env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
            'modelo' => $modeloOpenai,
            'modelos_fallback' => $normalizarLista(env('OPENAI_MODELOS_FALLBACK', '')),
            'reasoning_effort' => $openaiReasoningEffort,
            'organization' => env('OPENAI_ORGANIZATION'),
            'project' => env('OPENAI_PROJECT'),
            'timeout' => is_numeric($openaiTimeout) ? max(1, (int) $openaiTimeout) : 60,
            'connect_timeout' => is_numeric($openaiConnectTimeout) ? max(1, (int) $openaiConnectTimeout) : 10,
        ],

        'openrouter' => [
            'api_key' => env('OPENROUTER_API_KEY'),
            'base_url' => rtrim((string) env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'), '/'),
            'modelo' => $modeloOpenrouter,
            'modelos_fallback' => $normalizarLista(env('OPENROUTER_MODELOS_FALLBACK', '')),
            'usar_fallback_nativo' => filter_var(env('OPENROUTER_FALLBACK_NATIVO', false), FILTER_VALIDATE_BOOLEAN),
            'referer' => env('OPENROUTER_REFERER', env('APP_URL', 'http://localhost')),
            'titulo' => env('OPENROUTER_TITULO', env('APP_NAME', 'Portal Estudio')),
            'timeout' => is_numeric($openrouterTimeout) ? max(1, (int) $openrouterTimeout) : 30,
            'connect_timeout' => is_numeric($openrouterConnectTimeout) ? max(1, (int) $openrouterConnectTimeout) : 10,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mapa de modelos por tipo de operación
    |--------------------------------------------------------------------------
    */
    'modelos_por_operacion' => [
        'chat_simple' => env('IA_MODELO_CHAT_SIMPLE', $modeloPrincipal) ?: $modeloPrincipal,
        'consulta_herramientas' => env('IA_MODELO_CONSULTA_HERRAMIENTAS', $modeloPrincipal) ?: $modeloPrincipal,
        'generacion_contenido' => env('IA_MODELO_GENERACION_CONTENIDO', $modeloPrincipal) ?: $modeloPrincipal,
        'calificacion_asistida' => env('IA_MODELO_CALIFICACION_ASISTIDA', $modeloPrincipal) ?: $modeloPrincipal,
    ],

    /*
    |--------------------------------------------------------------------------
    | Enrutamiento opcional por tipo de operación (proveedor, modelo y fallback)
    |--------------------------------------------------------------------------
    */
    'rutas_por_operacion' => $rutasPorOperacion,

    /*
    |--------------------------------------------------------------------------
    | Límites de reintentos y fallback multi-proveedor
    |--------------------------------------------------------------------------
    */
    'reintentos' => [
        'max_intentos_totales' => is_numeric($maxIntentosTotales)
            ? max(1, (int) $maxIntentosTotales)
            : 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites de ventana de contexto y herramientas
    |--------------------------------------------------------------------------
    */
    'contexto' => [
        'max_mensajes_ventana' => 12,
        'max_caracteres_historial' => 8000,
        'max_caracteres_mensaje_usuario' => 4000,
        'umbral_resumen_mensajes' => 20,
        'max_iteraciones_herramientas' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Presupuesto temporal de consumo
    |--------------------------------------------------------------------------
    */
    'presupuesto_temporal' => [
        'habilitado' => filter_var(
            env('IA_PRESUPUESTO_TEMPORAL_HABILITADO', true),
            FILTER_VALIDATE_BOOLEAN
        ),
        'limite_usd' => is_numeric($limitePresupuesto) ? max(0.0, (float) $limitePresupuesto) : 5.0,
        'periodo' => $periodoPresupuesto,
        'accion_al_superar' => $accionPresupuesto,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limiting por docente (anti-abuso por minuto y por hora)
    |--------------------------------------------------------------------------
    */
    'rate_limit' => [
        'habilitado' => filter_var(env('IA_RATE_LIMIT_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'peticiones_por_minuto' => $rateLimitPorMinuto,
        'peticiones_por_hora' => $rateLimitPorHora,
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites ampliados configurables por docente (salvaguardas técnicas)
    |--------------------------------------------------------------------------
    */
    'limites_docente' => [
        'habilitado' => filter_var(env('IA_LIMITES_DOCENTE_HABILITADO', false), FILTER_VALIDATE_BOOLEAN),
        'periodo' => $periodoLimitesDocente,
        'accion_al_superar' => $accionLimitesDocente,
        'max_peticiones_periodo' => $normalizarTopeEntero(env('IA_LIMITE_DOCENTE_PETICIONES_PERIODO')),
        'max_costo_usd_periodo' => $normalizarTopeFloat(env('IA_LIMITE_DOCENTE_COSTO_USD_PERIODO')),
        'max_peticiones_por_operacion' => $limitesDocentePorOperacion,
    ],

    /*
    |--------------------------------------------------------------------------
    | Extracción de texto de Guías de Estudio (sin OCR automático)
    |--------------------------------------------------------------------------
    */
    'extraccion_guias' => [
        'umbral_caracteres_por_pagina_pdf' => $umbralCharsPaginaPdf,
        'min_caracteres_totales_pdf' => $minCharsTotalesPdf,
        'max_caracteres_contexto' => $maxCharsContextoGuia,
    ],

    /*
    |--------------------------------------------------------------------------
    | Confirmación en 2 pasos de acciones pendientes de IA
    |--------------------------------------------------------------------------
    */
    'acciones_pendientes' => [
        'expiracion_minutos' => $expiracionAccionesMinutos,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tarifas locales estimadas en USD por millón de tokens
    |--------------------------------------------------------------------------
    */
    'tarifas_locales_usd_por_millon' => [
        'deepseek-chat' => [
            'entrada' => 0.27,
            'salida' => 1.10,
        ],
        'deepseek-reasoner' => [
            'entrada' => 0.55,
            'salida' => 2.19,
        ],
        'deepseek/deepseek-chat' => [
            'entrada' => 0.27,
            'salida' => 1.10,
        ],
        'gpt-6-luna' => [
            'entrada' => 0.10,
            'salida' => 0.50,
        ],
        'openai/gpt-6-luna' => [
            'entrada' => 0.10,
            'salida' => 0.50,
        ],
    ],
];
