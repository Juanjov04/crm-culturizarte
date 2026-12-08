<?php

namespace Tests\Feature\Crm;

use App\Actions\AsignarStock;
use App\Models\InventarioAsesor;
use App\Models\Visita;
use App\Support\Indicadores;
use App\Support\SeguimientoVisitas;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Observaciones del jurado (TITA2): la cita (visita programada) se separa de la
 * visita realizada, cada visita tiene estado de seguimiento y el administrador
 * ve planificadas frente a concretadas por asesor.
 */
class CitasTest extends CrmTestCase
{
    private function resultado(array $extra = []): array
    {
        return $extra + [
            'estado' => 'realizada',
            'nivel_interes' => 'alto',
            'estado_adopcion' => 'interesado',
            'acuerdos' => 'Revisará las muestras',
            'observaciones' => 'Docente receptivo',
        ];
    }

    private function cita(int $asesorId, int $institucionId, int $docenteId, $fecha): Visita
    {
        return Visita::create([
            'uuid_offline' => (string) Str::uuid(),
            'user_id' => $asesorId,
            'institucion_id' => $institucionId,
            'docente_id' => $docenteId,
            'estado' => 'programada',
            'fecha_visita' => $fecha,
            'fecha_programada' => $fecha,
        ]);
    }

    public function test_el_asesor_agenda_una_cita_futura_desde_la_app(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $this->postJson('/api/v1/visitas', [
            'estado' => 'programada',
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->addDays(2)->setTime(10, 0)->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.estado', 'programada');

        $cita = Visita::firstOrFail();
        $this->assertNull($cita->nivel_interes, 'Una cita aún no tiene resultado.');
        $this->assertNotNull($cita->fecha_programada);
    }

    public function test_no_se_puede_agendar_una_cita_en_el_pasado(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $this->postJson('/api/v1/visitas', [
            'estado' => 'programada',
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->subDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('fecha_visita');
    }

    public function test_realizar_la_cita_registra_lo_ocurrido_y_descuenta_muestras(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $producto = $this->producto();
        $asesor = $this->usuarioConRol('Asesor');
        app(AsignarStock::class)($this->usuarioConRol('Administrador'), $asesor, $producto, 4);
        $cita = $this->cita($asesor->id, $institucion->id, $docente->id, now()->addHour());
        Sanctum::actingAs($asesor);

        $datos = $this->resultado([
            'uuid_offline' => $cita->uuid_offline,
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);

        $this->postJson('/api/v1/visitas', $datos)->assertCreated()->assertJsonPath('data.estado', 'realizada');
        // Reenviarlo (reintento sin señal) no vuelve a descontar.
        $this->postJson('/api/v1/visitas', $datos)->assertOk();

        $cita->refresh();
        $this->assertSame('realizada', $cita->estado);
        $this->assertSame('alto', $cita->nivel_interes);
        $this->assertNotNull($cita->realizada_en);
        $this->assertNotNull($cita->fecha_programada, 'Se conserva la fecha en que estaba agendada.');
        $this->assertSame(1, Visita::count(), 'Realizar la cita no crea otra visita.');
        $this->assertSame(3, (int) InventarioAsesor::where('user_id', $asesor->id)->value('cantidad'));
    }

    public function test_la_visita_realizada_no_puede_tener_fecha_futura(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $this->postJson('/api/v1/visitas', $this->resultado([
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->addDays(2)->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('fecha_visita');
    }

    public function test_cancelar_una_cita_exige_motivo(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $cita = $this->cita($asesor->id, $institucion->id, $docente->id, now()->addDay());
        Sanctum::actingAs($asesor);

        $this->postJson('/api/v1/visitas', ['estado' => 'cancelada', 'uuid_offline' => $cita->uuid_offline])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo_cancelacion');

        $this->postJson('/api/v1/visitas', ['estado' => 'cancelada', 'uuid_offline' => $cita->uuid_offline, 'motivo_cancelacion' => 'El colegio suspendió clases'])
            ->assertCreated();

        $this->assertSame('cancelada', $cita->fresh()->estado);
        $this->assertSame('El colegio suspendió clases', $cita->fresh()->motivo_cancelacion);
    }

    public function test_un_asesor_no_puede_realizar_la_cita_de_otro(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $cita = $this->cita($this->usuarioConRol('Asesor')->id, $institucion->id, $docente->id, now()->addDay());
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $this->postJson('/api/v1/visitas', $this->resultado([
            'uuid_offline' => $cita->uuid_offline,
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
        ]))->assertStatus(409);

        $this->assertSame('programada', $cita->fresh()->estado);
    }

    public function test_portal_agendar_registrar_desde_la_cita_y_cancelar(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $admin = $this->usuarioConRol('Administrador');

        // El administrador agenda la cita para el asesor.
        $this->actingAs($admin)->get(route('visitas.agendar'))->assertOk()->assertSee('Agendar cita');
        $this->actingAs($admin)->post(route('visitas.store'), [
            'estado' => 'programada',
            'asesor_id' => $asesor->id,
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $cita = Visita::firstOrFail();
        $this->assertSame($asesor->id, $cita->user_id);
        $this->assertSame($admin->id, $cita->creada_por);

        // El asesor la ve en su agenda y registra lo ocurrido desde la cita.
        $this->actingAs($asesor)->get(route('dashboard'))->assertOk()->assertSee('Mi agenda')->assertSee($institucion->nombre);
        $this->actingAs($asesor)->get(route('visitas.create', ['cita' => $cita->id]))->assertOk()->assertSee('Registrar la visita de la cita');
        $this->actingAs($asesor)->post(route('visitas.store'), $this->resultado([
            'uuid_offline' => $cita->uuid_offline,
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
        ]))->assertRedirect(route('visitas.show', $cita));
        $this->assertSame('realizada', $cita->fresh()->estado);

        // Otra cita se cancela desde el portal.
        $otra = $this->cita($asesor->id, $institucion->id, $docente->id, now()->addDays(3));
        $this->actingAs($asesor)->post(route('visitas.cancelar', $otra), ['motivo_cancelacion' => 'Docente de vacaciones'])->assertRedirect();
        $this->assertSame('cancelada', $otra->fresh()->estado);

        // El listado permite filtrar por estado.
        $this->actingAs($admin)->get(route('visitas.index', ['estado' => 'cancelada']))->assertOk()->assertSee('Cancelada');
    }

    public function test_seguimiento_planificadas_vs_concretadas_y_cumplimiento(): void
    {
        $this->travelTo(now()->setDay(15)->setTime(12, 0));
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $asesor->update(['name' => 'Asesor Uno']);

        $realizada = $this->cita($asesor->id, $institucion->id, $docente->id, now()->subDays(3));
        $realizada->update(['estado' => 'realizada']);
        $this->cita($asesor->id, $institucion->id, $docente->id, now()->subDays(2)); // vencida
        $cancelada = $this->cita($asesor->id, $institucion->id, $docente->id, now()->subDay());
        $cancelada->update(['estado' => 'cancelada']);
        $this->cita($asesor->id, $institucion->id, $docente->id, now()->addDays(2)); // pendiente

        $resumen = (new SeguimientoVisitas())->resumen();
        $this->assertSame(4, $resumen['planificadas']);
        $this->assertSame(1, $resumen['concretadas']);
        $this->assertSame(1, $resumen['vencidas']);
        $this->assertSame(1, $resumen['pendientes']);
        // 1 concretada de 3 que ya debían ocurrir (realizada, vencida y cancelada).
        $this->assertSame(33.3, $resumen['cumplimiento']);

        $fila = (new SeguimientoVisitas())->porAsesor()->firstWhere('asesor', 'Asesor Uno');
        $this->assertSame(33.3, $fila->cumplimiento);
        $this->assertSame(1, $fila->vencidas);

        $this->actingAs($this->usuarioConRol('Gerente'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Asesor Uno')
            ->assertSee('33.3 %');
    }

    public function test_las_citas_no_cuentan_en_los_indicadores_comerciales(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $this->cita($this->usuarioConRol('Asesor')->id, $institucion->id, $docente->id, now()->addDay());

        $kpis = (new Indicadores(['desde' => now()->startOfYear()->toDateString(), 'hasta' => now()->addMonth()->toDateString()]))->kpis();
        $this->assertSame(0, $kpis['visitas']);
    }

    public function test_la_sincronizacion_offline_agenda_y_realiza_citas(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        Sanctum::actingAs($this->usuarioConRol('Asesor'));
        $uuid = (string) Str::uuid();

        $this->postJson('/api/v1/sincronizacion', ['visitas' => [[
            'uuid_offline' => $uuid,
            'estado' => 'programada',
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->addDay()->toIso8601String(),
        ]]])->assertJsonPath('data.resultados.0.estado', 'sincronizado');

        $this->postJson('/api/v1/sincronizacion', ['visitas' => [$this->resultado([
            'uuid_offline' => $uuid,
            'institucion_id' => $institucion->id,
            'docente_id' => $docente->id,
            'fecha_visita' => now()->toIso8601String(),
        ])]])->assertJsonPath('data.resultados.0.estado', 'sincronizado');

        $this->assertSame('realizada', Visita::firstWhere('uuid_offline', $uuid)->estado);
    }
}
