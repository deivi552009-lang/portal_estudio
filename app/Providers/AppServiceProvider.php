<?php

namespace App\Providers;

use App\Database\PostgresEmulatedConnection;
use App\Database\PostgresFastConnector;
use App\Services\Ia\Contratos\GeneradorImagenIaInterface;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\Herramientas\Escritura\AplicarValoracionAbiertaConfirmadaTool;
use App\Services\Ia\Herramientas\Escritura\CrearBorradorEvaluacionDigitalTool;
use App\Services\Ia\Herramientas\Escritura\CrearBorradorGuiaEstudioTool;
use App\Services\Ia\Herramientas\Escritura\CrearBorradorTallerTool;
use App\Services\Ia\Herramientas\Escritura\EditarBorradorGuiaEstudioTool;
use App\Services\Ia\Herramientas\Escritura\EliminarContenidoGuiaEstudioTool;
use App\Services\Ia\Herramientas\Lectura\ConsultarCalendarioDocenteTool;
use App\Services\Ia\Herramientas\Lectura\ConsultarEntregasPendientesTool;
use App\Services\Ia\Herramientas\Lectura\ConsultarEvaluacionesDigitalesTool;
use App\Services\Ia\Herramientas\Lectura\ConsultarPonderacionesGrupoTool;
use App\Services\Ia\Herramientas\Lectura\ConsultarResumenNotasGrupoTool;
use App\Services\Ia\Herramientas\Lectura\GuardarTemarioGuiaTool;
use App\Services\Ia\Herramientas\Lectura\LeerContenidoGuiaTool;
use App\Services\Ia\Herramientas\Lectura\ListarGruposDocenteTool;
use App\Services\Ia\Herramientas\Lectura\ListarGuiasEstudioTool;
use App\Services\Ia\Herramientas\Lectura\ProponerTemarioDesdeGuiaTool;
use App\Services\Ia\Herramientas\Lectura\SugerirCalificacionAbiertaTool;
use App\Services\Ia\Herramientas\RegistroHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use App\Services\Ia\Proveedores\DeepSeekAdapter;
use App\Services\Ia\Proveedores\OpenAiAdapter;
use App\Services\Ia\Proveedores\OpenRouterAdapter;
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.pgsql', PostgresFastConnector::class);

        Connection::resolverFor('pgsql', function ($connection, $database, $prefix, $config) {
            return new PostgresEmulatedConnection($connection, $database, $prefix, $config);
        });

        $this->app->singleton(EnrutadorProveedorIaService::class, function ($app): EnrutadorProveedorIaService {
            return new EnrutadorProveedorIaService([
                $app->make(DeepSeekAdapter::class),
                $app->make(OpenAiAdapter::class),
                $app->make(OpenRouterAdapter::class),
            ]);
        });

        $this->app->bind(ProveedorIaInterface::class, EnrutadorProveedorIaService::class);
        $this->app->bind(GeneradorImagenIaInterface::class, VisualizacionPdfIaService::class);

        $this->app->singleton(RegistroHerramientasIa::class, function ($app): RegistroHerramientasIa {
            $registro = new RegistroHerramientasIa;
            $registro->registrar($app->make(ListarGruposDocenteTool::class));
            $registro->registrar($app->make(ConsultarPonderacionesGrupoTool::class));
            $registro->registrar($app->make(ConsultarResumenNotasGrupoTool::class));
            $registro->registrar($app->make(ConsultarEvaluacionesDigitalesTool::class));
            $registro->registrar($app->make(ListarGuiasEstudioTool::class));
            $registro->registrar($app->make(ConsultarCalendarioDocenteTool::class));
            $registro->registrar($app->make(LeerContenidoGuiaTool::class));
            $registro->registrar($app->make(ProponerTemarioDesdeGuiaTool::class));
            $registro->registrar($app->make(GuardarTemarioGuiaTool::class));
            $registro->registrar($app->make(ConsultarEntregasPendientesTool::class));
            $registro->registrar($app->make(SugerirCalificacionAbiertaTool::class));
            $registro->registrar($app->make(CrearBorradorEvaluacionDigitalTool::class));
            $registro->registrar($app->make(CrearBorradorTallerTool::class));
            $registro->registrar($app->make(AplicarValoracionAbiertaConfirmadaTool::class));
            $registro->registrar($app->make(CrearBorradorGuiaEstudioTool::class));
            $registro->registrar($app->make(EditarBorradorGuiaEstudioTool::class));
            $registro->registrar($app->make(EliminarContenidoGuiaEstudioTool::class));

            return $registro;
        });

        $this->app->singleton(ObservabilidadLimitesIaService::class, function (): ObservabilidadLimitesIaService {
            return new ObservabilidadLimitesIaService;
        });

        $this->app->singleton(EjecutorHerramientasIa::class, function ($app): EjecutorHerramientasIa {
            return new EjecutorHerramientasIa($app->make(RegistroHerramientasIa::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('ia-docente', function (Request $request): array {
            $config = config('ia.rate_limit', []);

            if (! filter_var($config['habilitado'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                return [Limit::none()];
            }

            $user = $request->user();
            $docenteId = $user?->docente?->id;
            $claveBase = $docenteId !== null
                ? "docente:{$docenteId}"
                : ($user !== null ? "user:{$user->id}" : 'ip:'.($request->ip() ?? 'anon'));

            $porMinutoRaw = $config['peticiones_por_minuto'] ?? 20;
            $porMinuto = is_numeric($porMinutoRaw) ? max(1, (int) $porMinutoRaw) : 20;

            $limites = [
                Limit::perMinute($porMinuto)->by($claveBase.':minuto'),
            ];

            $porHoraRaw = $config['peticiones_por_hora'] ?? 120;
            if ($porHoraRaw === null || (is_string($porHoraRaw) && trim($porHoraRaw) === '')) {
                $porHora = 0;
            } elseif (is_numeric($porHoraRaw)) {
                $porHora = max(0, (int) $porHoraRaw);
            } else {
                $porHora = 120;
            }

            if ($porHora > 0) {
                $limites[] = Limit::perHour($porHora)->by($claveBase.':hora');
            }

            return $limites;
        });
    }
}
