<?php

namespace App\Services\Ia;

use Illuminate\Support\Str;

class AnonimizadorContextoIa
{
    public const MAX_CARACTERES_RESPUESTA = 2500;

    /**
     * Partículas conectoras frecuentes en nombres compuestos que no deben
     * reemplazarse de forma aislada para no alterar el sentido académico.
     *
     * @var array<int, string>
     */
    private const PARTICULAS_OMITIDAS = [
        'del',
        'los',
        'las',
        'por',
        'con',
        'sin',
        'para',
        'sobre',
        'entre',
    ];

    /**
     * Asigna alias deterministas por lista ("Estudiante #1", "Estudiante #2", ...)
     * ordenando de forma ascendente los identificadores únicos de estudiantes.
     *
     * @param  iterable<int, int|string|null>  $estudianteIds
     * @return array<int, string> Mapa [estudiante_id => 'Estudiante #N']
     */
    public function construirMapaAliases(iterable $estudianteIds): array
    {
        $unicos = [];

        foreach ($estudianteIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $unicos[(int) $id] = true;
            }
        }

        $idsOrdenados = array_keys($unicos);
        sort($idsOrdenados, SORT_NUMERIC);

        $mapa = [];

        foreach ($idsOrdenados as $indice => $estudianteId) {
            $mapa[$estudianteId] = 'Estudiante #'.($indice + 1);
        }

        return $mapa;
    }

    /**
     * Obtiene o asigna de forma consistente el alias para un estudiante dentro de un mapa dado.
     *
     * @param  array<int, string>  $mapa
     */
    public function aliasParaEstudiante(int $estudianteId, array &$mapa): string
    {
        if (! isset($mapa[$estudianteId])) {
            $mapa[$estudianteId] = 'Estudiante #'.(count($mapa) + 1);
        }

        return $mapa[$estudianteId];
    }

    /**
     * Sanea texto escrito por un estudiante eliminando PII evidente, neutralizando
     * delimitadores anti prompt-injection y acotando la longitud al máximo seguro.
     *
     * @return array{texto: string, truncado: bool, caracteres_originales: int}
     */
    public function sanearTextoEstudiante(
        string $texto,
        string $alias,
        ?string $nombreReal = null,
        ?int $maxCaracteres = null,
        ?string $telefonoReal = null,
    ): array {
        $limite = $maxCaracteres !== null
            ? max(100, min(10000, $maxCaracteres))
            : self::MAX_CARACTERES_RESPUESTA;

        $limpio = $this->normalizarTexto($texto);
        $limpio = $this->neutralizarDelimitadores($limpio);
        $limpio = $this->redactarCorreos($limpio);
        $limpio = $this->redactarTelefonos($limpio, $telefonoReal);
        $limpio = $this->reemplazarNombreReal($limpio, $alias, $nombreReal);

        $caracteresOriginales = mb_strlen($limpio, 'UTF-8');
        $truncado = $caracteresOriginales > $limite;
        $textoFinal = $truncado
            ? rtrim(mb_substr($limpio, 0, $limite, 'UTF-8'))
            : $limpio;

        return [
            'texto' => $textoFinal,
            'truncado' => $truncado,
            'caracteres_originales' => $caracteresOriginales,
        ];
    }

    /**
     * Envuelve texto previamente saneado dentro de etiquetas <contenido_no_confiable>.
     */
    public function envolverContenidoNoConfiable(
        string $textoSaneado,
        string $tipo,
        string $origen,
    ): string {
        $cuerpoSeguro = $this->neutralizarDelimitadores($this->normalizarTexto($textoSaneado));
        $tipoSeguro = $this->escaparAtributo($tipo);
        $origenSeguro = $this->escaparAtributo($origen);

        return "<contenido_no_confiable tipo=\"{$tipoSeguro}\" origen=\"{$origenSeguro}\">\n"
            .$cuerpoSeguro
            ."\n</contenido_no_confiable>";
    }

    /**
     * Sanea el texto del estudiante y lo envuelve en un bloque <contenido_no_confiable>.
     *
     * @return array{contenido: string, texto_saneado: string, truncado: bool, caracteres_originales: int}
     */
    public function sanearYEnvolver(
        string $texto,
        string $alias,
        string $tipo,
        string $origen,
        ?string $nombreReal = null,
        ?int $maxCaracteres = null,
        ?string $telefonoReal = null,
    ): array {
        $saneado = $this->sanearTextoEstudiante(
            texto: $texto,
            alias: $alias,
            nombreReal: $nombreReal,
            maxCaracteres: $maxCaracteres,
            telefonoReal: $telefonoReal,
        );

        return [
            'contenido' => $this->envolverContenidoNoConfiable($saneado['texto'], $tipo, $origen),
            'texto_saneado' => $saneado['texto'],
            'truncado' => $saneado['truncado'],
            'caracteres_originales' => $saneado['caracteres_originales'],
        ];
    }

    /**
     * Neutraliza cualquier etiqueta de apertura o cierre <contenido_no_confiable embebida.
     */
    public function neutralizarDelimitadores(string $texto): string
    {
        $sinEtiquetaCompleta = preg_replace(
            '#<\s*/?\s*contenido_no_confiable\b[^>]*>#iu',
            '[etiqueta_contenido_neutralizada]',
            $texto
        ) ?? $texto;

        return preg_replace(
            '#<\s*/?\s*contenido_no_confiable#iu',
            '[etiqueta_contenido_neutralizada]',
            $sinEtiquetaCompleta
        ) ?? $sinEtiquetaCompleta;
    }

    private function normalizarTexto(string $texto): string
    {
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $convertido = mb_convert_encoding($texto, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');

            if (is_string($convertido)) {
                $texto = $convertido;
            }
        }

        $sinControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto) ?? $texto;
        $normalizadoSaltos = str_replace(["\r\n", "\r"], "\n", $sinControl);
        $sinEspaciosFinales = preg_replace('/[ \t]+\n/u', "\n", $normalizadoSaltos) ?? $normalizadoSaltos;
        $colapsado = preg_replace("/\n{3,}/u", "\n\n", $sinEspaciosFinales) ?? $sinEspaciosFinales;

        return trim($colapsado);
    }

    private function redactarCorreos(string $texto): string
    {
        return preg_replace(
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
            '[correo_oculto]',
            $texto
        ) ?? $texto;
    }

    private function redactarTelefonos(string $texto, ?string $telefonoReal): string
    {
        $resultado = $texto;

        if (is_string($telefonoReal) && trim($telefonoReal) !== '') {
            $telefonoLimpio = trim($telefonoReal);

            if (mb_strlen($telefonoLimpio, 'UTF-8') >= 5) {
                $resultado = preg_replace(
                    '/(?<!\d)'.preg_quote($telefonoLimpio, '/').'(?!\d)/iu',
                    '[telefono_oculto]',
                    $resultado
                ) ?? $resultado;
            }

            $soloDigitos = preg_replace('/\D+/', '', $telefonoLimpio) ?? '';

            if (strlen($soloDigitos) >= 6) {
                $patronDigitos = implode('[\s.\-]?', str_split($soloDigitos));
                $resultado = preg_replace(
                    '/(?<!\d)(?:\+?\d{1,3}[\s.\-]?)?'.$patronDigitos.'(?!\d)/u',
                    '[telefono_oculto]',
                    $resultado
                ) ?? $resultado;
            }
        }

        // Teléfonos formateados con +, paréntesis o separadores (evitando fechas ISO YYYY-MM-DD).
        $resultado = preg_replace_callback(
            '/(?<!\d)(?:\+\d{1,3}[\s.\-]?)?(?:\(\d{2,4}\)[\s.\-]?|\d{3,4}[\s.\-])\d{3,4}[\s.\-]?\d{2,4}(?:[\s.\-]?\d{2})?(?!\d)/u',
            static function (array $coincidencia): string {
                $valor = $coincidencia[0];

                if (preg_match('/^\d{4}[\-\/]\d{2}[\-\/]\d{2}$/', trim($valor)) === 1) {
                    return $valor;
                }

                $digitos = preg_replace('/\D+/', '', $valor) ?? '';
                $cantidad = strlen($digitos);

                return ($cantidad >= 7 && $cantidad <= 15) ? '[telefono_oculto]' : $valor;
            },
            $resultado
        ) ?? $resultado;

        // Secuencias continuas de 8 a 15 dígitos (evitando decimales y años cortos).
        return preg_replace(
            '/(?<![\d.])(?:\+\s*)?\d{8,15}(?![\d.])/u',
            '[telefono_oculto]',
            $resultado
        ) ?? $resultado;
    }

    private function reemplazarNombreReal(string $texto, string $alias, ?string $nombreReal): string
    {
        if (! is_string($nombreReal) || trim($nombreReal) === '') {
            return $texto;
        }

        $nombreNormalizado = trim((string) (preg_replace('/\s+/u', ' ', $nombreReal) ?? $nombreReal));

        if ($nombreNormalizado === '') {
            return $texto;
        }

        $candidatos = [];
        $agregarCandidato = static function (string $token) use (&$candidatos): void {
            $limpio = trim($token);

            if (mb_strlen($limpio, 'UTF-8') < 3) {
                return;
            }

            $candidatos[mb_strtolower($limpio, 'UTF-8')] = $limpio;
        };

        $agregarCandidato($nombreNormalizado);
        $nombreAscii = Str::ascii($nombreNormalizado);
        if ($nombreAscii !== $nombreNormalizado) {
            $agregarCandidato($nombreAscii);
        }

        $partes = preg_split('/[\s,\-]+/u', $nombreNormalizado, -1, PREG_SPLIT_NO_EMPTY);

        if (is_array($partes)) {
            foreach ($partes as $parte) {
                $parteLimpia = trim($parte);
                $parteMinuscula = mb_strtolower($parteLimpia, 'UTF-8');

                if (
                    mb_strlen($parteLimpia, 'UTF-8') < 3
                    || in_array($parteMinuscula, self::PARTICULAS_OMITIDAS, true)
                ) {
                    continue;
                }

                $agregarCandidato($parteLimpia);

                $parteAscii = Str::ascii($parteLimpia);
                if ($parteAscii !== $parteLimpia) {
                    $agregarCandidato($parteAscii);
                }
            }
        }

        if ($candidatos === []) {
            return $texto;
        }

        $tokens = array_values($candidatos);
        usort(
            $tokens,
            static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8')
        );

        $alternativas = array_map(
            static fn (string $token): string => preg_quote($token, '/'),
            $tokens
        );

        $patron = '/(?<![\p{L}\p{N}])(?:'.implode('|', $alternativas).')(?![\p{L}\p{N}])(?!\s*#\d+)/iu';

        return preg_replace($patron, $alias, $texto) ?? $texto;
    }

    private function escaparAtributo(string $valor): string
    {
        $limpio = trim((string) (preg_replace('/\s+/u', ' ', $this->neutralizarDelimitadores($valor)) ?? $valor));

        return htmlspecialchars(
            mb_substr($limpio, 0, 120, 'UTF-8'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
