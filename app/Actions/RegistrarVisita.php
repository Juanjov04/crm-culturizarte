<?php

namespace App\Actions;

use App\Models\Docente;
use App\Models\InventarioAsesor;
use App\Models\Producto;
use App\Models\User;
use App\Models\Visita;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestiona el ciclo de una visita comercial (RF-01, RF-03), separando la cita
 * de la visita realizada (observación del jurado, TITA2):
 *
 *  - estado "programada": agenda una cita con un docente (fecha futura).
 *  - estado "realizada": registra lo que ocurrió en la visita. Si el uuid_offline
 *    es el de una cita del asesor, esa cita pasa a realizada; si no, se registra
 *    una visita sin cita previa.
 *  - estado "cancelada": cancela una cita pendiente indicando el motivo.
 *
 * Reenviar el mismo paquete (reintento de la sincronización offline) no duplica
 * visitas ni vuelve a descontar stock.
 */
class RegistrarVisita
{
    /**
     * @return array{0: Visita, 1: bool} La visita y si hubo cambios ahora.
     */
    public function __invoke(User $asesor, array $datos, string $origen, ?User $creadaPor = null): array
    {
        $estado = $datos['estado'] ?? Visita::REALIZADA;
        $uuid = $datos['uuid_offline'] ?? (string) Str::uuid();

        $existente = Visita::where('uuid_offline', $uuid)->first();
        if ($existente) {
            return $this->actualizarExistente($asesor, $existente, $datos, $estado);
        }

        if ($estado === Visita::CANCELADA) {
            throw ValidationException::withMessages(['uuid_offline' => 'La cita que se quiere cancelar no existe.']);
        }

        try {
            $visita = DB::transaction(function () use ($asesor, $datos, $origen, $uuid, $estado, $creadaPor) {
                $fecha = $this->fecha($datos);

                $visita = Visita::create([
                    'uuid_offline' => $uuid,
                    'user_id' => $asesor->id,
                    'institucion_id' => $datos['institucion_id'],
                    'docente_id' => $datos['docente_id'],
                    'estado' => $estado,
                    'fecha_visita' => $fecha,
                    'fecha_programada' => $estado === Visita::PROGRAMADA ? $fecha : null,
                    'origen' => $origen,
                    'creada_por' => ($creadaPor ?? $asesor)->id,
                    'estado_sincronizacion' => 'sincronizado',
                    // Sprint 6: registrada sin conexión y enviada después por la app.
                    'capturada_offline' => filter_var($datos['capturada_offline'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'sincronizada_en' => now(),
                ]);

                if ($estado === Visita::REALIZADA) {
                    $this->guardarResultado($asesor, $visita, $datos);
                }

                return $visita;
            });
        } catch (UniqueConstraintViolationException) {
            // Concurrencia (Sprint 8): otro envío con el mismo uuid_offline se guardó
            // primero (doble toque o reintento simultáneo); se trata como un reenvío.
            $existente = Visita::where('uuid_offline', $uuid)->firstOrFail();

            return $this->actualizarExistente($asesor, $existente, $datos, $estado);
        }

        return [$visita, true];
    }

    /**
     * La visita ya existe: una cita pendiente pasa a realizada o cancelada y
     * cualquier otro caso es un reenvío. La fila se bloquea para que dos envíos
     * simultáneos no realicen la misma cita dos veces ni descuenten stock dos veces.
     *
     * @return array{0: Visita, 1: bool}
     */
    private function actualizarExistente(User $asesor, Visita $existente, array $datos, string $estado): array
    {
        abort_unless($existente->user_id === $asesor->id, 409, 'El identificador de la visita ya está en uso.');

        return DB::transaction(function () use ($asesor, $existente, $datos, $estado) {
            $cita = Visita::whereKey($existente->id)->lockForUpdate()->firstOrFail();

            if (! $cita->esProgramada() || $estado === Visita::PROGRAMADA) {
                return [$cita, false];
            }

            return [$estado === Visita::CANCELADA
                ? $this->cancelar($cita, $datos)
                : $this->realizar($asesor, $cita, $datos), true];
        });
    }

    /** Registra lo ocurrido en una cita que estaba programada. */
    private function realizar(User $asesor, Visita $cita, array $datos): Visita
    {
        $cita->fill([
            'estado' => Visita::REALIZADA,
            'fecha_visita' => $this->fecha($datos),
            'capturada_offline' => filter_var($datos['capturada_offline'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'sincronizada_en' => now(),
        ]);
        $this->guardarResultado($asesor, $cita, $datos);

        return $cita;
    }

    private function cancelar(Visita $cita, array $datos): Visita
    {
        $cita->update([
            'estado' => Visita::CANCELADA,
            'motivo_cancelacion' => $datos['motivo_cancelacion'],
            'sincronizada_en' => now(),
        ]);

        return $cita;
    }

    private function guardarResultado(User $asesor, Visita $visita, array $datos): void
    {
        $visita->fill([
            'nivel_interes' => $datos['nivel_interes'],
            'estado_adopcion' => $datos['estado_adopcion'],
            'acuerdos' => $datos['acuerdos'] ?? null,
            'observaciones' => $datos['observaciones'] ?? null,
            'latitud' => $datos['latitud'] ?? null,
            'longitud' => $datos['longitud'] ?? null,
            'realizada_en' => now(),
        ])->save();

        $this->registrarMuestras($asesor, $visita, $datos['muestras'] ?? []);
    }

    /** Fecha enviada (en la zona horaria de la aplicación) o la hora actual. */
    private function fecha(array $datos): Carbon
    {
        return isset($datos['fecha_visita'])
            ? Carbon::parse($datos['fecha_visita'])->setTimezone(config('app.timezone'))
            : now();
    }

    /**
     * RF-03: valida la compatibilidad con el área del docente y el stock del
     * asesor (todas las muestras son físicas), registra la entrega y descuenta el stock.
     */
    private function registrarMuestras(User $asesor, Visita $visita, array $muestras): void
    {
        if ($muestras === []) {
            return;
        }

        $docente = Docente::findOrFail($visita->docente_id);
        $productos = Producto::whereIn('id', array_column($muestras, 'producto_id'))->get()->keyBy('id');
        $errores = [];

        foreach (array_values($muestras) as $i => $muestra) {
            $producto = $productos[$muestra['producto_id']];
            $cantidad = (int) $muestra['cantidad'];

            if (! $producto->esCompatibleCon($docente)) {
                $errores["muestras.{$i}.producto_id"] = "«{$producto->nombre_completo}» es del área {$producto->area} y no corresponde al área del contacto ({$docente->area_asignatura}).";

                continue;
            }

            $inventario = InventarioAsesor::where('user_id', $asesor->id)
                ->where('producto_id', $producto->id)
                ->lockForUpdate()
                ->first();
            $disponible = $inventario?->cantidad ?? 0;

            if ($disponible === 0) {
                $errores["muestras.{$i}.cantidad"] = "No tienes stock de «{$producto->nombre_completo}» para entregarlo como muestra.";

                continue;
            }

            if ($cantidad > $disponible) {
                $errores["muestras.{$i}.cantidad"] = "Solo tienes {$disponible} unidades de «{$producto->nombre_completo}» en tu inventario.";

                continue;
            }

            $inventario->decrement('cantidad', $cantidad);

            $visita->muestrasEntregadas()->create([
                'producto_id' => $producto->id,
                'formato' => 'fisica',
                'cantidad' => $cantidad,
            ]);
        }

        // Cualquier error revierte toda la transacción (visita, entregas y stock).
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
