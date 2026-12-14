<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Visita;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Gestión de las cuentas reales del CRM (no hay registro público).
 *
 *   php artisan crm:usuario listar
 *   php artisan crm:usuario crear              crea o actualiza una cuenta (nombre, correo, rol y contraseña)
 *   php artisan crm:usuario clave {correo}     cambia la contraseña
 *   php artisan crm:usuario correo {correo} {nuevo}  cambia el correo de acceso
 *   php artisan crm:usuario eliminar {correo}  borra una cuenta sin visitas registradas
 *
 * Las contraseñas se escriben ocultas y nunca se muestran. Al cambiarlas se cierran las
 * sesiones de la app móvil de esa cuenta.
 */
class GestionarUsuarios extends Command
{
    protected $signature = 'crm:usuario
        {accion=listar : listar, crear, clave, correo o eliminar}
        {correo? : Correo de la cuenta (para clave, correo y eliminar)}
        {nuevo? : Nuevo correo (para correo)}';

    protected $description = 'Crear, listar y eliminar cuentas del CRM o cambiar su correo y contraseña';

    private const ROLES = ['Administrador', 'Gerente', 'Asesor'];

    public function handle(): int
    {
        return match ($this->argument('accion')) {
            'listar' => $this->listar(),
            'crear' => $this->crear(),
            'clave' => $this->cambiarClave(),
            'correo' => $this->cambiarCorreo(),
            'eliminar' => $this->eliminar(),
            default => $this->fallar('Acción no válida. Usa: listar, crear, clave, correo o eliminar.'),
        };
    }

    private function listar(): int
    {
        $filas = User::with('roles')->orderBy('id')->get()->map(fn (User $u) => [
            $u->name,
            $u->email,
            $u->roles->pluck('name')->join(', ') ?: '(sin rol)',
            Visita::where('user_id', $u->id)->count(),
            str_ends_with($u->email, '@culturizarte.test') ? 'demostración' : '',
        ]);

        $this->table(['Nombre', 'Correo', 'Rol', 'Visitas', ''], $filas->all());

        return self::SUCCESS;
    }

    private function crear(): int
    {
        $correo = strtolower(text(
            label: 'Correo',
            required: true,
            validate: fn (string $v) => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Correo no válido.',
        ));
        $usuario = User::where('email', $correo)->first();

        if ($usuario) {
            $this->info("La cuenta {$correo} ya existe: se actualizarán sus datos.");
        }

        $nombre = text(label: 'Nombre completo', default: $usuario->name ?? '', required: true);
        $rol = select(
            label: 'Rol',
            options: self::ROLES,
            default: $usuario?->roles->first()?->name ?? 'Asesor',
        );
        $clave = $this->pedirClave($usuario !== null);

        $usuario ??= new User(['email' => $correo]);
        $usuario->forceFill(['name' => $nombre, 'email_verified_at' => $usuario->email_verified_at ?? now()]);
        if ($clave !== null) {
            $usuario->password = $clave;
        }
        $usuario->save();
        $usuario->syncRoles([$rol]);

        if ($clave !== null) {
            $usuario->tokens()->delete();
        }

        $this->info("Cuenta {$correo} lista con el rol {$rol}.");

        return self::SUCCESS;
    }

    private function cambiarClave(): int
    {
        $usuario = $this->buscar();
        if (! $usuario) {
            return self::FAILURE;
        }

        $usuario->password = $this->pedirClave(false);
        $usuario->save();
        $usuario->tokens()->delete();

        $this->info("Contraseña de {$usuario->email} actualizada. Debe volver a iniciar sesión en la app.");

        return self::SUCCESS;
    }

    private function cambiarCorreo(): int
    {
        $usuario = $this->buscar();
        if (! $usuario) {
            return self::FAILURE;
        }

        $nuevo = strtolower(trim($this->argument('nuevo') ?? text(label: 'Nuevo correo', required: true)));
        if (! filter_var($nuevo, FILTER_VALIDATE_EMAIL)) {
            return $this->fallar("{$nuevo} no es un correo válido.");
        }
        if (User::where('email', $nuevo)->whereKeyNot($usuario->id)->exists()) {
            return $this->fallar("Ya existe otra cuenta con el correo {$nuevo}.");
        }

        $anterior = $usuario->email;
        $usuario->forceFill(['email' => $nuevo, 'email_verified_at' => now()])->save();
        $usuario->tokens()->delete();

        $this->info("Correo cambiado de {$anterior} a {$nuevo}. Desde ahora inicia sesión con el nuevo correo.");

        return self::SUCCESS;
    }

    private function eliminar(): int
    {
        $usuario = $this->buscar();
        if (! $usuario) {
            return self::FAILURE;
        }

        $visitas = Visita::where('user_id', $usuario->id)->orWhere('creada_por', $usuario->id)->count();
        if ($visitas > 0) {
            return $this->fallar("{$usuario->email} tiene {$visitas} visitas registradas y no se puede borrar sin perder el historial. "
                .'Convierte la cuenta en una real con "crm:usuario crear" usando el mismo correo, o cámbiale la contraseña.');
        }

        if (! confirm("¿Borrar la cuenta {$usuario->email}? No se puede deshacer.", default: false)) {
            return self::SUCCESS;
        }

        $usuario->tokens()->delete();
        $usuario->syncRoles([]);
        $usuario->delete();
        $this->info("Cuenta {$usuario->email} eliminada.");

        return self::SUCCESS;
    }

    /** Pide la contraseña dos veces, oculta. Con $opcional, vacía significa "no cambiarla". */
    private function pedirClave(bool $opcional): ?string
    {
        while (true) {
            $clave = password(
                label: 'Contraseña',
                hint: ($opcional ? 'Déjala vacía para no cambiarla. ' : '').'Mínimo 8 caracteres, con letras y números.',
                required: ! $opcional,
            );

            if ($opcional && $clave === '') {
                return null;
            }

            $errores = Validator::make(['clave' => $clave], ['clave' => [Password::min(8)->letters()->numbers()]])->errors();
            if ($errores->isNotEmpty()) {
                $this->error('La contraseña debe tener al menos 8 caracteres, con letras y números.');

                continue;
            }

            if (password(label: 'Repite la contraseña', required: true) !== $clave) {
                $this->error('Las contraseñas no coinciden.');

                continue;
            }

            return $clave;
        }
    }

    private function buscar(): ?User
    {
        $correo = strtolower($this->argument('correo') ?? text(label: 'Correo de la cuenta', required: true));
        $usuario = User::where('email', $correo)->first();

        if (! $usuario) {
            $this->error("No existe una cuenta con el correo {$correo}.");
        }

        return $usuario;
    }

    private function fallar(string $mensaje): int
    {
        $this->error($mensaje);

        return self::FAILURE;
    }
}
