<?php

namespace Tests\Feature\Ia;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\ResultadoHerramientaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class IaPersistenciaSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private Docente $docenteA;

    private Docente $docenteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente IA A',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create([
            'user_id' => $this->usuarioDocenteA->id,
        ]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente IA B',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create([
            'user_id' => $this->usuarioDocenteB->id,
        ]);
    }

    public function test_tablas_ia_existen_y_las_migraciones_son_reversibles(): void
    {
        $tablas = [
            'ia_conversaciones',
            'ia_mensajes',
            'ia_acciones_pendientes',
            'ia_consumos',
        ];

        foreach ($tablas as $tabla) {
            $this->assertTrue(Schema::hasTable($tabla), "La tabla {$tabla} debe existir.");
        }

        $migraciones = [
            'database/migrations/2026_12_11_000001_create_ia_conversaciones_table.php' => 'ia_conversaciones',
            'database/migrations/2026_12_11_000002_create_ia_mensajes_table.php' => 'ia_mensajes',
            'database/migrations/2026_12_11_000003_create_ia_acciones_pendientes_table.php' => 'ia_acciones_pendientes',
            'database/migrations/2026_12_11_000004_create_ia_consumos_table.php' => 'ia_consumos',
        ];

        foreach (array_reverse($migraciones, true) as $ruta => $tabla) {
            Artisan::call('migrate:rollback', ['--path' => $ruta]);
            $this->assertFalse(
                Schema::hasTable($tabla),
                "La tabla {$tabla} debió eliminarse al revertir {$ruta}."
            );
        }

        foreach ($migraciones as $ruta => $tabla) {
            Artisan::call('migrate', ['--path' => $ruta]);
            $this->assertTrue(
                Schema::hasTable($tabla),
                "La tabla {$tabla} debió recrearse al ejecutar {$ruta}."
            );
        }
    }

    public function test_aislamiento_por_docente_en_conversaciones_acciones_y_consumos(): void
    {
        $convA = $this->crearConversacion($this->docenteA, ['titulo' => 'Chat Docente A']);
        $convB = $this->crearConversacion($this->docenteB, ['titulo' => 'Chat Docente B']);

        $msgA = $this->crearMensaje($convA, IaMensaje::ROL_USER, 'Hola IA');
        $msgB = $this->crearMensaje($convB, IaMensaje::ROL_USER, 'Hola IA B');

        $accionA = $this->crearAccionPendiente($convA, $this->docenteA, $msgA, 'key-docente-a');
        $accionB = $this->crearAccionPendiente($convB, $this->docenteB, $msgB, 'key-docente-b');

        $consumoA = $this->crearConsumo($this->docenteA, $convA, $msgA);
        $consumoB = $this->crearConsumo($this->docenteB, $convB, $msgB);

        $this->assertSame(
            [$convA->id],
            IaConversacion::delDocente($this->docenteA)->pluck('id')->all()
        );
        $this->assertSame(
            [$convB->id],
            IaConversacion::delDocente($this->docenteB->id)->pluck('id')->all()
        );

        $this->assertSame(
            [$accionA->id],
            IaAccionPendiente::delDocente($this->docenteA)->pluck('id')->all()
        );
        $this->assertSame(
            [$accionB->id],
            IaAccionPendiente::delDocente($this->docenteB->id)->pluck('id')->all()
        );

        $this->assertSame(
            [$consumoA->id],
            IaConsumo::delDocente($this->docenteA)->pluck('id')->all()
        );
        $this->assertSame(
            [$consumoB->id],
            IaConsumo::delDocente($this->docenteB->id)->pluck('id')->all()
        );

        $this->assertSame([$convA->id], $this->docenteA->iaConversaciones->pluck('id')->all());
        $this->assertSame([$accionA->id], $this->docenteA->iaAccionesPendientes->pluck('id')->all());
        $this->assertSame([$consumoA->id], $this->docenteA->iaConsumos->pluck('id')->all());
    }

    public function test_archivado_y_borrado_en_cascada_de_conversacion(): void
    {
        $activa = $this->crearConversacion($this->docenteA, ['titulo' => 'Activa']);
        $archivada = $this->crearConversacion($this->docenteA, [
            'titulo' => 'Archivada',
            'archivada_at' => now(),
        ]);

        $this->assertFalse($activa->estaArchivada());
        $this->assertTrue($archivada->estaArchivada());
        $this->assertSame([$activa->id], IaConversacion::activas()->pluck('id')->all());
        $this->assertSame([$archivada->id], IaConversacion::archivadas()->pluck('id')->all());

        $mensaje = $this->crearMensaje($activa, IaMensaje::ROL_ASSISTANT, 'Respuesta', [
            'finish_reason' => 'stop',
        ]);
        $accion = $this->crearAccionPendiente($activa, $this->docenteA, $mensaje, 'key-cascada');
        $consumo = $this->crearConsumo($this->docenteA, $activa, $mensaje);

        $this->assertTrue($mensaje->conversacion->is($activa));
        $this->assertSame([$mensaje->id], $activa->mensajes->pluck('id')->all());
        $this->assertSame([$accion->id], $activa->accionesPendientes->pluck('id')->all());
        $this->assertSame([$consumo->id], $activa->consumos->pluck('id')->all());

        $activa->delete();

        $this->assertDatabaseMissing('ia_conversaciones', ['id' => $activa->id]);
        $this->assertDatabaseMissing('ia_mensajes', ['id' => $mensaje->id]);
        $this->assertDatabaseMissing('ia_acciones_pendientes', ['id' => $accion->id]);

        $consumoActualizado = IaConsumo::find($consumo->id);
        $this->assertNotNull($consumoActualizado);
        $this->assertNull($consumoActualizado->conversacion_id);
        $this->assertNull($consumoActualizado->mensaje_id);
        $this->assertTrue($consumoActualizado->docente->is($this->docenteA));
    }

    public function test_restriccion_unica_de_idempotency_key_en_acciones_pendientes(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA);
        $mensaje = $this->crearMensaje($conversacion, IaMensaje::ROL_TOOL, '{"ok":true}');

        $pendiente = $this->crearAccionPendiente(
            $conversacion,
            $this->docenteA,
            $mensaje,
            'clave-idempotencia-unica',
            [
                'estado' => IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION,
                'confirmada_por_user_id' => $this->usuarioDocenteA->id,
                'confirmada_at' => now(),
            ]
        );

        $ejecutada = $this->crearAccionPendiente(
            $conversacion,
            $this->docenteA,
            $mensaje,
            'clave-idempotencia-otra',
            [
                'estado' => IaAccionPendiente::ESTADO_EJECUTADA,
                'ejecutada_at' => now(),
            ]
        );

        $this->assertSame([$pendiente->id], IaAccionPendiente::pendientes()->pluck('id')->all());
        $this->assertNotSame($pendiente->id, $ejecutada->id);
        $this->assertTrue($pendiente->conversacion->is($conversacion));
        $this->assertTrue($pendiente->mensaje->is($mensaje));
        $this->assertTrue($pendiente->docente->is($this->docenteA));
        $this->assertTrue($pendiente->confirmadaPor->is($this->usuarioDocenteA));

        $this->expectException(QueryException::class);

        $this->crearAccionPendiente(
            $conversacion,
            $this->docenteA,
            $mensaje,
            'clave-idempotencia-unica'
        );
    }

    public function test_null_on_delete_de_grupo_contexto_al_eliminar_grupo(): void
    {
        $materia = Materia::create(['nombre' => 'Cálculo I']);
        $grupo = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $conversacion = $this->crearConversacion($this->docenteA, [
            'grupo_contexto_id' => $grupo->id,
        ]);

        $this->assertTrue($conversacion->grupoContexto->is($grupo));

        $grupo->delete();

        $this->assertDatabaseHas('ia_conversaciones', ['id' => $conversacion->id]);
        $this->assertNull($conversacion->fresh()->grupo_contexto_id);
    }

    public function test_config_ia_tiene_estructura_y_valores_por_defecto_seguros(): void
    {
        $config = config('ia');

        $this->assertIsArray($config);
        $this->assertFalse($config['habilitado']);
        $this->assertSame('deepseek', $config['proveedor_principal']);
        $this->assertSame([], $config['cadena_fallback']);

        $this->assertArrayHasKey('deepseek', $config['proveedores']);
        $this->assertArrayHasKey('openrouter', $config['proveedores']);
        $this->assertSame('https://api.deepseek.com', $config['proveedores']['deepseek']['base_url']);
        $this->assertSame('deepseek-chat', $config['proveedores']['deepseek']['modelo']);
        $this->assertSame(30, $config['proveedores']['deepseek']['timeout']);
        $this->assertSame(10, $config['proveedores']['deepseek']['connect_timeout']);
        $this->assertSame('https://openrouter.ai/api/v1', $config['proveedores']['openrouter']['base_url']);

        $this->assertSame([
            'chat_simple' => 'deepseek-chat',
            'consulta_herramientas' => 'deepseek-chat',
            'generacion_contenido' => 'deepseek-chat',
            'calificacion_asistida' => 'deepseek-chat',
        ], $config['modelos_por_operacion']);

        $this->assertSame([
            'max_mensajes_ventana' => 12,
            'max_caracteres_historial' => 8000,
            'max_caracteres_mensaje_usuario' => 4000,
            'umbral_resumen_mensajes' => 20,
            'max_iteraciones_herramientas' => 6,
        ], $config['contexto']);

        $this->assertSame([
            'habilitado' => true,
            'limite_usd' => 5.0,
            'periodo' => 'mensual',
            'accion_al_superar' => 'bloquear',
        ], $config['presupuesto_temporal']);

        $this->assertIsArray($config['tarifas_locales_usd_por_millon']);
        $this->assertArrayHasKey('deepseek-chat', $config['tarifas_locales_usd_por_millon']);
    }

    public function test_dtos_y_excepcion_tipada_no_exponen_credenciales_ni_secretos(): void
    {
        $this->assertTrue(interface_exists(ProveedorIaInterface::class));

        $llamada = new LlamadaHerramientaIa(
            id: 'call_1',
            nombre: 'consultar_grupos',
            argumentos: ['semestre' => 1]
        );
        $resultadoHerramienta = new ResultadoHerramientaIa(
            toolCallId: 'call_1',
            nombre: 'consultar_grupos',
            exitoso: true,
            contenido: '{"grupos":[]}'
        );
        $mensaje = new MensajeIa(
            rol: IaMensaje::ROL_USER,
            contenido: 'Resume mis grupos',
            toolCalls: [$llamada]
        );
        $solicitud = new SolicitudIa(
            mensajes: [$mensaje],
            modelo: 'deepseek-chat',
            tipoOperacion: IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS,
            herramientas: [['name' => 'consultar_grupos']],
            temperatura: 0.2,
            maxTokens: 500,
            metadatos: [
                'docente_id' => $this->docenteA->id,
                'api_key' => 'sk-supersecreto123456',
                'authorization' => 'Bearer token-ultra-secreto',
                'nota' => 'Fallo con sk-claveocultaxyz',
            ]
        );

        $propiedadesSolicitud = array_map(
            static fn ($prop): string => $prop->getName(),
            (new ReflectionClass(SolicitudIa::class))->getProperties()
        );
        foreach (['apiKey', 'api_key', 'secret', 'token', 'credenciales', 'password'] as $prohibida) {
            $this->assertNotContains($prohibida, $propiedadesSolicitud);
        }

        $serializadoSolicitud = json_encode($solicitud, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('sk-supersecreto123456', $serializadoSolicitud);
        $this->assertStringNotContainsString('token-ultra-secreto', $serializadoSolicitud);
        $this->assertStringNotContainsString('sk-claveocultaxyz', $serializadoSolicitud);
        $this->assertSame($this->docenteA->id, $solicitud->metadatos['docente_id']);
        $this->assertSame('[REDACTADO]', $solicitud->metadatos['api_key']);
        $this->assertSame('[REDACTADO]', $solicitud->metadatos['authorization']);

        $uso = new UsoIa(
            tokensEntrada: 100,
            tokensSalida: 50,
            tokensTotal: 150,
            costoUsd: 0.00012,
            moneda: 'USD',
            fuentePrecio: IaConsumo::FUENTE_ESTIMADO_LOCAL
        );
        $respuesta = new RespuestaIa(
            contenido: 'Tienes 2 grupos.',
            proveedor: 'deepseek',
            modelo: 'deepseek-chat',
            uso: $uso,
            latenciaMs: 320,
            llamadasHerramientas: [$llamada],
            finishReason: 'stop',
            esFallback: false,
            intentos: [
                [
                    'proveedor' => 'deepseek',
                    'estado' => 'exitoso',
                    'detalle' => 'Bearer secreto-abc-123 sk-prueba999',
                ],
            ]
        );

        $propiedadesRespuesta = array_map(
            static fn ($prop): string => $prop->getName(),
            (new ReflectionClass(RespuestaIa::class))->getProperties()
        );
        foreach (['apiKey', 'api_key', 'secret', 'token', 'credenciales', 'password'] as $prohibida) {
            $this->assertNotContains($prohibida, $propiedadesRespuesta);
        }

        $serializadoRespuesta = json_encode($respuesta, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secreto-abc-123', $serializadoRespuesta);
        $this->assertStringNotContainsString('sk-prueba999', $serializadoRespuesta);
        $this->assertTrue($resultadoHerramienta->exitoso);

        $recuperable = new ErrorProveedorIaException(
            mensaje: 'Timeout enviando Bearer tok_privado_999 con clave sk-deepseek-secreta123, api_key=mi_secreto y x-api-key: cabecera_privada',
            categoria: ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
            proveedor: 'deepseek',
            codigoError: 'timeout',
            httpStatus: 504,
            modelo: 'deepseek-chat'
        );
        $this->assertTrue($recuperable->esRecuperable());
        $this->assertFalse($recuperable->esSaldoAgotado());
        $this->assertFalse($recuperable->esDefinitivo());
        $this->assertSame('deepseek', $recuperable->proveedor);
        $this->assertSame('deepseek-chat', $recuperable->modelo);
        $this->assertStringNotContainsString('tok_privado_999', $recuperable->getMessage());
        $this->assertStringNotContainsString('sk-deepseek-secreta123', $recuperable->getMessage());
        $this->assertStringNotContainsString('mi_secreto', $recuperable->getMessage());
        $this->assertStringNotContainsString('cabecera_privada', $recuperable->getMessage());

        $saldoAgotado = new ErrorProveedorIaException(
            mensaje: 'Saldo agotado',
            categoria: ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO
        );
        $this->assertTrue($saldoAgotado->esSaldoAgotado());

        $definitivo = new ErrorProveedorIaException(
            mensaje: 'Payload inválido',
            categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO
        );
        $this->assertTrue($definitivo->esDefinitivo());
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearConversacion(Docente $docente, array $atributos = []): IaConversacion
    {
        return IaConversacion::create(array_merge([
            'docente_id' => $docente->id,
            'espacio_tipo' => IaConversacion::ESPACIO_PERSONAL,
            'titulo' => 'Conversación de prueba',
            'mensajes_count' => 0,
            'ultima_interaccion_at' => now(),
        ], $atributos));
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function crearMensaje(
        IaConversacion $conversacion,
        string $rol,
        ?string $contenido = null,
        ?array $metadata = null
    ): IaMensaje {
        return IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => $rol,
            'contenido' => $contenido,
            'metadata' => $metadata,
            'tokens_estimados' => 25,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearAccionPendiente(
        IaConversacion $conversacion,
        Docente $docente,
        ?IaMensaje $mensaje,
        string $idempotencyKey,
        array $atributos = []
    ): IaAccionPendiente {
        return IaAccionPendiente::create(array_merge([
            'conversacion_id' => $conversacion->id,
            'mensaje_id' => $mensaje?->id,
            'docente_id' => $docente->id,
            'herramienta' => 'crear_evento_calendario',
            'tipo' => IaAccionPendiente::TIPO_ESCRITURA,
            'idempotency_key' => $idempotencyKey,
            'estado' => IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION,
            'resumen_docente' => ['accion' => 'Crear evento'],
            'parametros_validados' => ['titulo' => 'Clase extra'],
        ], $atributos));
    }

    private function crearConsumo(
        Docente $docente,
        IaConversacion $conversacion,
        IaMensaje $mensaje
    ): IaConsumo {
        return IaConsumo::create([
            'docente_id' => $docente->id,
            'espacio_tipo' => IaConversacion::ESPACIO_PERSONAL,
            'conversacion_id' => $conversacion->id,
            'mensaje_id' => $mensaje->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'es_fallback' => false,
            'tokens_entrada' => 120,
            'tokens_salida' => 80,
            'tokens_total' => 200,
            'costo_usd' => 0.000120,
            'moneda' => 'USD',
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'latencia_ms' => 250,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
    }
}
