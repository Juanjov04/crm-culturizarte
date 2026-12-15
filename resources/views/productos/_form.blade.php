@php($series = \App\Models\Producto::SERIES)

<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <div>
        <x-input-label for="codigo_isbn" value="Código SKU / ISBN *" />
        <x-text-input id="codigo_isbn" name="codigo_isbn" class="mt-1 block w-full uppercase" maxlength="20"
            :value="old('codigo_isbn', $producto->codigo_isbn)" required />
        <x-input-error :messages="$errors->get('codigo_isbn')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="serie" value="Serie *" />
        <select id="serie" name="serie" class="mt-1 block w-full" required>
            @foreach ($series as $serie)
                <option value="{{ $serie }}" @selected(old('serie', $producto->serie) === $serie)>{{ $serie }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('serie')" class="mt-2" />
    </div>

    <div class="sm:col-span-2">
        <x-input-label for="titulo" value="Título del texto *" />
        <x-text-input id="titulo" name="titulo" class="mt-1 block w-full" :value="old('titulo', $producto->titulo)" required />
        <x-input-error :messages="$errors->get('titulo')" class="mt-2" />
    </div>

    <div class="sm:col-span-2">
        <x-input-label for="edicion" value="Edición / observaciones" />
        <x-text-input id="edicion" name="edicion" class="mt-1 block w-full" placeholder="Ej. Proyectos por competencias"
            :value="old('edicion', $producto->edicion)" />
        <x-input-error :messages="$errors->get('edicion')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="area" value="Área / asignatura compatible *" />
        <x-text-input id="area" name="area" class="mt-1 block w-full" list="areas-conocidas" placeholder="Ej. Lengua y Literatura"
            :value="old('area', $producto->area)" required />
        <datalist id="areas-conocidas">
            @foreach ($areas as $area)
                <option value="{{ $area }}"></option>
            @endforeach
        </datalist>
        <p class="mt-1 text-xs text-slate-500">Solo se podrá entregar como muestra a contactos de esta área.</p>
        <x-input-error :messages="$errors->get('area')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="nivel_educativo" value="Grado / nivel *" />
        <x-text-input id="nivel_educativo" name="nivel_educativo" class="mt-1 block w-full" placeholder="Ej. 5.º EGB"
            :value="old('nivel_educativo', $producto->nivel_educativo)" required />
        <x-input-error :messages="$errors->get('nivel_educativo')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="stock_actual" value="Stock disponible en bodega *" />
        <x-text-input id="stock_actual" name="stock_actual" type="number" min="0" class="mt-1 block w-full"
            :value="old('stock_actual', $producto->stock_actual)" required />
        <p class="mt-1 text-xs text-slate-500">Stock referencial: se descuenta al asignar muestras a los asesores.</p>
        <x-input-error :messages="$errors->get('stock_actual')" class="mt-2" />
    </div>

    <div class="flex items-center gap-2 pt-6">
        <input type="hidden" name="activo" value="0">
        <input id="activo" name="activo" type="checkbox" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm"
            @checked(old('activo', $producto->activo ?? true))>
        <label for="activo" class="text-sm text-gray-700">Disponible en el catálogo</label>
    </div>
    {{-- Foto de la portada: se muestra en la galería de libros y en la app del asesor. --}}
    <div class="sm:col-span-2" x-data="{ vista: @js($producto->portada_url) }">
        <x-input-label for="portada" value="Foto de la portada" />
        <div class="mt-1 flex items-start gap-4">
            <div class="flex h-36 w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                <img x-show="vista" :src="vista" alt="Portada" class="h-full w-full object-cover">
                <span x-show="!vista" class="px-2 text-center text-xs text-slate-400">Sin foto</span>
            </div>
            <div class="space-y-2">
                <input id="portada" name="portada" type="file" accept="image/jpeg,image/png,image/webp"
                    @change="vista = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : @js($producto->portada_url)"
                    class="block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                <p class="text-xs text-slate-500">JPG, PNG o WebP, hasta 5 MB.</p>
                @if ($producto->portada)
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="quitar_portada" value="0">
                        <input type="checkbox" name="quitar_portada" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm"
                            @change="vista = $event.target.checked ? null : @js($producto->portada_url)">
                        Quitar la foto actual
                    </label>
                @endif
                <x-input-error :messages="$errors->get('portada')" class="mt-2" />
            </div>
        </div>
    </div>
</div>
