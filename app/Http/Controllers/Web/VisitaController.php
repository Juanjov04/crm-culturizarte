<?php

namespace App\Http\Controllers\Web;

use App\Actions\RegistrarVisita;
use App\Http\Controllers\Controller;
use App\Http\Requests\VisitaRequest;
use App\Models\Institucion;
use App\Models\InventarioAsesor;
use App\Models\Producto;
use App\Models\User;
use App\Models\Visita;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Visitas comerciales (RF-01) y auditoría de la gestión de asesores (CU-W03).
 *
 * Observación del jurado (TITA2): se separa la cita (programada) del registro
 * de lo que ocurrió en la visita (realizada), y cada visita tiene un estado de
 * seguimiento: programada, realizada, cancelada (o vencida si su fecha pasó).
 */
class VisitaController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filtros = $request->only(['asesor_id', 'institucion_id', 'desde', 'hasta', 'nivel_interes', 'estado']);

        $visitas = Visita::query()
            ->with(['user:id,name', 'institucion:id,nombre', 'docente:id,nombres,apellidos'])
            ->when(! $user->veTodo(), fn ($q) => $q->where('user_id', $user->id))
            ->when($user->veTodo() && ! empty($filtros['asesor_id']), fn ($q) => $q->where('user_id', $filtros['asesor_id']))
            ->when(! empty($filtros['institucion_id']), fn ($q) => $q->where('institucion_id', $filtros['institucion_id']))
            ->when(! empty($filtros['nivel_interes']), fn ($q) => $q->where('nivel_interes', $filtros['nivel_interes']))
            ->when(! empty($filtros['desde']), fn ($q) => $q->whereDate('fecha_visita', '>=', $filtros['desde']))
            ->when(! empty($filtros['hasta']), fn ($q) => $q->whereDate('fecha_visita', '<=', $filtros['hasta']))
            ->when(($filtros['estado'] ?? '') === 'vencida', fn ($q) => $q->programadas()->where('fecha_visita', '<', now()))
            ->when(($filtros['estado'] ?? '') === Visita::PROGRAMADA, fn ($q) => $q->programadas()->where('fecha_visita', '>=', now()))
            ->when(in_array($filtros['estado'] ?? '', [Visita::REALIZADA, Visita::CANCELADA], true), fn ($q) => $q->where('estado', $filtros['estado']))
            // Primero las citas pendientes (la más próxima arriba), luego el historial.
            ->orderByRaw("case when estado = 'programada' then 0 else 1 end")
            ->orderByRaw("case when estado = 'programada' then fecha_visita end asc")
            ->latest('fecha_visita')
            ->paginate(15)
            ->withQueryString();

        $asesores = $user->veTodo()
            ? User::role(['Asesor', 'Administrador'])->orderBy('name')->get(['id', 'name'])
            : collect();

        $instituciones = Institucion::orderBy('nombre')->get(['id', 'nombre']);

        return view('visitas.index', compact('visitas', 'asesores', 'instituciones', 'filtros'));
    }

    /**
     * Registrar lo ocurrido en una visita: desde una cita (?cita=ID) o sin cita previa.
     */
    public function create(Request $request): View
    {
        $cita = null;
        if ($request->filled('cita')) {
            $cita = Visita::with(['institucion', 'docente'])->findOrFail($request->query('cita'));
            abort_unless($cita->user_id === $request->user()->id && $cita->esProgramada(), 403);
        }

        return view('visitas.create', [
            'instituciones' => $this->institucionesConDocentes(),
            'productos' => $this->productosDelAsesor($request->user()),
            'cita' => $cita,
        ]);
    }

    /** Agendar una cita (fecha futura). El administrador puede agendarla para un asesor. */
    public function agendar(Request $request): View
    {
        return view('visitas.agendar', [
            'instituciones' => $this->institucionesConDocentes(),
            'asesores' => $request->user()->esAdministrador()
                ? User::role('Asesor')->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    public function store(VisitaRequest $request, RegistrarVisita $registrar): RedirectResponse
    {
        $datos = $request->validated();
        $user = $request->user();
        $asesor = $user;

        // El administrador agenda citas a nombre de un asesor.
        if (($datos['estado'] ?? null) === Visita::PROGRAMADA && $user->esAdministrador()) {
            $request->validate(['asesor_id' => ['required', 'integer', 'exists:users,id']]);
            $asesor = User::findOrFail($request->integer('asesor_id'));
            abort_unless($asesor->hasRole('Asesor'), 422, 'Seleccione un asesor comercial.');
        }

        [$visita] = $registrar($asesor, $datos, 'web', $user);

        $mensaje = match ($visita->estado) {
            Visita::PROGRAMADA => "Cita agendada para el {$visita->fecha_visita->format('d/m/Y H:i')}.",
            Visita::CANCELADA => 'Cita cancelada.',
            default => 'Visita registrada correctamente.',
        };

        return redirect()->route('visitas.show', $visita)->with('status', $mensaje);
    }

    /** Cancelar una cita pendiente indicando el motivo. */
    public function cancelar(Request $request, Visita $visita, RegistrarVisita $registrar): RedirectResponse
    {
        abort_unless($visita->esProgramada(), 422, 'Solo se pueden cancelar citas pendientes.');
        abort_unless($visita->user_id === $request->user()->id || $request->user()->esAdministrador(), 403);

        $datos = $request->validate(['motivo_cancelacion' => ['required', 'string', 'max:500']], [
            'motivo_cancelacion.required' => 'Indica por qué se cancela la cita.',
        ]);

        $registrar($visita->user, [
            'estado' => Visita::CANCELADA,
            'uuid_offline' => $visita->uuid_offline,
            'motivo_cancelacion' => $datos['motivo_cancelacion'],
        ], 'web', $request->user());

        return redirect()->route('visitas.show', $visita)->with('status', 'Cita cancelada.');
    }

    public function show(Request $request, Visita $visita): View
    {
        abort_unless(
            $visita->user_id === $request->user()->id || $request->user()->veTodo(),
            403
        );

        $visita->load(['user', 'institucion', 'docente', 'creador', 'muestrasEntregadas.producto']);

        return view('visitas.show', compact('visita'));
    }

    private function institucionesConDocentes()
    {
        return Institucion::activas()
            ->with(['docentes' => fn ($q) => $q->orderBy('apellidos')->select('id', 'institucion_id', 'nombres', 'apellidos', 'area_asignatura')])
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'codigo_amie']);
    }

    /** Sprint 5 (RF-03): catálogo con el stock personal del asesor para el paso de muestras. */
    private function productosDelAsesor(User $asesor)
    {
        $stock = InventarioAsesor::where('user_id', $asesor->id)->pluck('cantidad', 'producto_id');

        return Producto::activos()->orderBy('titulo')->get(['id', 'codigo_isbn', 'titulo', 'edicion', 'serie', 'area', 'nivel_educativo'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'titulo' => $p->nombre_completo,
                'detalle' => "{$p->serie} · {$p->nivel_educativo}",
                'area' => Producto::normalizarArea($p->area),
                'stock' => (int) ($stock[$p->id] ?? 0),
            ]);
    }
}
