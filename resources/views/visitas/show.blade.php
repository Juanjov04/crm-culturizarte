<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="text-xl font-bold text-slate-900">{{ $visita->esProgramada() ? 'Cita' : 'Visita' }} a {{ $visita->institucion->nombre }}</h2>
                    <x-estado-visita :visita="$visita" />
                </div>
                <p class="text-sm text-gray-500">
                    {{ $visita->fecha_visita->format('d/m/Y H:i') }} · asesor {{ $visita->user->name }}
                    @if ($visita->fecha_programada && ! $visita->esProgramada())
                        · cita programada para el {{ $visita->fecha_programada->format('d/m/Y H:i') }}
                    @endif
                    @if ($visita->creador && $visita->creador->id !== $visita->user_id)
                        · agendada por {{ $visita->creador->name }}
                    @endif
                </p>
            </div>
            <a href="{{ route('visitas.index') }}" class="text-sm text-indigo-600 hover:underline">← Volver al listado</a>
        </div>
    </x-slot>

    <div>
        <div class="max-w-4xl mx-auto space-y-6">
            <x-flash />

            {{-- Cita pendiente: se registra lo ocurrido al visitar al docente o se cancela. --}}
            @if ($visita->esProgramada())
                <div class="card space-y-4 p-6">
                    <p class="text-sm text-slate-700">
                        Cita con <strong>{{ $visita->docente?->nombre_completo }}</strong> ({{ $visita->docente?->area_asignatura }})
                        para el <strong>{{ $visita->fecha_visita->format('d/m/Y H:i') }}</strong>.
                        @if ($visita->estaVencida())
                            <span class="font-semibold text-amber-700">La fecha ya pasó y la visita no se ha registrado.</span>
                        @endif
                    </p>
                    <div class="flex flex-wrap items-start gap-4">
                        @if ($visita->user_id === Auth::id())
                            <a href="{{ route('visitas.create', ['cita' => $visita->id]) }}" class="btn-primary">Registrar la visita</a>
                        @endif
                        @if ($visita->user_id === Auth::id() || Auth::user()->esAdministrador())
                            <form method="POST" action="{{ route('visitas.cancelar', $visita) }}" class="flex flex-1 flex-wrap items-start gap-2">
                                @csrf
                                <div class="min-w-[16rem] flex-1">
                                    <x-text-input name="motivo_cancelacion" class="block w-full" placeholder="Motivo de la cancelación" :value="old('motivo_cancelacion')" required />
                                    <x-input-error :messages="$errors->get('motivo_cancelacion')" class="mt-1" />
                                </div>
                                <x-secondary-button type="submit">Cancelar cita</x-secondary-button>
                            </form>
                        @endif
                    </div>
                </div>
            @elseif ($visita->estado === 'cancelada')
                <div class="card p-6 text-sm text-slate-700">
                    <p class="font-semibold text-slate-900">Cita cancelada</p>
                    <p class="mt-1">Motivo: {{ $visita->motivo_cancelacion }}</p>
                </div>
            @else

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="card p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Contacto</p>
                    <p class="mt-1 font-medium text-gray-900">{{ $visita->docente?->nombre_completo ?? '—' }}</p>
                    <p class="text-sm text-gray-600">{{ $visita->docente?->area_asignatura }}</p>
                </div>
                <div class="card p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Nivel de interés</p>
                    <p class="mt-1 text-lg font-semibold text-gray-900">{{ ucfirst($visita->nivel_interes) }}</p>
                </div>
                <div class="card p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Estado frente a la adopción</p>
                    <p class="mt-1 text-lg font-semibold text-gray-900">{{ ucfirst($visita->estado_adopcion) }}</p>
                </div>
            </div>

            <div class="card p-6 space-y-4">
                <div>
                    <h3 class="text-sm font-semibold uppercase text-gray-500">Acuerdos</h3>
                    <p class="mt-1 whitespace-pre-line text-gray-900">{{ $visita->acuerdos ?: 'Sin acuerdos registrados.' }}</p>
                </div>
                <div>
                    <h3 class="text-sm font-semibold uppercase text-gray-500">Observaciones</h3>
                    <p class="mt-1 whitespace-pre-line text-gray-900">{{ $visita->observaciones ?: 'Sin observaciones.' }}</p>
                </div>
                @if ($visita->latitud && $visita->longitud)
                    <div>
                        <h3 class="text-sm font-semibold uppercase text-gray-500">Ubicación</h3>
                        <p class="mt-1 font-mono text-sm text-gray-700">{{ $visita->latitud }}, {{ $visita->longitud }}</p>
                    </div>
                @endif
                <div>
                    <h3 class="text-sm font-semibold uppercase text-gray-500">Muestras entregadas</h3>
                    @forelse ($visita->muestrasEntregadas as $muestra)
                        <p class="mt-1 text-gray-900">{{ $muestra->cantidad }} × {{ $muestra->producto->nombre_completo }}</p>
                    @empty
                        <p class="mt-1 text-gray-900">No se entregaron muestras.</p>
                    @endforelse
                </div>
                @if ($visita->capturada_offline)
                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        Registrada sin conexión en el teléfono y sincronizada el {{ $visita->sincronizada_en?->format('d/m/Y H:i') ?? '—' }}.
                    </p>
                @endif
                <p class="text-xs text-gray-400">ID de sincronización: {{ $visita->uuid_offline }}</p>
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
