<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <x-input-label for="name" value="Nombre completo" />
        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $usuario->name)" required autofocus />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" value="Correo electrónico" />
        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $usuario->email)"
            autocomplete="off" required />
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="rol" value="Rol" />
        <select id="rol" name="rol" class="mt-1 block w-full" required>
            @foreach (\App\Models\User::ROLES as $rol)
                <option value="{{ $rol }}" @selected(old('rol', $usuario->roles->first()?->name ?? 'Asesor') === $rol)>{{ $rol }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('rol')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="password" :value="$usuario->exists ? 'Nueva contraseña' : 'Contraseña'" />
        <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password"
            :required="! $usuario->exists" />
        <p class="mt-1 text-xs text-slate-500">
            {{ $usuario->exists ? 'Déjala vacía para no cambiarla. ' : '' }}Mínimo 8 caracteres, con letras y números.
        </p>
        <x-input-error :messages="$errors->get('password')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="password_confirmation" value="Repite la contraseña" />
        <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full"
            autocomplete="new-password" :required="! $usuario->exists" />
    </div>
</div>
