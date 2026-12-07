<?php

namespace App\Support;

use App\Models\User;
use App\Models\Visita;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Seguimiento de la gestión de los asesores para el dashboard del administrador
 * (observación del jurado, TITA2): visitas planificadas frente a concretadas,
 * citas pendientes y vencidas, y cumplimiento de cada asesor.
 *
 * Definiciones:
 *  - Planificada: cita agendada (tiene fecha programada) para el período.
 *  - Concretada: de esas citas, las que se registraron como realizadas.
 *  - Vencida: cita todavía programada cuya fecha ya pasó.
 *  - Cumplimiento: concretadas / citas cuya fecha ya llegó (concretadas + canceladas + vencidas).
 */
class SeguimientoVisitas
{
    public readonly Carbon $desde;

    public readonly Carbon $hasta;

    public function __construct(?Carbon $desde = null, ?Carbon $hasta = null, private ?int $asesorId = null)
    {
        $this->desde = $desde ?? now()->startOfMonth();
        $this->hasta = $hasta ?? now()->endOfMonth();
    }

    private function base()
    {
        return Visita::query()->when($this->asesorId, fn ($q) => $q->where('user_id', $this->asesorId));
    }

    /** Citas cuya fecha programada cae en el período (cualquier estado). */
    private function citasDelPeriodo(): Collection
    {
        return $this->base()
            ->whereNotNull('fecha_programada')
            ->whereBetween('fecha_programada', [$this->desde, $this->hasta])
            ->get(['id', 'user_id', 'estado', 'fecha_visita', 'fecha_programada']);
    }

    public function resumen(): array
    {
        $citas = $this->citasDelPeriodo();
        $vencidas = $citas->filter(fn ($c) => $c->estado === Visita::PROGRAMADA && $c->fecha_visita->isPast())->count();
        $concretadas = $citas->where('estado', Visita::REALIZADA)->count();
        $canceladas = $citas->where('estado', Visita::CANCELADA)->count();
        $vencidasTotal = $this->base()->programadas()->where('fecha_visita', '<', now())->count();

        return [
            'planificadas' => $citas->count(),
            'concretadas' => $concretadas,
            'canceladas' => $canceladas,
            'vencidas' => $vencidasTotal,
            'pendientes' => $this->base()->programadas()->where('fecha_visita', '>=', now())->count(),
            'hoy' => $this->base()->programadas()->whereBetween('fecha_visita', [now()->startOfDay(), now()->endOfDay()])->count(),
            'realizadas_periodo' => $this->base()->realizadas()->whereBetween('fecha_visita', [$this->desde, $this->hasta])->count(),
            'cumplimiento' => $this->porcentaje($concretadas, $concretadas + $canceladas + $vencidas),
        ];
    }

    /** Planificadas vs. concretadas de los últimos meses (gráfico de barras). */
    public function planificadasVsConcretadas(int $meses = 6): array
    {
        $inicio = now()->startOfMonth()->subMonths($meses - 1);
        $citas = $this->base()
            ->whereNotNull('fecha_programada')
            ->where('fecha_programada', '>=', $inicio)
            ->where('fecha_programada', '<=', now()->endOfMonth())
            ->get(['estado', 'fecha_programada']);

        $datos = [];
        for ($mes = $inicio->copy(); $mes <= now(); $mes->addMonth()) {
            $delMes = $citas->filter(fn ($c) => $c->fecha_programada->format('Y-m') === $mes->format('Y-m'));
            $datos[ucfirst($mes->copy()->locale('es')->isoFormat('MMM YYYY'))] = [
                'planificadas' => $delMes->count(),
                'concretadas' => $delMes->where('estado', Visita::REALIZADA)->count(),
            ];
        }

        return $datos;
    }

    /** Cumplimiento de cada asesor en el período, del más bajo al más alto (para actuar primero). */
    public function porAsesor(): Collection
    {
        $citas = $this->citasDelPeriodo()->groupBy('user_id');
        $pendientes = Visita::programadas()->where('fecha_visita', '>=', now())->get(['user_id'])->countBy('user_id');
        $vencidas = Visita::programadas()->where('fecha_visita', '<', now())->get(['user_id'])->countBy('user_id');
        $realizadas = Visita::realizadas()->whereBetween('fecha_visita', [$this->desde, $this->hasta])->get(['user_id'])->countBy('user_id');

        return User::role('Asesor')->orderBy('name')->get(['id', 'name'])
            ->map(function (User $asesor) use ($citas, $pendientes, $vencidas, $realizadas) {
                $delAsesor = $citas[$asesor->id] ?? collect();
                $concretadas = $delAsesor->where('estado', Visita::REALIZADA)->count();
                $canceladas = $delAsesor->where('estado', Visita::CANCELADA)->count();
                $vencidasPeriodo = $delAsesor->filter(fn ($c) => $c->estado === Visita::PROGRAMADA && $c->fecha_visita->isPast())->count();

                return (object) [
                    'id' => $asesor->id,
                    'asesor' => $asesor->name,
                    'planificadas' => $delAsesor->count(),
                    'concretadas' => $concretadas,
                    'canceladas' => $canceladas,
                    'pendientes' => $pendientes[$asesor->id] ?? 0,
                    'vencidas' => $vencidas[$asesor->id] ?? 0,
                    'realizadas' => $realizadas[$asesor->id] ?? 0,
                    'cumplimiento' => $this->porcentaje($concretadas, $concretadas + $canceladas + $vencidasPeriodo),
                ];
            })
            ->sortBy(fn ($f) => $f->cumplimiento ?? 101)
            ->values();
    }

    /** Próximas citas pendientes (y vencidas primero). */
    public function proximasCitas(int $limite = 8): Collection
    {
        return $this->base()->programadas()
            ->with(['user:id,name', 'institucion:id,nombre', 'docente:id,nombres,apellidos'])
            ->orderBy('fecha_visita')
            ->limit($limite)
            ->get();
    }

    private function porcentaje(int $parte, int $total): ?float
    {
        return $total > 0 ? round($parte * 100 / $total, 1) : null;
    }
}
