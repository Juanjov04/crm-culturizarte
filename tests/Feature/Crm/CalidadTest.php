<?php

namespace Tests\Feature\Crm;

use App\Actions\AsignarStock;
use App\Models\InventarioAsesor;
use App\Models\User;
use App\Models\Visita;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Sprint 8 - Pruebas de caja negra de los requisitos no funcionales (ISO/IEC 25010).
 *
 * Cada prueba se identifica con el caso de prueba del informe (docs/informe-pruebas.md).
 * La concurrencia real (peticiones simultáneas sobre PostgreSQL) se verifica en el
 * pipeline con `php artisan crm:prueba-carga`.
 */
class CalidadTest extends CrmTestCase
{
    private function visita(int $institucionId, int $docenteId, array $extra = []): array
    {
        return $extra + [
            'uuid_offline' => (string) Str::uuid(),
            'institucion_id' => $institucionId,
            'docente_id' => $docenteId,
            'fecha_visita' => now()->toIso8601String(),
            'nivel_interes' => 'alto',
            'estado_adopcion' => 'interesado',
            'acuerdos' => 'Revisará los textos',
            'observaciones' => 'Docente receptivo',
        ];
    }

    // --- RNF-01: Rendimiento ---

    /** CP-RNF01-01: el 95 % de las peticiones GET y POST de la API responde en 2,5 s o menos. */
    public function test_rnf01_la_api_responde_en_menos_de_dos_segundos_y_medio(): void
    {
        $asesor = $this->usuarioConRol('Asesor');
        for ($i = 0; $i < 60; $i++) {
            $institucion = $this->institucion();
            $docente = $this->docente($institucion);
        }
        for ($i = 0; $i < 150; $i++) {
            Visita::create($this->visita($institucion->id, $docente->id, [
                'user_id' => $asesor->id, 'estado' => Visita::REALIZADA, 'origen' => 'movil',
                'creada_por' => $asesor->id, 'estado_sincronizacion' => 'sincronizado',
            ]));
        }
        Sanctum::actingAs($asesor);

        $tiempos = [];
        for ($i = 0; $i < 20; $i++) {
            foreach ([
                fn () => $this->getJson('/api/v1/instituciones'),
                fn () => $this->getJson("/api/v1/instituciones/{$institucion->id}/docentes"),
                fn () => $this->getJson('/api/v1/visitas'),
                fn () => $this->getJson('/api/v1/inventario'),
                fn () => $this->postJson('/api/v1/visitas', $this->visita($institucion->id, $docente->id)),
            ] as $peticion) {
                $inicio = hrtime(true);
                $respuesta = $peticion();
                $tiempos[] = (hrtime(true) - $inicio) / 1e6;
                $this->assertContains($respuesta->status(), [200, 201]);
            }
        }

        sort($tiempos);
        $p95 = $tiempos[(int) ceil(0.95 * count($tiempos)) - 1];
        $this->assertLessThanOrEqual(2500, $p95, "El percentil 95 fue de {$p95} ms");
    }

    // --- RNF-02: Fiabilidad (tolerancia a fallos y recuperabilidad) ---

    /** CP-RNF02-01: si una muestra falla, no queda la visita a medias ni se descuenta stock. */
    public function test_rnf02_un_error_a_mitad_de_la_visita_revierte_todo(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $conStock = $this->producto();
        $sinStock = $this->producto();
        app(AsignarStock::class)($this->usuarioConRol('Gerente'), $asesor, $conStock, 5);
        Sanctum::actingAs($asesor);

        $datos = $this->visita($institucion->id, $docente->id, ['muestras' => [
            ['producto_id' => $conStock->id, 'cantidad' => 2],
            ['producto_id' => $sinStock->id, 'cantidad' => 1],
        ]]);

        $this->postJson('/api/v1/visitas', $datos)->assertUnprocessable();

        $this->assertDatabaseMissing('visitas', ['uuid_offline' => $datos['uuid_offline']]);
        $this->assertSame(5, InventarioAsesor::where('user_id', $asesor->id)->where('producto_id', $conStock->id)->value('cantidad'));
    }

    /**
     * CP-RNF02-02: se corta la conexión a mitad de la sincronización (la app no recibe la
     * respuesta y reintenta todo el paquete): no se pierde ni se duplica ningún registro.
     */
    public function test_rnf02_reintentar_la_sincronizacion_tras_un_corte_no_pierde_ni_duplica(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $producto = $this->producto();
        app(AsignarStock::class)($this->usuarioConRol('Gerente'), $asesor, $producto, 3);
        Sanctum::actingAs($asesor);

        $paquete = [
            $this->visita($institucion->id, $docente->id, ['capturada_offline' => true, 'fecha_visita' => now()->subDay()->toIso8601String()]),
            $this->visita($institucion->id, $docente->id, ['capturada_offline' => true, 'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]]]),
            $this->visita($institucion->id, $docente->id, ['capturada_offline' => true]),
        ];

        // Primer envío: el servidor guarda las tres, pero la respuesta "se pierde".
        $this->postJson('/api/v1/sincronizacion', ['visitas' => $paquete])->assertOk();

        // La app no recibió la confirmación y reintenta el mismo paquete dos veces.
        foreach ([1, 2] as $intento) {
            $this->postJson('/api/v1/sincronizacion', ['visitas' => $paquete])
                ->assertOk()
                ->assertJsonPath('data.rechazadas', 0);
        }

        foreach ($paquete as $visita) {
            $this->assertSame(1, Visita::where('uuid_offline', $visita['uuid_offline'])->count());
        }
        $this->assertSame(2, InventarioAsesor::where('user_id', $asesor->id)->value('cantidad'));
    }

    /** CP-RNF02-03: una visita rechazada se informa con su uuid para que la app la conserve. */
    public function test_rnf02_la_respuesta_identifica_cada_visita_para_que_la_app_conserve_las_rechazadas(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        Sanctum::actingAs($this->usuarioConRol('Asesor'));

        $valida = $this->visita($institucion->id, $docente->id, ['capturada_offline' => true]);
        $invalida = $this->visita($institucion->id, $docente->id, ['capturada_offline' => true, 'nivel_interes' => null]);

        $this->postJson('/api/v1/sincronizacion', ['visitas' => [$valida, $invalida]])
            ->assertOk()
            ->assertJsonPath('data.sincronizadas', 1)
            ->assertJsonPath('data.rechazadas', 1)
            ->assertJsonPath('data.resultados.0.uuid_offline', $valida['uuid_offline'])
            ->assertJsonPath('data.resultados.1.uuid_offline', $invalida['uuid_offline'])
            ->assertJsonPath('data.resultados.1.estado', 'rechazado');
    }

    // --- RNF-04: Seguridad (confidencialidad y autenticidad) ---

    /** CP-RNF04-01: todos los endpoints de la API, salvo el login, exigen token de Sanctum. */
    public function test_rnf04_todos_los_endpoints_de_la_api_exigen_token(): void
    {
        $rutas = collect(Rutas::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/') && $r->getName() !== 'api.login');

        $this->assertNotEmpty($rutas);
        foreach ($rutas as $ruta) {
            $this->assertContains('auth:sanctum', $ruta->gatherMiddleware(), "La ruta {$ruta->uri()} no exige token");

            $uri = preg_replace('/\{[^}]+\}/', '1', $ruta->uri());
            $metodo = collect($ruta->methods())->first(fn ($m) => $m !== 'HEAD');
            $this->json($metodo, '/'.$uri)->assertUnauthorized();
        }
    }

    /** CP-RNF04-02: todas las páginas del portal, salvo las de acceso, exigen sesión iniciada. */
    public function test_rnf04_todas_las_paginas_del_portal_exigen_sesion(): void
    {
        // Las únicas públicas son las de acceso (middleware "guest": login y recuperar contraseña)
        // y la imagen de la portada de un libro, que la app muestra sin sesión.
        $rutas = collect(Rutas::getRoutes()->getRoutes())->filter(fn (Route $r) => ! str_starts_with($r->uri(), 'api/')
            && ! in_array('guest', $r->gatherMiddleware(), true)
            && ! in_array($r->uri(), ['/', 'up', 'sanctum/csrf-cookie', 'storage/{path}', 'portadas/{producto}'], true));

        $this->assertNotEmpty($rutas);

        foreach ($rutas as $ruta) {
            $this->assertContains('auth', $ruta->gatherMiddleware(), "La página {$ruta->uri()} no exige sesión");
        }
    }

    /** CP-RNF04-03: el token tiene un tiempo de expiración definido (8 horas). */
    public function test_rnf04_el_token_expira(): void
    {
        $asesor = $this->usuarioConRol('Asesor');
        $asesor->update(['password' => Hash::make('Secreta-123')]);

        $token = $this->postJson('/api/v1/auth/login', ['email' => $asesor->email, 'password' => 'Secreta-123'])
            ->assertOk()
            ->assertJsonPath('data.expira_en', fn ($fecha) => $fecha !== null)
            ->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(config('sanctum.expiration') + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    /** CP-RNF04-04: cerrar sesión en la app revoca el token. */
    public function test_rnf04_cerrar_sesion_revoca_el_token(): void
    {
        $asesor = $this->usuarioConRol('Asesor');
        $token = $asesor->createToken('app-movil')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(0, $asesor->tokens()->count());
    }

    /** CP-RNF04-05: con HTTPS exigido, la API rechaza HTTP y el portal redirige a HTTPS. */
    public function test_rnf04_en_produccion_todo_el_trafico_va_por_https(): void
    {
        config(['app.force_https' => true]);

        $this->getJson('http://localhost/api/v1/instituciones')
            ->assertForbidden()
            ->assertJsonPath('message', 'La API solo acepta conexiones HTTPS.');

        $this->get('http://localhost/login')->assertRedirect('https://localhost/login');

        $this->get('https://localhost/login')->assertOk();
    }

    /** CP-RNF04-06: las contraseñas se guardan cifradas y no viajan en las respuestas. */
    public function test_rnf04_las_contrasenas_no_se_guardan_ni_se_devuelven_en_claro(): void
    {
        $asesor = User::factory()->create(['password' => 'Secreta-123'])->assignRole('Asesor');

        $this->assertNotSame('Secreta-123', $asesor->getRawOriginal('password'));
        $this->assertTrue(Hash::check('Secreta-123', $asesor->getRawOriginal('password')));

        $respuesta = $this->postJson('/api/v1/auth/login', ['email' => $asesor->email, 'password' => 'Secreta-123']);
        $this->assertStringNotContainsString('password', $respuesta->getContent());
    }

    /** CP-RNF04-07: no hay registro público de cuentas y un usuario sin rol no entra al portal. */
    public function test_rnf04_sin_registro_publico_ni_acceso_sin_rol(): void
    {
        $this->get('/register')->assertNotFound();

        $sinRol = User::factory()->create();
        $this->post('/login', ['email' => $sinRol->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /** CP-RNF04-08: el inicio de sesión de la API limita los intentos (fuerza bruta). */
    public function test_rnf04_limita_intentos_de_inicio_de_sesion(): void
    {
        $asesor = $this->usuarioConRol('Asesor');

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $asesor->email, 'password' => 'incorrecta'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['email' => $asesor->email, 'password' => 'incorrecta'])->assertStatus(429);
    }

    // --- Concurrencia (verificación lógica; la real se mide con crm:prueba-carga) ---

    /** CP-CON-01: realizar dos veces la misma cita solo descuenta el stock una vez. */
    public function test_concurrencia_realizar_dos_veces_la_misma_cita_descuenta_una_vez(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $asesor = $this->usuarioConRol('Asesor');
        $producto = $this->producto();
        app(AsignarStock::class)($this->usuarioConRol('Gerente'), $asesor, $producto, 4);
        Sanctum::actingAs($asesor);

        $cita = $this->visita($institucion->id, $docente->id, ['estado' => 'programada', 'fecha_visita' => now()->addDay()->toIso8601String()]);
        $this->postJson('/api/v1/visitas', $cita)->assertCreated();

        $realizar = $this->visita($institucion->id, $docente->id, [
            'uuid_offline' => $cita['uuid_offline'],
            'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);
        $this->postJson('/api/v1/visitas', $realizar)->assertCreated();
        $this->postJson('/api/v1/visitas', $realizar)->assertOk()->assertJsonPath('message', 'La visita ya estaba registrada.');

        $this->assertSame(3, InventarioAsesor::where('user_id', $asesor->id)->value('cantidad'));
        $this->assertSame(1, Visita::where('uuid_offline', $cita['uuid_offline'])->count());
    }

    /** CP-CON-02: dos asesores con el mismo texto no comparten ni se descuentan stock entre sí. */
    public function test_concurrencia_el_stock_de_cada_asesor_es_independiente(): void
    {
        $institucion = $this->institucion();
        $docente = $this->docente($institucion);
        $producto = $this->producto();
        $admin = $this->usuarioConRol('Gerente');
        [$ana, $luis] = [$this->usuarioConRol('Asesor'), $this->usuarioConRol('Asesor')];
        app(AsignarStock::class)($admin, $ana, $producto, 1);
        app(AsignarStock::class)($admin, $luis, $producto, 1);

        foreach ([$ana, $luis] as $asesor) {
            Sanctum::actingAs($asesor);
            $this->postJson('/api/v1/visitas', $this->visita($institucion->id, $docente->id, [
                'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]],
            ]))->assertCreated();
        }

        Sanctum::actingAs($ana);
        $this->postJson('/api/v1/visitas', $this->visita($institucion->id, $docente->id, [
            'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]))->assertUnprocessable();

        $this->assertSame(0, InventarioAsesor::where('producto_id', $producto->id)->sum('cantidad'));
    }

    /** CP-CON-03: el comando de carga se niega a ejecutarse contra producción. */
    public function test_concurrencia_la_prueba_de_carga_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('crm:prueba-carga')->assertFailed();
    }

    public function test_sin_trusted_proxies_no_se_aceptan_cabeceras_de_proxy_falsas(): void
    {
        Rutas::get('/_prueba-ip', fn () => request()->ip().'|'.request()->getHost());

        $this->get('/_prueba-ip', ['X-Forwarded-For' => '8.8.8.8', 'X-Forwarded-Host' => 'sitio-falso.com'])
            ->assertOk()
            ->assertDontSee('8.8.8.8')
            ->assertDontSee('sitio-falso.com');
    }

    public function test_en_produccion_nunca_se_muestran_los_detalles_de_errores(): void
    {
        $config = fn (string $entorno, string $debug) => (function () use ($entorno, $debug) {
            putenv("APP_ENV={$entorno}");
            putenv("APP_DEBUG={$debug}");
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $entorno;
            $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = $debug;

            return (require base_path('config/app.php'))['debug'];
        })();

        $original = [env('APP_ENV'), env('APP_DEBUG') ? 'true' : 'false'];
        try {
            $this->assertFalse($config('production', 'true'));
            $this->assertTrue($config('local', 'true'));
        } finally {
            $config(...$original);
        }
    }
}
