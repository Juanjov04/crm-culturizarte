<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertDontSee('Delete Account');
    }

    public function test_el_usuario_cambia_su_nombre_pero_no_su_correo(): void
    {
        $user = User::factory()->create(['email' => 'original@culturizarte.test']);

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Nombre Nuevo', 'email' => 'otro@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('Nombre Nuevo', $user->name);
        // Seguridad: el correo de acceso solo lo cambia el gerente desde Usuarios.
        $this->assertSame('original@culturizarte.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_el_usuario_no_puede_borrar_su_propia_cuenta(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete('/profile', ['password' => 'password'])
            ->assertStatus(405);

        $this->assertNotNull($user->fresh());
    }
}
