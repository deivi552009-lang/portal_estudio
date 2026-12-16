<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Services\ActividadesService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EstudianteActividadArchivoController extends Controller
{
    public function ver(Actividad $actividad): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRuta($actividad);
        $path = Storage::disk('public')->path($ruta);
        $mimeType = Storage::disk('public')->mimeType($ruta) ?? 'application/octet-stream';

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function descargar(Actividad $actividad): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($actividad);
        $nombreSeguro = $this->construirNombreDescarga($actividad, $ruta);

        return Storage::disk('public')->download($ruta, $nombreSeguro, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function autorizarYValidarRuta(Actividad $actividad): string
    {
        $estudiante = Auth::user()?->estudiante;

        abort_unless($estudiante !== null, 403);

        $inscrito = $actividad->grupo()
            ->whereHas('estudiantes', function ($query) use ($estudiante): void {
                $query->where('estudiantes.id', $estudiante->id);
            })
            ->exists();

        abort_unless($inscrito, 403);

        if (
            ActividadesService::columnasIndividualesDisponibles()
            && (bool) $actividad->es_individual
            && ! $actividad->estudiantes()->where('estudiantes.id', $estudiante->id)->exists()
        ) {
            abort(403);
        }

        $ruta = (string) ($actividad->archivo ?? '');

        abort_unless(
            $ruta !== ''
            && str_starts_with($ruta, 'actividades/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && Storage::disk('public')->exists($ruta),
            404
        );

        return $ruta;
    }

    private function construirNombreDescarga(Actividad $actividad, string $ruta): string
    {
        $extension = mb_strtolower((string) pathinfo($ruta, PATHINFO_EXTENSION), 'UTF-8');
        $extensionLimpia = preg_replace('/[^a-z0-9]/', '', $extension) ?? '';
        $slug = mb_substr(Str::slug(trim((string) $actividad->titulo)), 0, 120, 'UTF-8');

        if ($slug !== '') {
            return $extensionLimpia !== '' ? "{$slug}.{$extensionLimpia}" : $slug;
        }

        $base = basename(str_replace(["\r", "\n", "\0", '"', '\\', '/'], '', $ruta));

        return ($base !== '' && $base !== '.' && $base !== '..')
            ? $base
            : 'actividad-'.$actividad->id.($extensionLimpia !== '' ? ".{$extensionLimpia}" : '');
    }
}
