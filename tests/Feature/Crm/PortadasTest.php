<?php

namespace Tests\Feature\Crm;

use App\Models\Producto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * Fotos de las portadas de los libros: galería del portal e inventario de la app.
 */
class PortadasTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function datosProducto(array $extra = []): array
    {
        return $extra + [
            'codigo_isbn' => '978-PORTADA-1',
            'titulo' => 'ECA 3.º EGB',
            'serie' => 'ECA',
            'area' => 'Educación Cultural y Artística',
            'nivel_educativo' => '3.º EGB',
            'stock_actual' => 10,
            'activo' => '1',
        ];
    }

    public function test_el_administrador_sube_la_foto_y_se_reduce_a_800_px(): void
    {
        $this->actingAs($this->usuarioConRol('Administrador'))
            ->post(route('productos.store'), $this->datosProducto([
                'portada' => UploadedFile::fake()->image('portada.png', 1200, 1600),
            ]))
            ->assertRedirect(route('productos.index'))
            ->assertSessionHasNoErrors();

        $producto = Producto::where('codigo_isbn', '978-PORTADA-1')->firstOrFail();
        $this->assertNotNull($producto->portada);
        Storage::disk('local')->assertExists($producto->portada);

        [$ancho, $alto] = getimagesizefromstring(Storage::disk('local')->get($producto->portada));
        $this->assertSame([600, 800], [$ancho, $alto]);

        // La imagen se sirve sin sesión (la app la muestra directamente).
        auth()->logout();
        $this->get($producto->portada_url)->assertOk();
    }

    public function test_cambiar_y_quitar_la_foto_borra_la_anterior(): void
    {
        $admin = $this->usuarioConRol('Administrador');
        $producto = $this->producto();

        $this->actingAs($admin)->put(route('productos.update', $producto), $this->datosProducto([
            'codigo_isbn' => $producto->codigo_isbn,
            'portada' => UploadedFile::fake()->image('a.jpg', 300, 400),
        ]))->assertSessionHasNoErrors();
        $primera = $producto->fresh()->portada;

        $this->put(route('productos.update', $producto), $this->datosProducto([
            'codigo_isbn' => $producto->codigo_isbn,
            'portada' => UploadedFile::fake()->image('b.jpg', 300, 400),
        ]));
        $segunda = $producto->fresh()->portada;
        $this->assertNotSame($primera, $segunda);
        Storage::disk('local')->assertMissing($primera);

        // Editar sin enviar foto conserva la actual.
        $this->put(route('productos.update', $producto), $this->datosProducto(['codigo_isbn' => $producto->codigo_isbn]));
        $this->assertSame($segunda, $producto->fresh()->portada);

        $this->put(route('productos.update', $producto), $this->datosProducto([
            'codigo_isbn' => $producto->codigo_isbn, 'quitar_portada' => '1',
        ]));
        $this->assertNull($producto->fresh()->portada);
        Storage::disk('local')->assertMissing($segunda);
        $this->get(route('productos.portada', $producto))->assertNotFound();
    }

    public function test_solo_acepta_imagenes(): void
    {
        $this->actingAs($this->usuarioConRol('Administrador'))
            ->post(route('productos.store'), $this->datosProducto([
                'portada' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('portada');
    }

    public function test_todos_los_perfiles_ven_la_galeria_pero_solo_el_administrador_cambia_fotos(): void
    {
        $this->producto(['titulo' => 'Lecturas Mágicas 2']);

        foreach (['Administrador', 'Gerente', 'Asesor'] as $rol) {
            $respuesta = $this->actingAs($this->usuarioConRol($rol))->get(route('productos.galeria'))
                ->assertOk()
                ->assertSee('Lecturas Mágicas 2');

            $rol === 'Administrador'
                ? $respuesta->assertSee('Agregar foto')
                : $respuesta->assertDontSee('Agregar foto');
        }

        $this->actingAs($this->usuarioConRol('Asesor'))
            ->put(route('productos.update', Producto::first()), $this->datosProducto())
            ->assertForbidden();
    }

    public function test_al_pulsar_la_miniatura_se_ve_la_portada_en_grande(): void
    {
        $producto = $this->producto(['titulo' => 'Libro con foto', 'portada' => 'portadas/x.jpg']);
        $this->actingAs($this->usuarioConRol('Administrador'));

        foreach ([route('productos.index'), route('productos.galeria')] as $pagina) {
            $this->get($pagina)->assertOk()
                ->assertSee("\$dispatch('ver-portada'", false)
                ->assertSee($producto->portada_url, false)
                ->assertSee('@ver-portada.window', false);
        }
    }

    public function test_la_app_recibe_la_direccion_de_la_portada(): void
    {
        $conFoto = $this->producto(['portada' => 'portadas/prueba.jpg']);
        $this->producto();
        Storage::disk('local')->put('portadas/prueba.jpg', 'x');
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $productos = collect($this->getJson('/api/v1/inventario')->assertOk()->json('data'))->keyBy('id');

        $this->assertStringContainsString("/portadas/{$conFoto->id}", $productos[$conFoto->id]['portada_url']);
        $this->assertNull($productos->firstWhere('id', '!=', $conFoto->id)['portada_url']);
    }
}
