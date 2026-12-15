@php
    $catalogo = $instituciones->mapWithKeys(fn ($i) => [
        $i->id => $i->docentes->map(fn ($d) => ['id' => $d->id, 'nombre' => $d->nombre_completo.' — '.$d->area_asignatura])->values(),
    ]);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold text-slate-900">Agendar cita</h2>
        <p class="text-sm text-slate-500">La cita queda pendiente en la agenda del asesor; al visitar al contacto, se registra lo que ocurrió.</p>
    </x-slot>

    <div>
        <div class="max-w-3xl mx-auto">
            <form method="POST" action="{{ route('visitas.store') }}" class="card p-6 space-y-5"
                x-data="{
                    catalogo: @js($catalogo),
                    institucion: '{{ old('institucion_id') }}',
                    docente: '{{ old('docente_id') }}',
                    get docentes() { return this.catalogo[this.institucion] ?? []; },
                }">
                @csrf
                <input type="hidden" name="estado" value="programada">

                @if ($asesores->isNotEmpty())
                    <div>
                        <x-input-label for="asesor_id" value="Asesor *" />
                        <select id="asesor_id" name="asesor_id" class="mt-1 block w-full" required>
                            <option value="">Seleccione el asesor</option>
                            @foreach ($asesores as $asesor)
                                <option value="{{ $asesor->id }}" @selected((string) old('asesor_id') === (string) $asesor->id)>{{ $asesor->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('asesor_id')" class="mt-2" />
                    </div>
                @endif

                <div>
                    <x-input-label for="institucion_id" value="Institución *" />
                    <select id="institucion_id" name="institucion_id" x-model="institucion" @change="docente = ''" class="mt-1 block w-full" required>
                        <option value="">Seleccione una institución</option>
                        @foreach ($instituciones as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->nombre }} ({{ $inst->codigo_amie }})</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('institucion_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="docente_id" value="Contacto *" />
                    <select id="docente_id" name="docente_id" x-model="docente" :disabled="!institucion" class="mt-1 block w-full disabled:bg-gray-100" required>
                        <option value="" x-text="institucion ? (docentes.length ? 'Seleccione un contacto' : 'La institución no tiene contactos') : 'Primero elija la institución'"></option>
                        <template x-for="d in docentes" :key="d.id">
                            <option :value="d.id" x-text="d.nombre" :selected="String(d.id) === String(docente)"></option>
                        </template>
                    </select>
                    <x-input-error :messages="$errors->get('docente_id')" class="mt-2" />
                </div>

                <div>
                    {{-- Observación del jurado: una cita nueva no puede tener fecha ni hora anteriores. --}}
                    <x-input-label for="fecha_visita" value="Fecha y hora de la cita *" />
                    <x-text-input id="fecha_visita" name="fecha_visita" type="datetime-local" class="mt-1 block w-full sm:w-72"
                        :min="now()->format('Y-m-d\TH:i')" :value="old('fecha_visita')" required />
                    <p class="mt-1 text-xs text-slate-500">Solo se permiten la fecha y hora actuales o posteriores.</p>
                    <x-input-error :messages="$errors->get('fecha_visita')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end gap-3">
                    <a href="{{ route('visitas.index') }}" class="text-sm text-gray-600 hover:underline">Cancelar</a>
                    <x-primary-button>Agendar cita</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
