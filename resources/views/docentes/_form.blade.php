<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <x-input-label for="institucion_id" value="Institución *" />
        <select id="institucion_id" name="institucion_id" class="mt-1 block w-full" required>
            <option value="">Seleccione una institución activa</option>
            @foreach ($instituciones as $inst)
                <option value="{{ $inst->id }}" @selected((string) old('institucion_id', $docente->institucion_id) === (string) $inst->id)>
                    {{ $inst->nombre }} ({{ $inst->codigo_amie }}){{ $inst->activo ? '' : ' — inactiva' }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('institucion_id')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="nombres" value="Nombres *" />
        <x-text-input id="nombres" name="nombres" class="mt-1 block w-full" :value="old('nombres', $docente->nombres)" required />
        <x-input-error :messages="$errors->get('nombres')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="apellidos" value="Apellidos *" />
        <x-text-input id="apellidos" name="apellidos" class="mt-1 block w-full" :value="old('apellidos', $docente->apellidos)" required />
        <x-input-error :messages="$errors->get('apellidos')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="cedula" value="Cédula" />
        {{-- Solo acepta números: cualquier letra o símbolo se elimina al escribir o pegar. --}}
        <x-text-input id="cedula" name="cedula" class="mt-1 block w-full" maxlength="10" minlength="10" inputmode="numeric" pattern="[0-9]{10}"
            oninput="this.value = this.value.replace(/[^0-9]/g, '')" :value="old('cedula', $docente->cedula)" />
        <x-input-error :messages="$errors->get('cedula')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="area_asignatura" value="Área / asignatura *" />
        <x-text-input id="area_asignatura" name="area_asignatura" class="mt-1 block w-full" list="areas-catalogo" placeholder="Ej. Lengua y Literatura" :value="old('area_asignatura', $docente->area_asignatura)" required />
        {{-- Sugiere las áreas del catálogo para que las muestras sean compatibles (RF-03). --}}
        <datalist id="areas-catalogo">
            @foreach (\App\Models\Producto::query()->distinct()->orderBy('area')->pluck('area') as $area)
                <option value="{{ $area }}"></option>
            @endforeach
        </datalist>
        <x-input-error :messages="$errors->get('area_asignatura')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="telefono" value="Teléfono *" />
        <x-text-input id="telefono" name="telefono" class="mt-1 block w-full" maxlength="10" minlength="9" inputmode="numeric" pattern="[0-9]{9,10}"
            oninput="this.value = this.value.replace(/[^0-9]/g, '')" :value="old('telefono', $docente->telefono)" required />
        <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" value="Correo *" />
        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $docente->email)" required />
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    @if (! $docente->exists)
        {{-- Observación del jurado (TITA2): la primera cita se genera al registrar el docente. --}}
        <div class="sm:col-span-2 mt-2 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-brand-600">Primera cita</p>
            <p class="mt-1 text-xs text-slate-500">Se agenda automáticamente para el asesor; él la verá en su agenda y la registrará al visitar al contacto.</p>
            <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="asesor_id" value="Asesor asignado *" />
                    <select id="asesor_id" name="asesor_id" class="mt-1 block w-full" required>
                        <option value="">Seleccione el asesor</option>
                        @foreach ($asesores as $asesor)
                            <option value="{{ $asesor->id }}" @selected((string) old('asesor_id') === (string) $asesor->id)>{{ $asesor->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('asesor_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="fecha_cita" value="Fecha y hora de la cita *" />
                    <x-text-input id="fecha_cita" name="fecha_cita" type="datetime-local" class="mt-1 block w-full"
                        :min="now()->format('Y-m-d\TH:i')" :value="old('fecha_cita')" required />
                    <x-input-error :messages="$errors->get('fecha_cita')" class="mt-2" />
                </div>
            </div>
        </div>
    @endif
</div>
