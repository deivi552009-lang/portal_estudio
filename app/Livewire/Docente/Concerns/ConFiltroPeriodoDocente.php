<?php

namespace App\Livewire\Docente\Concerns;

use App\Models\Docente;
use App\Models\Grupo;
use App\Services\ContextoPeriodoDocenteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

trait ConFiltroPeriodoDocente
{
    public string $anioFiltroPeriodo = '';

    public string $periodoFiltroId = '';

    #[Locked]
    public bool $tienePeriodosConfigurados = false;

    /**
     * @var array<int, int>
     */
    #[Locked]
    public array $aniosFiltroPeriodo = [];

    /**
     * @var array<int, array{id: int, anio: int, nombre: string, etiqueta: string, activo: bool, solo_lectura: bool}>
     */
    #[Locked]
    public array $periodosFiltroOpciones = [];

    #[Locked]
    public bool $periodoSoloLectura = false;

    #[Locked]
    public string $periodoSeleccionadoEtiqueta = '';

    #[Locked]
    public bool $periodoPermiteNivelaciones = false;

    #[Locked]
    public float $periodoNotaMinima = 3.0;

    protected function inicializarFiltroPeriodo(?Grupo $grupoContexto = null): void
    {
        $docente = $this->resolverDocenteFiltroPeriodo();

        if (! $docente) {
            return;
        }

        $service = app(ContextoPeriodoDocenteService::class);
        $contexto = $grupoContexto !== null
            ? $service->sincronizarDesdeGrupo($docente, $grupoContexto)
            : $service->resolverContexto($docente);

        $this->aplicarContextoPeriodo($contexto);
    }

    public function updatedAnioFiltroPeriodo(mixed $valor): void
    {
        $docente = $this->resolverDocenteFiltroPeriodo();

        if (! $docente) {
            return;
        }

        $anio = is_numeric($valor) ? (int) $valor : null;
        session()->forget([
            'docente_ultimo_grupo',
            'docente_monitoreo_ultimo_grupo',
            'docente_revision_ultimo_grupo',
        ]);
        $contexto = app(ContextoPeriodoDocenteService::class)->resolverContexto($docente, $anio, null, true);
        $this->aplicarContextoPeriodo($contexto);
        $this->alCambiarPeriodoFiltro();
    }

    public function updatedPeriodoFiltroId(mixed $valor): void
    {
        $docente = $this->resolverDocenteFiltroPeriodo();

        if (! $docente) {
            return;
        }

        $periodoId = is_numeric($valor) ? (int) $valor : null;
        session()->forget([
            'docente_ultimo_grupo',
            'docente_monitoreo_ultimo_grupo',
            'docente_revision_ultimo_grupo',
        ]);
        $contexto = app(ContextoPeriodoDocenteService::class)->resolverContexto($docente, null, $periodoId, true);
        $this->aplicarContextoPeriodo($contexto);
        $this->alCambiarPeriodoFiltro();
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        // Los componentes consumidores pueden sobrescribir este hook.
    }

    protected function periodoFiltroIdInt(): ?int
    {
        return $this->tienePeriodosConfigurados && is_numeric($this->periodoFiltroId) && (int) $this->periodoFiltroId > 0
            ? (int) $this->periodoFiltroId
            : null;
    }

    protected function aplicarFiltroPeriodoAGruposQuery(Builder|Relation $query): Builder|Relation
    {
        $periodoId = $this->periodoFiltroIdInt();

        if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
            $query->where('periodo_id', $periodoId);
        }

        return $query;
    }

    protected function asegurarPeriodoEditable(?Grupo $grupo = null, string $campoError = 'periodo'): bool
    {
        $bloqueado = $this->periodoSoloLectura || ($grupo !== null && ! $grupo->esEditable());

        if ($bloqueado) {
            $this->addError($campoError, 'Período cerrado · Modo solo lectura. No se permiten modificaciones en este período.');

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $contexto
     */
    protected function aplicarContextoPeriodo(array $contexto): void
    {
        $this->tienePeriodosConfigurados = (bool) ($contexto['tiene_periodos'] ?? false);
        $this->aniosFiltroPeriodo = (array) ($contexto['anios'] ?? []);
        $this->periodosFiltroOpciones = (array) ($contexto['periodos_opciones'] ?? []);
        $this->anioFiltroPeriodo = isset($contexto['anio_seleccionado']) && $contexto['anio_seleccionado'] !== null
            ? (string) $contexto['anio_seleccionado']
            : '';
        $this->periodoFiltroId = isset($contexto['periodo_seleccionado_id']) && $contexto['periodo_seleccionado_id'] !== null
            ? (string) $contexto['periodo_seleccionado_id']
            : '';
        $this->periodoSoloLectura = (bool) ($contexto['solo_lectura'] ?? false);
        $this->periodoSeleccionadoEtiqueta = (string) ($contexto['periodo_etiqueta'] ?? '');
        $this->periodoPermiteNivelaciones = (bool) ($contexto['permite_nivelaciones'] ?? false);
        $this->periodoNotaMinima = (float) ($contexto['nota_minima_aprobatoria'] ?? 3.0);
    }

    protected function resolverDocenteFiltroPeriodo(): ?Docente
    {
        if (property_exists($this, 'docenteCache') && $this->docenteCache instanceof Docente) {
            return $this->docenteCache;
        }

        return Auth::user()?->docente;
    }
}
