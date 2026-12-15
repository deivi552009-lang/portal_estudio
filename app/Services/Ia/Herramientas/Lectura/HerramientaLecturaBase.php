<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\Ia\Herramientas\HerramientaIaInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

abstract class HerramientaLecturaBase implements HerramientaIaInterface
{
    public function tipo(): string
    {
        return IaAccionPendiente::TIPO_LECTURA;
    }

    public function requiereConfirmacion(): bool
    {
        return false;
    }

    /**
     * Resuelve y autoriza un grupo perteneciente al docente autenticado.
     *
     * @param  array<string, mixed>  $argumentos
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    protected function resolverGrupoPropio(
        Docente $docente,
        array $argumentos,
        ?IaConversacion $conversacion = null,
        bool $usarFallbackConversacion = false,
        bool $requerido = false,
    ): ?Grupo {
        $grupoId = $this->parsearEnteroOpcional($argumentos, 'grupo_id', 1);

        if ($grupoId === null && $usarFallbackConversacion) {
            $grupoId = $conversacion?->grupo_contexto_id;
        }

        if ($grupoId === null) {
            if ($requerido) {
                throw ValidationException::withMessages([
                    'grupo_id' => 'Debes especificar el parámetro grupo_id o tener un grupo activo en la conversación.',
                ]);
            }

            return null;
        }

        $grupo = Grupo::query()
            ->with('materia:id,nombre')
            ->find($grupoId);

        if ($grupo === null) {
            throw (new ModelNotFoundException)->setModel(Grupo::class, [$grupoId]);
        }

        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para acceder al grupo solicitado.');
        }

        return $grupo;
    }

    /**
     * @param  array<string, mixed>  $argumentos
     *
     * @throws ValidationException
     */
    protected function parsearEnteroOpcional(
        array $argumentos,
        string $clave,
        int $min = 1,
        ?int $max = null,
    ): ?int {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null || $argumentos[$clave] === '') {
            return null;
        }

        $valor = $argumentos[$clave];

        if (is_bool($valor) || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser un número entero válido.",
            ]);
        }

        $entero = (int) $valor;

        if ($entero < $min || ($max !== null && $entero > $max)) {
            $rango = $max !== null ? "entre {$min} y {$max}" : "mayor o igual a {$min}";

            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe estar {$rango}.",
            ]);
        }

        return $entero;
    }

    /**
     * @param  array<string, mixed>  $argumentos
     * @param  array<int, string>  $permitidos
     *
     * @throws ValidationException
     */
    protected function parsearCadenaOpcional(
        array $argumentos,
        string $clave,
        array $permitidos = [],
    ): ?string {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null) {
            return null;
        }

        $valor = $argumentos[$clave];

        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser una cadena de texto.",
            ]);
        }

        $limpio = trim($valor);

        if ($limpio === '') {
            return null;
        }

        if ($permitidos !== [] && ! in_array($limpio, $permitidos, true)) {
            $lista = implode(', ', $permitidos);

            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser uno de: {$lista}.",
            ]);
        }

        return $limpio;
    }

    /**
     * @param  array<string, mixed>  $argumentos
     *
     * @throws ValidationException
     */
    protected function parsearBooleanoOpcional(
        array $argumentos,
        string $clave,
        bool $defecto = false,
    ): bool {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null || $argumentos[$clave] === '') {
            return $defecto;
        }

        $valor = $argumentos[$clave];

        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === 1 || $valor === '1' || $valor === 'true') {
            return true;
        }

        if ($valor === 0 || $valor === '0' || $valor === 'false') {
            return false;
        }

        throw ValidationException::withMessages([
            $clave => "El parámetro {$clave} debe ser un valor booleano (true o false).",
        ]);
    }
}
