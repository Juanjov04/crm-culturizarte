<?php

namespace Tests\Feature\Crm;

use App\Models\User;
use App\Models\Visita;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas reales del CRM: php artisan crm:usuario.
 */
class GestionarUsuariosTest extends CrmTestCase
{
    public function test_crea_una_cuenta_real_con_rol_y_contrasena_cifrada(): void
    {
        $this->artisan('crm:usuario crear')
            ->expectsQuestion('Correo', 'Maria.Lopez@Culturizarte.com')
            ->expectsQuestion('Nombre completo', 'María López')
            ->expectsChoice('Rol', 'Administrador', ['Gerente', 'Administrador', 'Asesor'])
            ->expectsQuestion('Contraseña', 'Clave2026')
            ->expectsQuestion('Repite la contraseña', 'Clave2026')
            ->assertSuccessful();

        $usuario = User::where('email', 'maria.lopez@culturizarte.com')->firstOrFail();
        $this->assertTrue($usuario->hasRole('Administrador'));
        $this->assertTrue(Hash::check('Clave2026', $usuario->password));
        $this->assertNotNull($usuario->email_verified_at);
    }

    public function test_rechaza_contrasenas_debiles_o_distintas(): void
    {
        $this->artisan('crm:usuario crear')
            ->expectsQuestion('Correo', 'asesor1@culturizarte.com')
            ->expectsQuestion('Nombre completo', 'Asesor Uno')
            ->expectsChoice('Rol', 'Asesor', ['Gerente', 'Administrador', 'Asesor'])
            ->expectsQuestion('Contraseña', 'password')
            ->expectsOutputToContain('al menos 8 caracteres, con letras y números')
            ->expectsQuestion('Contraseña', 'Clave2026')
            ->expectsQuestion('Repite la contraseña', 'Otra2026')
            ->expectsOutputToContain('no coinciden')
            ->expectsQuestion('Contraseña', 'Clave2026')
            ->expectsQuestion('Repite la contraseña', 'Clave2026')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('Clave2026', User::where('email', 'asesor1@culturizarte.com')->value('password')));
    }

    public function test_convierte_la_cuenta_de_demostracion_en_real_conservando_sus_visitas(): void
    {
        $demo = User::factory()->create(['email' => 'asesor@culturizarte.test'])->assignRole('Asesor');
        $institucion = $this->institucion();
        Visita::create([
            'user_id' => $demo->id, 'institucion_id' => $institucion->id, 'docente_id' => $this->docente($institucion)->id,
            'estado' => Visita::REALIZADA, 'fecha_visita' => now(), 'origen' => 'movil',
            'creada_por' => $demo->id, 'estado_sincronizacion' => 'sincronizado',
        ]);
        $demo->createToken('app-movil');

        $this->artisan('crm:usuario clave asesor@culturizarte.test')
            ->expectsQuestion('Contraseña', 'Nueva2026')
            ->expectsQuestion('Repite la contraseña', 'Nueva2026')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('Nueva2026', $demo->fresh()->password));
        $this->assertSame(0, $demo->tokens()->count(), 'Debe cerrar las sesiones de la app');
        $this->assertSame(1, Visita::where('user_id', $demo->id)->count());
    }

    public function test_no_elimina_cuentas_con_visitas_pero_si_las_vacias(): void
    {
        $conVisitas = User::factory()->create(['email' => 'asesor@culturizarte.test'])->assignRole('Asesor');
        $institucion = $this->institucion();
        Visita::create([
            'user_id' => $conVisitas->id, 'institucion_id' => $institucion->id, 'docente_id' => $this->docente($institucion)->id,
            'estado' => Visita::REALIZADA, 'fecha_visita' => now(), 'origen' => 'movil',
            'creada_por' => $conVisitas->id, 'estado_sincronizacion' => 'sincronizado',
        ]);
        User::factory()->create(['email' => 'gerente@culturizarte.test'])->assignRole('Administrador');

        $this->artisan('crm:usuario eliminar asesor@culturizarte.test')->assertFailed();
        $this->assertDatabaseHas('users', ['email' => 'asesor@culturizarte.test']);

        $this->artisan('crm:usuario eliminar gerente@culturizarte.test')
            ->expectsConfirmation('¿Borrar la cuenta gerente@culturizarte.test? No se puede deshacer.', 'yes')
            ->assertSuccessful();
        $this->assertDatabaseMissing('users', ['email' => 'gerente@culturizarte.test']);
    }

    public function test_cambia_el_correo_de_acceso(): void
    {
        $admin = User::factory()->create(['email' => 'admin@culturizarte.test'])->assignRole('Gerente');
        User::factory()->create(['email' => 'ocupado@correo.com']);

        $this->artisan('crm:usuario correo admin@culturizarte.test ocupado@correo.com')->assertFailed();
        $this->artisan('crm:usuario correo admin@culturizarte.test no-es-correo')->assertFailed();

        $this->artisan('crm:usuario correo admin@culturizarte.test Nuevo.Admin@Correo.com')->assertSuccessful();

        $this->assertSame('nuevo.admin@correo.com', $admin->fresh()->email);
        $this->assertTrue($admin->fresh()->hasRole('Gerente'));
    }

    public function test_lista_las_cuentas_y_marca_las_de_demostracion(): void
    {
        User::factory()->create(['email' => 'admin@culturizarte.test'])->assignRole('Gerente');

        $this->artisan('crm:usuario')
            ->expectsOutputToContain('demostración')
            ->assertSuccessful();
    }
}
