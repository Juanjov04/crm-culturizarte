<?php

namespace Tests\Feature\Crm;

use App\Models\Docente;

/**
 * Sprint 3 - CRUD de docentes vinculados a instituciones.
 */
class DocenteWebTest extends CrmTestCase
{
    public function test_crea_docente_en_institucion_activa(): void
    {
        $institucion = $this->institucion();
        $asesor = $this->usuarioConRol('Asesor');

        $this->actingAs($this->usuarioConRol('Administrador'))
            ->post(route('docentes.store'), [
                'institucion_id' => $institucion->id,
                'nombres' => 'Luis',
                'apellidos' => 'Torres',
                'cedula' => '1710034065',
                'telefono' => '0991234567',
                'email' => 'luis.torres@colegio.ec',
                'area_asignatura' => 'Matemática',
                'asesor_id' => $asesor->id,
                'fecha_cita' => now()->addDays(2)->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('instituciones.show', $institucion));

        $this->assertDatabaseHas('docentes', ['cedula' => '1710034065', 'institucion_id' => $institucion->id]);

        // Observación del jurado: al registrar el docente se genera su primera cita.
        $docente = Docente::firstWhere('cedula', '1710034065');
        $this->assertDatabaseHas('visitas', ['docente_id' => $docente->id, 'user_id' => $asesor->id, 'estado' => 'programada']);
    }

    public function test_no_permite_asignar_docente_a_institucion_inactiva(): void
    {
        $inactiva = $this->institucion(['activo' => false]);

        $this->actingAs($this->usuarioConRol('Administrador'))
            ->post(route('docentes.store'), [
                'institucion_id' => $inactiva->id,
                'nombres' => 'Luis',
                'apellidos' => 'Torres',
                'cedula' => '0926687856',
                'telefono' => '0991234567',
                'email' => 'luis@colegio.ec',
                'area_asignatura' => 'Matemática',
            ])
            ->assertSessionHasErrors('institucion_id');

        $this->assertSame(0, Docente::count());
    }

    public function test_listado_filtra_por_institucion(): void
    {
        $a = $this->institucion();
        $b = $this->institucion();
        $this->docente($a, ['nombres' => 'Visible']);
        $this->docente($b, ['nombres' => 'Oculto']);

        $this->actingAs($this->usuarioConRol('Administrador'))
            ->get(route('docentes.index', ['institucion_id' => $a->id]))
            ->assertOk()
            ->assertSee('Visible')
            ->assertDontSee('Oculto');
    }

    public function test_actualiza_docente(): void
    {
        $docente = $this->docente($this->institucion());

        $this->actingAs($this->usuarioConRol('Administrador'))
            ->put(route('docentes.update', $docente), [
                'institucion_id' => $docente->institucion_id,
                'nombres' => 'Ana María',
                'apellidos' => 'Pérez',
                'cedula' => '1714616123',
                'telefono' => '022501234',
                'email' => 'ana.perez@colegio.ec',
                'area_asignatura' => 'Comprensión Lectora',
            ])
            ->assertRedirect(route('docentes.index'));

        $this->assertSame('Comprensión Lectora', $docente->refresh()->area_asignatura);
    }
}
