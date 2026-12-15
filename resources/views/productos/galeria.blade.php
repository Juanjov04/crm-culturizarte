<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold text-slate-900">Galería de libros</h2>
            @role('Administrador')
                <a href="{{ route('productos.index') }}" class="text-sm font-medium text-indigo-600 hover:underline">Administrar catálogo</a>
            @endrole
        </div>
    </x-slot>

    <div>
        <div class="max-w-7xl mx-auto">
            <form method="GET" class="card mb-5 flex flex-wrap items-center gap-3 p-4">
                <x-text-input name="buscar" value="{{ $buscar }}" placeholder="Buscar por título, área o grado" class="w-full sm:w-80" />
                <select name="serie">
                    <option value="">Todas las series</option>
                    @foreach (\App\Models\Producto::SERIES as $s)
                        <option value="{{ $s }}" @selected($serie === $s)>{{ $s }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
            </form>

            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                @forelse ($productos as $producto)
                    <div class="card flex flex-col overflow-hidden">
                        <div class="flex aspect-[3/4] items-center justify-center bg-slate-50">
                            @if ($producto->portada_url)
                                <button type="button" title="Ver portada" class="h-full w-full cursor-zoom-in focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-500"
                                    @click="$dispatch('ver-portada', { src: @js($producto->portada_url), titulo: @js($producto->nombre_completo) })">
                                    <img src="{{ $producto->portada_url }}" alt="Portada de {{ $producto->titulo }}" loading="lazy" class="h-full w-full object-cover">
                                </button>
                            @else
                                <div class="flex flex-col items-center gap-2 px-3 text-center text-slate-400">
                                    <svg class="h-10 w-10" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.25v13m0-13C10.83 5.48 9.25 5 7.5 5S4.17 5.48 3 6.25v13C4.17 18.48 5.75 18 7.5 18s3.33.48 4.5 1.25m0-13C13.17 5.48 14.75 5 16.5 5s3.33.48 4.5 1.25v13C19.83 18.48 18.25 18 16.5 18s-3.33.48-4.5 1.25"/></svg>
                                    <span class="text-xs">Sin foto</span>
                                </div>
                            @endif
                        </div>
                        <div class="flex flex-1 flex-col gap-1 p-3">
                            <p class="text-sm font-semibold leading-snug text-slate-900">{{ $producto->titulo }}</p>
                            @if ($producto->edicion)
                                <p class="text-xs text-slate-500">{{ $producto->edicion }}</p>
                            @endif
                            <p class="mt-auto pt-1 text-xs text-slate-500">{{ $producto->serie }} · {{ $producto->nivel_educativo }}</p>
                            <p class="text-xs text-slate-500">{{ $producto->area }}</p>
                            @role('Administrador')
                                <a href="{{ route('productos.edit', $producto) }}" class="pt-1 text-xs font-medium text-indigo-600 hover:underline">
                                    {{ $producto->portada ? 'Cambiar foto' : 'Agregar foto' }}
                                </a>
                            @endrole
                        </div>
                    </div>
                @empty
                    <div class="card col-span-full px-5 py-10 text-center text-gray-500">No hay libros que coincidan.</div>
                @endforelse
            </div>

            <div class="mt-4">{{ $productos->links() }}</div>
        </div>
    </div>
</x-app-layout>
