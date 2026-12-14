<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold text-slate-900">Usuarios</h2>
            <a href="{{ route('usuarios.create') }}" class="btn-primary">+ Nueva cuenta</a>
        </div>
    </x-slot>

    <div>
        <div class="max-w-7xl mx-auto">
            <x-flash />

            <form method="GET" class="card mb-5 flex flex-wrap items-center gap-3 p-4">
                <x-text-input name="buscar" value="{{ $buscar }}" placeholder="Buscar por nombre o correo" class="w-full sm:w-80" />
                <select name="rol">
                    <option value="">Todos los roles</option>
                    @foreach (\App\Models\User::ROLES as $r)
                        <option value="{{ $r }}" @selected($rol === $r)>{{ $r }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
            </form>

            <div class="card overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50/70 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-5 py-3.5">Nombre</th>
                            <th class="px-5 py-3.5">Correo</th>
                            <th class="px-5 py-3.5">Rol</th>
                            <th class="px-5 py-3.5 text-center">Visitas</th>
                            <th class="px-5 py-3.5 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($usuarios as $usuario)
                            <tr>
                                <td class="px-5 py-3.5 font-medium text-gray-900">
                                    {{ $usuario->name }}
                                    @if ($usuario->is(auth()->user()))
                                        <span class="ml-1 text-xs font-normal text-slate-500">(tú)</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">{{ $usuario->email }}</td>
                                <td class="px-5 py-3.5">{{ $usuario->roles->pluck('name')->join(', ') ?: 'Sin rol' }}</td>
                                <td class="px-5 py-3.5 text-center">{{ $usuario->visitas_count }}</td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    <a href="{{ route('usuarios.edit', $usuario) }}" class="text-indigo-600 hover:underline">Editar</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-gray-500">No hay cuentas que coincidan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $usuarios->links() }}</div>
        </div>
    </div>
</x-app-layout>
