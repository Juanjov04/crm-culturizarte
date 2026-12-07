<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Institucion;
use App\Models\Visita;
use App\Support\SeguimientoVisitas;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard de inicio. Observación del jurado (TITA2): para la gerencia muestra
 * indicadores para decidir (planificadas vs. concretadas, citas pendientes y
 * vencidas, cumplimiento por asesor); al asesor le muestra su agenda.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $seguimiento = new SeguimientoVisitas(asesorId: $user->veTodo() ? null : $user->id);

        return view('dashboard', [
            'resumen' => $seguimiento->resumen(),
            'mensual' => $seguimiento->planificadasVsConcretadas(),
            'porAsesor' => $user->veTodo() ? $seguimiento->porAsesor() : collect(),
            'proximasCitas' => $seguimiento->proximasCitas(),
            'colegiosActivos' => Institucion::activas()->count(),
            'ultimasVisitas' => Visita::realizadas()
                ->when(! $user->veTodo(), fn ($q) => $q->where('user_id', $user->id))
                ->with(['user:id,name', 'institucion:id,nombre', 'docente:id,nombres,apellidos'])
                ->latest('fecha_visita')
                ->limit(5)
                ->get(),
        ]);
    }
}
