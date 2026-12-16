<?php

namespace Tests\Feature\Crm;

use App\Models\User;
use App\Models\Visita;
use Illuminate\Support\Facades\Hash;

/**
 * El gerente gestiona las cuentas del CRM desde el portal.
 */
class UsuarioWebTest extends CrmTestCase
{
    public function test_solo_el_gerente_gestiona_usuarios(): void
    {
        $this->actingAs($this->usuarioConRol('Gerente'))->get(route('usuarios.index'))
            ->assertOk()
            ->assertSee('Nueva cuenta');

        foreach (['Administrador', 'Asesor'] as $rol) {
            $this->actingAs($this->usuarioConRol($rol))->get(route('usuarios.index'))->assertForbidden();
        }
    }

    public function test_el_gerente_crea_una_cuenta_que_puede_ingresar(): void
    {
        $this->actingAs($this->usuarioConRol('Gerente'))
            ->post(route('usuarios.store'), [
                'name' => 'Pedro Asesor',
                'email' => 'Pedro.Asesor@Culturizarte.com',
                'rol' => 'Asesor',
                'password' => 'Campo2026',
                'password_confirmation' => 'Campo2026',
            ])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHasNoErrors();

        $nuevo = User::where('email', 'pedro.asesor@culturizarte.com')->firstOrFail();
        $this->assertTrue($nuevo->hasRole('Asesor'));
        $this->assertTrue(Hash::check('Campo2026', $nuevo->password));

        // La cuenta nueva entra al portal y a la app.
        auth()->logout();
        $this->post('/login', ['email' => 'pedro.asesor@culturizarte.com', 'password' => 'Campo2026'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->postJson('/api/v1/auth/login', ['email' => 'pedro.asesor@culturizarte.com', 'password' => 'Campo2026'])->assertOk();
    }

    public function test_valida_correo_unico_y_contrasena_segura_y_confirmada(): void
    {
        $admin = $this->usuarioConRol('Gerente');
        User::factory()->create(['email' => 'ocupado@culturizarte.com']);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'X', 'email' => 'ocupado@culturizarte.com', 'rol' => 'Asesor',
            'password' => 'corta', 'password_confirmation' => 'otra',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'X', 'email' => 'x@culturizarte.com', 'rol' => 'Jefe',
            'password' => 'Campo2026', 'password_confirmation' => 'Campo2026',
        ])->assertSessionHasErrors('rol');
    }

    public function test_edita_correo_y_contrasena_y_cierra_sesiones_de_la_app(): void
    {
        $asesor = $this->usuarioConRol('Asesor');
        $asesor->createToken('app-movil');
        $claveAnterior = $asesor->password;

        // Sin contraseña nueva, se conserva la actual.
        $this->actingAs($this->usuarioConRol('Gerente'))
            ->put(route('usuarios.update', $asesor), ['name' => 'Asesor Norte', 'email' => $asesor->email, 'rol' => 'Asesor'])
            ->assertSessionHasNoErrors();
        $this->assertSame($claveAnterior, $asesor->fresh()->password);
        $this->assertSame(1, $asesor->tokens()->count());

        $this->put(route('usuarios.update', $asesor), [
            'name' => 'Asesor Norte', 'email' => 'norte@culturizarte.com', 'rol' => 'Administrador',
            'password' => 'Nueva2026', 'password_confirmation' => 'Nueva2026',
        ])->assertRedirect(route('usuarios.index'));

        $asesor->refresh();
        $this->assertSame('norte@culturizarte.com', $asesor->email);
        $this->assertTrue(Hash::check('Nueva2026', $asesor->password));
        $this->assertTrue($asesor->hasRole('Administrador') && ! $asesor->hasRole('Asesor'));
        $this->assertSame(0, $asesor->tokens()->count());
    }

    public function test_cambiar_solo_el_rol_cierra_las_sesiones_de_la_app(): void
    {
        $asesor = $this->usuarioConRol('Asesor');
        $asesor->createToken('app-movil');

        $this->actingAs($this->usuarioConRol('Gerente'))
            ->put(route('usuarios.update', $asesor), ['name' => $asesor->name, 'email' => $asesor->email, 'rol' => 'Administrador'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $asesor->tokens()->count());
    }

    public function test_el_gerente_no_se_quita_el_rol_ni_se_elimina(): void
    {
        $admin = $this->usuarioConRol('Gerente');

        $this->actingAs($admin)
            ->put(route('usuarios.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'rol' => 'Asesor'])
            ->assertSessionHasErrors('rol');
        $this->assertTrue($admin->fresh()->hasRole('Gerente'));

        $this->delete(route('usuarios.destroy', $admin))->assertSessionHas('warning');
        $this->assertModelExists($admin);
    }

    public function test_elimina_cuentas_sin_historial_pero_no_las_que_tienen_visitas(): void
    {
        $admin = $this->usuarioConRol('Gerente');
        $sinHistorial = $this->usuarioConRol('Administrador');
        $conVisitas = $this->usuarioConRol('Asesor');
        $institucion = $this->institucion();
        Visita::create([
            'user_id' => $conVisitas->id, 'institucion_id' => $institucion->id, 'docente_id' => $this->docente($institucion)->id,
            'estado' => Visita::REALIZADA, 'fecha_visita' => now(), 'origen' => 'movil',
            'creada_por' => $conVisitas->id, 'estado_sincronizacion' => 'sincronizado',
        ]);

        $this->actingAs($admin)->delete(route('usuarios.destroy', $conVisitas))->assertSessionHas('warning');
        $this->assertModelExists($conVisitas);

        $this->actingAs($admin)->delete(route('usuarios.destroy', $sinHistorial))->assertRedirect(route('usuarios.index'));
        $this->assertModelMissing($sinHistorial);
    }
}
