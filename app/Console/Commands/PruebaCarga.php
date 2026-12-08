<?php

namespace App\Console\Commands;

use App\Models\Docente;
use App\Models\Institucion;
use App\Models\InventarioAsesor;
use App\Models\MuestraEntregada;
use App\Models\Producto;
use App\Models\User;
use App\Models\Visita;
use GuzzleHttp\TransferStats;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Sprint 8 - Pruebas de rendimiento (RNF-01) y de concurrencia contra un servidor en marcha.
 *
 * Lanza peticiones HTTP simultáneas a la API, como lo harían varios teléfonos a la vez,
 * y comprueba que:
 *  - el 95 % de las peticiones GET/POST responde en 2,5 s o menos (RNF-01);
 *  - varias entregas simultáneas de muestras nunca dejan el stock en negativo;
 *  - varios envíos simultáneos de la misma visita (mismo uuid_offline) solo la guardan una vez;
 *  - varios envíos simultáneos que realizan la misma cita solo descuentan el stock una vez.
 *
 * Crea sus propios datos de prueba y los borra al terminar. No se ejecuta contra la
 * base de producción (Supabase) salvo con --forzar.
 */
class PruebaCarga extends Command
{
    protected $signature = 'crm:prueba-carga
        {--url=http://127.0.0.1:8000 : Dirección del servidor que se va a probar}
        {--peticiones=200 : Peticiones de la prueba de rendimiento}
        {--concurrencia=10 : Peticiones simultáneas}
        {--limite=2500 : Tiempo máximo del percentil 95, en milisegundos (RNF-01)}
        {--forzar : Permite ejecutarlo contra la base de producción}';

    protected $description = 'Prueba de rendimiento (RNF-01) y de concurrencia de la API';

    private string $base;

    private string $token;

    private User $asesor;

    private Institucion $institucion;

    private Docente $docente;

    private string $sufijo;

    /** @var list<array{0: string, 1: bool, 2: string}> */
    private array $resultados = [];

    public function handle(): int
    {
        $host = (string) config('database.connections.'.config('database.default').'.host').' '.(string) config('database.connections.'.config('database.default').'.url');
        if (! $this->option('forzar') && (app()->isProduction() || str_contains($host, 'supabase'))) {
            $this->error('La prueba crea y borra datos: no se ejecuta contra producción. Usa --forzar si estás seguro.');

            return self::FAILURE;
        }

        $this->base = rtrim((string) $this->option('url'), '/').'/api/v1';

        try {
            $this->prepararDatos();
            $this->pruebaRendimiento();
            $this->pruebaStockConcurrente();
            $this->pruebaMismaVisitaConcurrente();
            $this->pruebaMismaCitaConcurrente();
        } finally {
            $this->limpiar();
        }

        $this->newLine();
        $this->table(['Prueba', 'Resultado', 'Detalle'], array_map(
            fn (array $r) => [$r[0], $r[1] ? 'APROBADA' : 'FALLIDA', $r[2]],
            $this->resultados
        ));

        // En GitHub Actions, el resultado queda en el resumen de la ejecución.
        if ($resumen = getenv('GITHUB_STEP_SUMMARY')) {
            $md = "### Pruebas de rendimiento y concurrencia (Sprint 8)\n\n| Prueba | Resultado | Detalle |\n|---|---|---|\n";
            foreach ($this->resultados as [$prueba, $ok, $detalle]) {
                $md .= "| {$prueba} | ".($ok ? 'APROBADA' : 'FALLIDA')." | {$detalle} |\n";
            }
            file_put_contents($resumen, $md, FILE_APPEND);
        }

        // Anotaciones de GitHub Actions: se ven en la página pública de la ejecución.
        if (getenv('GITHUB_ACTIONS') === 'true') {
            foreach ($this->resultados as [$prueba, $ok, $detalle]) {
                $this->line(($ok ? '::notice' : '::error')." title={$prueba}::{$detalle}");
            }
        }

        $fallidas = count(array_filter($this->resultados, fn (array $r) => ! $r[1]));

        return $fallidas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function prepararDatos(): void
    {
        $this->info('Preparando datos de prueba...');
        $sufijo = $this->sufijo = Str::lower(Str::random(6));

        Role::findOrCreate('Asesor', 'web');
        $this->asesor = User::create([
            'name' => 'Asesor de carga '.$sufijo,
            'email' => "carga-{$sufijo}@prueba.local",
            'password' => Str::password(20),
        ])->assignRole('Asesor');
        $this->token = $this->asesor->createToken('prueba-carga')->plainTextToken;

        // Un directorio de tamaño realista para medir las lecturas.
        for ($i = 1; $i <= 40; $i++) {
            $institucion = Institucion::create([
                'codigo_amie' => 'PC'.$sufijo.$i,
                'nombre' => "Colegio de carga {$sufijo} {$i}",
                'tipo' => 'Particular',
                'provincia' => 'Pichincha',
                'ciudad' => 'Quito',
                'direccion' => 'Dirección de prueba',
                'activo' => true,
            ]);
            for ($d = 1; $d <= 3; $d++) {
                $docente = Docente::create([
                    'institucion_id' => $institucion->id,
                    'nombres' => "Docente {$d}",
                    'apellidos' => "Carga {$sufijo}",
                    'area_asignatura' => 'Lengua y Literatura',
                ]);
            }
        }

        $this->institucion = $institucion;
        $this->docente = $docente;
    }

    private function cabeceras(): array
    {
        return ['Authorization' => "Bearer {$this->token}", 'Accept' => 'application/json'];
    }

    private function visita(array $extra = []): array
    {
        return $extra + [
            'uuid_offline' => (string) Str::uuid(),
            'institucion_id' => $this->institucion->id,
            'docente_id' => $this->docente->id,
            'estado' => 'realizada',
            'nivel_interes' => 'alto',
            'estado_adopcion' => 'interesado',
            'acuerdos' => 'Prueba de carga',
            'observaciones' => 'Prueba de carga',
        ];
    }

    private function producto(int $stockAsesor): Producto
    {
        $producto = Producto::create([
            'codigo_isbn' => 'PC-'.Str::lower(Str::random(10)),
            'titulo' => 'Texto de prueba de carga',
            'serie' => 'Prueba',
            'area' => 'Lengua y Literatura',
            'nivel_educativo' => '1.º EGB',
            'stock_actual' => 0,
            'activo' => true,
        ]);
        InventarioAsesor::create(['user_id' => $this->asesor->id, 'producto_id' => $producto->id, 'cantidad' => $stockAsesor]);

        return $producto;
    }

    private function stock(Producto $producto): int
    {
        return (int) InventarioAsesor::where('user_id', $this->asesor->id)->where('producto_id', $producto->id)->value('cantidad');
    }

    /**
     * Envía peticiones en tandas simultáneas.
     *
     * @param  list<array{0: string, 1: string, 2?: array}>  $peticiones  [método, ruta, datos]
     * @return list<array{respuesta: Response|\Throwable, ms: float}>
     */
    private function enviar(array $peticiones): array
    {
        $salida = [];
        foreach (array_chunk($peticiones, max(1, (int) $this->option('concurrencia'))) as $tanda) {
            $tiempos = [];
            $respuestas = Http::pool(function (Pool $pool) use ($tanda, &$tiempos) {
                foreach ($tanda as $i => $p) {
                    $pedido = $pool->as((string) $i)
                        ->withHeaders($this->cabeceras())
                        ->timeout(30)
                        ->withOptions(['on_stats' => function (TransferStats $s) use ($i, &$tiempos) {
                            $tiempos[$i] = $s->getTransferTime() * 1000;
                        }]);
                    $p[0] === 'GET'
                        ? $pedido->get($this->base.$p[1])
                        : $pedido->post($this->base.$p[1], $p[2] ?? []);
                }
            });
            foreach ($tanda as $i => $p) {
                $salida[] = ['respuesta' => $respuestas[(string) $i], 'ms' => $tiempos[$i] ?? INF];
            }
        }

        return $salida;
    }

    private function estado(Response|\Throwable $r): int
    {
        return $r instanceof Response ? $r->status() : 0;
    }

    /** RNF-01: percentil 95 de los tiempos de respuesta de GET y POST. */
    private function pruebaRendimiento(): void
    {
        $total = max(20, (int) $this->option('peticiones'));
        $this->info("RNF-01: {$total} peticiones, ".$this->option('concurrencia').' simultáneas...');

        $rutas = [
            fn () => ['GET', '/instituciones'],
            fn () => ['GET', "/instituciones/{$this->institucion->id}/docentes"],
            fn () => ['GET', '/visitas'],
            fn () => ['GET', '/inventario'],
            fn () => ['POST', '/visitas', $this->visita()],
        ];
        $peticiones = [];
        for ($i = 0; $i < $total; $i++) {
            $peticiones[] = $rutas[$i % count($rutas)]();
        }

        $res = $this->enviar($peticiones);
        $tiempos = array_column($res, 'ms');
        sort($tiempos);
        $p95 = $tiempos[(int) ceil(0.95 * count($tiempos)) - 1];
        $media = array_sum($tiempos) / count($tiempos);
        $errores = count(array_filter($res, fn ($r) => ! in_array($this->estado($r['respuesta']), [200, 201], true)));
        $limite = (float) $this->option('limite');

        $this->resultados[] = [
            'RNF-01 Tiempo de respuesta (p95)',
            $p95 <= $limite && $errores === 0,
            sprintf('p95 %.0f ms, media %.0f ms, máx %.0f ms (límite %.0f ms); %d errores de %d', $p95, $media, end($tiempos), $limite, $errores, $total),
        ];
    }

    /** 20 entregas simultáneas con solo 5 unidades: nunca se entrega más de lo que hay. */
    private function pruebaStockConcurrente(): void
    {
        $this->info('Concurrencia: entregas simultáneas del mismo stock...');
        $producto = $this->producto(5);
        $peticiones = array_map(
            fn () => ['POST', '/visitas', $this->visita(['muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]]])],
            range(1, 20)
        );

        $estados = array_map(fn ($r) => $this->estado($r['respuesta']), $this->enviar($peticiones));
        $aceptadas = count(array_filter($estados, fn ($e) => $e === 201));
        $rechazadas = count(array_filter($estados, fn ($e) => $e === 422));
        $entregadas = (int) MuestraEntregada::where('producto_id', $producto->id)->sum('cantidad');
        $stock = $this->stock($producto);

        $this->resultados[] = [
            'Concurrencia: stock de muestras',
            $aceptadas === 5 && $rechazadas === 15 && $entregadas === 5 && $stock === 0,
            "20 entregas a la vez con stock 5: {$aceptadas} aceptadas, {$rechazadas} rechazadas, {$entregadas} entregadas, stock final {$stock}",
        ];
    }

    /** 10 envíos simultáneos de la misma visita (doble toque o reintento): se guarda una sola. */
    private function pruebaMismaVisitaConcurrente(): void
    {
        $this->info('Concurrencia: la misma visita enviada varias veces a la vez...');
        $datos = $this->visita();
        $estados = array_map(
            fn ($r) => $this->estado($r['respuesta']),
            $this->enviar(array_fill(0, 10, ['POST', '/visitas', $datos]))
        );
        $guardadas = Visita::where('uuid_offline', $datos['uuid_offline'])->count();
        $errores = count(array_filter($estados, fn ($e) => ! in_array($e, [200, 201], true)));

        $this->resultados[] = [
            'Concurrencia: visita duplicada',
            $guardadas === 1 && $errores === 0,
            "10 envíos simultáneos del mismo uuid: {$guardadas} visita guardada, {$errores} errores",
        ];
    }

    /** 10 envíos simultáneos que realizan la misma cita con una muestra: se descuenta una vez. */
    private function pruebaMismaCitaConcurrente(): void
    {
        $this->info('Concurrencia: la misma cita realizada varias veces a la vez...');
        $producto = $this->producto(10);
        $cita = Visita::create([
            'uuid_offline' => (string) Str::uuid(),
            'user_id' => $this->asesor->id,
            'institucion_id' => $this->institucion->id,
            'docente_id' => $this->docente->id,
            'estado' => Visita::PROGRAMADA,
            'fecha_visita' => now()->addHour(),
            'fecha_programada' => now()->addHour(),
            'origen' => 'web',
            'creada_por' => $this->asesor->id,
            'estado_sincronizacion' => 'sincronizado',
        ]);

        $datos = $this->visita([
            'uuid_offline' => $cita->uuid_offline,
            'muestras' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);
        $estados = array_map(
            fn ($r) => $this->estado($r['respuesta']),
            $this->enviar(array_fill(0, 10, ['POST', '/visitas', $datos]))
        );
        $stock = $this->stock($producto);
        $errores = count(array_filter($estados, fn ($e) => ! in_array($e, [200, 201], true)));
        $realizada = $cita->fresh()->estado === Visita::REALIZADA;

        $this->resultados[] = [
            'Concurrencia: cita realizada a la vez',
            $realizada && $stock === 9 && $errores === 0,
            '10 envíos simultáneos: cita '.($realizada ? 'realizada' : 'sin realizar').", stock {$stock} de 10 (debe ser 9), {$errores} errores",
        ];
    }

    private function limpiar(): void
    {
        if (! isset($this->asesor)) {
            return;
        }

        $visitas = Visita::where('user_id', $this->asesor->id)->pluck('id');
        MuestraEntregada::whereIn('visita_id', $visitas)->delete();
        Visita::whereIn('id', $visitas)->delete();
        $productos = InventarioAsesor::where('user_id', $this->asesor->id)->pluck('producto_id');
        InventarioAsesor::where('user_id', $this->asesor->id)->delete();
        Producto::whereIn('id', $productos)->delete();
        $instituciones = Institucion::where('codigo_amie', 'like', 'PC'.$this->sufijo.'%')->pluck('id');
        Docente::whereIn('institucion_id', $instituciones)->delete();
        Institucion::whereIn('id', $instituciones)->delete();
        $this->asesor->tokens()->delete();
        $this->asesor->syncRoles([]);
        $this->asesor->delete();

        $this->info('Datos de prueba eliminados.');
    }
}
