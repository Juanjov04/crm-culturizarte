@php
    $esGerencia = Auth::user()->veTodo();
    $porcentaje = fn ($v) => $v === null ? '—' : $v.' %';
    $colorCumplimiento = fn ($v) => $v === null ? 'text-slate-400' : ($v >= 80 ? 'text-green-600' : ($v >= 50 ? 'text-amber-600' : 'text-red-600'));
    $kpis = $esGerencia
        ? [
            ['titulo' => 'Planificadas del mes', 'valor' => $resumen['planificadas'], 'nota' => 'Citas agendadas para '.now()->locale('es')->isoFormat('MMMM'), 'color' => 'text-slate-900'],
            ['titulo' => 'Concretadas', 'valor' => $resumen['concretadas'], 'nota' => 'Citas del mes que se realizaron', 'color' => 'text-green-600'],
            ['titulo' => 'Cumplimiento', 'valor' => $porcentaje($resumen['cumplimiento']), 'nota' => 'Concretadas sobre citas que ya debían ocurrir', 'color' => $colorCumplimiento($resumen['cumplimiento'])],
            ['titulo' => 'Citas vencidas', 'valor' => $resumen['vencidas'], 'nota' => 'Pasó la fecha y no se registró la visita', 'color' => $resumen['vencidas'] > 0 ? 'text-red-600' : 'text-slate-900'],
            ['titulo' => 'Citas pendientes', 'valor' => $resumen['pendientes'], 'nota' => $resumen['hoy'].' para hoy', 'color' => 'text-blue-600'],
        ]
        : [
            ['titulo' => 'Citas de hoy', 'valor' => $resumen['hoy'], 'nota' => now()->format('d/m/Y'), 'color' => 'text-blue-600'],
            ['titulo' => 'Citas pendientes', 'valor' => $resumen['pendientes'], 'nota' => 'Agendadas desde ahora', 'color' => 'text-slate-900'],
            ['titulo' => 'Citas vencidas', 'valor' => $resumen['vencidas'], 'nota' => 'Registra o cancela estas citas', 'color' => $resumen['vencidas'] > 0 ? 'text-red-600' : 'text-slate-900'],
            ['titulo' => 'Visitas realizadas del mes', 'valor' => $resumen['realizadas_periodo'], 'nota' => 'Desde el '.now()->startOfMonth()->format('d/m/Y'), 'color' => 'text-green-600'],
        ];
@endphp

@push('scripts')
    @vite('resources/js/indicadores.js')
@endpush

<x-app-layout>
    <x-page-header
        :title="$esGerencia ? 'Panel de Gestión Comercial' : '¡Hola, '.Auth::user()->name.'!'"
        :subtitle="$esGerencia ? 'Seguimiento de las citas y visitas de los asesores para tomar decisiones.' : 'Tu agenda de citas y las visitas que registraste.'">
        <x-slot name="actions">
            @hasanyrole('Administrador|Gerente')
                <a href="{{ route('indicadores.index') }}" class="btn-secondary">Indicadores (BI)</a>
            @endhasanyrole
            @hasanyrole('Administrador|Asesor')
                <a href="{{ route('visitas.agendar') }}" class="btn-primary">+ Agendar cita</a>
            @endhasanyrole
        </x-slot>
    </x-page-header>

    @if (! Auth::user()->hasAnyRole(['Administrador', 'Asesor', 'Gerente']))
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Tu usuario aún no tiene un rol asignado. Pide al administrador que te asigne el rol de Asesor, Gerente o Administrador.
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4 {{ $esGerencia ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
        @foreach ($kpis as $kpi)
            <div class="card p-5">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ $kpi['titulo'] }}</p>
                <p class="mt-2 text-3xl font-bold {{ $kpi['color'] }}">{{ $kpi['valor'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpi['nota'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($esGerencia)
        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
            <div class="card p-5 lg:col-span-2">
                <h2 class="font-bold text-slate-900">Planificadas vs. concretadas</h2>
                <p class="text-xs text-slate-500">Citas agendadas por mes y cuántas se realizaron.</p>
                <div class="mt-4 h-64"><canvas data-grafico="planVsReal" data-datos='@json($mensual)' aria-label="Planificadas vs concretadas"></canvas></div>
            </div>

            {{-- Cumplimiento por asesor: primero quien más necesita atención. --}}
            <div class="card overflow-x-auto lg:col-span-3">
                <div class="px-5 pt-5">
                    <h2 class="font-bold text-slate-900">Cumplimiento por asesor ({{ now()->locale('es')->isoFormat('MMMM') }})</h2>
                    <p class="text-xs text-slate-500">Ordenado del menor al mayor cumplimiento.</p>
                </div>
                <table class="mt-3 min-w-full text-sm">
                    <thead class="border-y border-slate-100 bg-slate-50/70 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-5 py-3">Asesor</th>
                            <th class="px-3 py-3 text-center">Planificadas</th>
                            <th class="px-3 py-3 text-center">Concretadas</th>
                            <th class="px-3 py-3 text-center">Pendientes</th>
                            <th class="px-3 py-3 text-center">Vencidas</th>
                            <th class="px-3 py-3 text-center">Canceladas</th>
                            <th class="px-5 py-3 text-right">Cumplimiento</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($porAsesor as $fila)
                            <tr>
                                <td class="px-5 py-3 font-medium">
                                    <a href="{{ route('visitas.index', ['asesor_id' => $fila->id]) }}" class="text-slate-900 hover:text-brand-600 hover:underline">{{ $fila->asesor }}</a>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $fila->planificadas }}</td>
                                <td class="px-3 py-3 text-center">{{ $fila->concretadas }}</td>
                                <td class="px-3 py-3 text-center">{{ $fila->pendientes }}</td>
                                <td class="px-3 py-3 text-center">
                                    @if ($fila->vencidas > 0)
                                        <a href="{{ route('visitas.index', ['asesor_id' => $fila->id, 'estado' => 'vencida']) }}" class="font-semibold text-red-600 hover:underline">{{ $fila->vencidas }}</a>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-center">{{ $fila->canceladas }}</td>
                                <td class="px-5 py-3 text-right font-semibold {{ $colorCumplimiento($fila->cumplimiento) }}">{{ $porcentaje($fila->cumplimiento) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">No hay asesores registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Agenda: próximas citas (las vencidas aparecen primero). --}}
    <div class="card mt-6 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-5">
            <div>
                <h2 class="font-bold text-slate-900">{{ $esGerencia ? 'Próximas citas de los asesores' : 'Mi agenda' }}</h2>
                <p class="text-xs text-slate-500">Citas programadas; las vencidas aparecen primero.</p>
            </div>
            <a href="{{ route('visitas.index', ['estado' => 'programada']) }}" class="text-sm font-semibold text-brand-600 hover:underline">Ver todas</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-y border-slate-100 bg-slate-50/70 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                    <tr>
                        <th class="px-6 py-3">Fecha</th>
                        <th class="px-6 py-3">Estado</th>
                        @if ($esGerencia)<th class="px-6 py-3">Asesor</th>@endif
                        <th class="px-6 py-3">Colegio y contacto</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($proximasCitas as $cita)
                        <tr>
                            <td class="px-6 py-3 whitespace-nowrap text-slate-600">{{ $cita->fecha_visita->format('d/m/Y H:i') }}</td>
                            <td class="px-6 py-3"><x-estado-visita :visita="$cita" /></td>
                            @if ($esGerencia)<td class="px-6 py-3 font-semibold text-slate-900">{{ $cita->user->name }}</td>@endif
                            <td class="px-6 py-3">
                                <p class="font-semibold text-slate-900">{{ $cita->institucion->nombre }}</p>
                                <p class="text-xs text-slate-500">{{ $cita->docente?->nombre_completo }}</p>
                            </td>
                            <td class="px-6 py-3 text-right whitespace-nowrap">
                                @if ($cita->user_id === Auth::id())
                                    <a href="{{ route('visitas.create', ['cita' => $cita->id]) }}" class="font-semibold text-brand-600 hover:underline">Registrar visita</a>
                                @else
                                    <a href="{{ route('visitas.show', $cita) }}" class="text-indigo-600 hover:underline">Ver</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-8 text-center text-slate-500">No hay citas programadas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-6 overflow-hidden">
        <div class="px-6 py-5">
            <h2 class="font-bold text-slate-900">Últimas visitas realizadas</h2>
            <p class="text-xs text-slate-500">{{ $esGerencia ? $colegiosActivos.' colegios activos en el directorio.' : 'Tus visitas más recientes.' }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-y border-slate-100 bg-slate-50/70 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                    <tr>
                        <th class="px-6 py-3">Fecha</th>
                        <th class="px-6 py-3">Asesor</th>
                        <th class="px-6 py-3">Colegio</th>
                        <th class="px-6 py-3">Interés</th>
                        <th class="px-6 py-3">Estado del contacto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($ultimasVisitas as $visita)
                        <tr>
                            <td class="px-6 py-3 whitespace-nowrap text-slate-600"><a href="{{ route('visitas.show', $visita) }}" class="hover:underline">{{ $visita->fecha_visita->format('d/m/Y H:i') }}</a></td>
                            <td class="px-6 py-3 font-semibold text-slate-900">{{ $visita->user->name }}</td>
                            <td class="px-6 py-3">
                                <p class="font-semibold text-slate-900">{{ $visita->institucion->nombre }}</p>
                                <p class="text-xs text-slate-500">{{ $visita->docente?->nombre_completo }}</p>
                            </td>
                            <td class="px-6 py-3">{{ $visita->nivel_interes ? ucfirst($visita->nivel_interes) : '—' }}</td>
                            <td class="px-6 py-3">{{ $visita->estado_adopcion ? ucfirst($visita->estado_adopcion) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-8 text-center text-slate-500">Todavía no hay visitas realizadas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
