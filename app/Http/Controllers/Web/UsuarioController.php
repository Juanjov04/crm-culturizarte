<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UsuarioRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Gestión de las cuentas del CRM por el gerente: crea cuentas con correo,
 * contraseña y rol, las edita y las elimina (si no tienen historial).
 */
class UsuarioController extends Controller
{
    public function index(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar'));
        $rol = $request->query('rol');

        $usuarios = User::with('roles')
            ->withCount('visitas')
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$buscar}%")
                ->orWhere('email', 'like', "%{$buscar}%")))
            ->when(in_array($rol, User::ROLES, true), fn ($q) => $q->role($rol))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('usuarios.index', compact('usuarios', 'buscar', 'rol'));
    }

    public function create(): View
    {
        return view('usuarios.create', ['usuario' => new User()]);
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = User::create([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
            ]);
            // La cuenta la crea la empresa: el correo se da por verificado.
            $usuario->forceFill(['email_verified_at' => now()])->save();

            return $usuario->assignRole($datos['rol']);
        });

        return redirect()
            ->route('usuarios.index')
            ->with('status', "Cuenta de {$usuario->name} creada. Ya puede ingresar con {$usuario->email}.");
    }

    public function edit(User $usuario): View
    {
        return view('usuarios.edit', compact('usuario'));
    }

    public function update(UsuarioRequest $request, User $usuario): RedirectResponse
    {
        $datos = $request->validated();
        $esUnoMismo = $usuario->is($request->user());

        // El gerente no se quita su propio rol (se quedaría sin acceso a esta pantalla).
        if ($esUnoMismo && $datos['rol'] !== 'Gerente') {
            return back()->withInput()->withErrors(['rol' => 'No puedes quitarte el rol de Gerente.']);
        }

        $cambiaAcceso = $datos['email'] !== $usuario->email
            || filled($datos['password'] ?? null)
            || ! $usuario->hasRole($datos['rol']);

        DB::transaction(function () use ($usuario, $datos) {
            $usuario->fill(['name' => $datos['name'], 'email' => $datos['email']]);
            if (filled($datos['password'] ?? null)) {
                $usuario->password = $datos['password'];
            }
            $usuario->save();
            $usuario->syncRoles([$datos['rol']]);
        });

        // Con correo, contraseña o rol nuevos se cierran las sesiones abiertas en la app.
        if ($cambiaAcceso) {
            $usuario->tokens()->delete();
        }

        return redirect()
            ->route('usuarios.index')
            ->with('status', "Cuenta de {$usuario->name} actualizada.");
    }

    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        if ($usuario->is($request->user())) {
            return back()->with('warning', 'No puedes eliminar tu propia cuenta.');
        }

        if ($usuario->tieneHistorial()) {
            return back()->with('warning', 'No se puede eliminar: la cuenta tiene visitas, citas o muestras registradas. Cámbiale la contraseña para impedir el acceso.');
        }

        DB::transaction(function () use ($usuario) {
            $usuario->tokens()->delete();
            $usuario->inventario()->delete();
            $usuario->syncRoles([]);
            $usuario->delete();
        });

        return redirect()
            ->route('usuarios.index')
            ->with('status', "Cuenta de {$usuario->name} eliminada.");
    }
}
