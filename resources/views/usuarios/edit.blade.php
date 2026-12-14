<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold text-slate-900">Editar cuenta</h2>
    </x-slot>

    <div>
        <div class="max-w-3xl mx-auto">
            <x-flash />

            <form method="POST" action="{{ route('usuarios.update', $usuario) }}" class="card p-6">
                @csrf
                @method('PUT')
                @include('usuarios._form')

                <div class="mt-6 flex items-center justify-end gap-3">
                    <a href="{{ route('usuarios.index') }}" class="text-sm text-gray-600 hover:underline">Cancelar</a>
                    <x-primary-button>Guardar cambios</x-primary-button>
                </div>
            </form>

            @unless ($usuario->is(auth()->user()))
                <form method="POST" action="{{ route('usuarios.destroy', $usuario) }}" class="mt-6 text-right"
                    onsubmit="return confirm('¿Eliminar la cuenta de {{ $usuario->name }}? No se puede deshacer.');">
                    @csrf
                    @method('DELETE')
                    <x-danger-button>Eliminar cuenta</x-danger-button>
                </form>
            @endunless
        </div>
    </div>
</x-app-layout>
