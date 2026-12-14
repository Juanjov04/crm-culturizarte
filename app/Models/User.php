<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasRoles;
    use Notifiable;

    /** Roles del CRM que se pueden asignar a una cuenta. */
    public const ROLES = ['Administrador', 'Gerente', 'Asesor'];

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function visitas(): HasMany
    {
        return $this->hasMany(Visita::class);
    }

    public function inventario(): HasMany
    {
        return $this->hasMany(InventarioAsesor::class);
    }

    public function esAdministrador(): bool
    {
        return $this->hasRole('Administrador');
    }

    /**
     * Administrador y Gerente ven la gestión de todos los asesores (RF-04);
     * el asesor solo la suya.
     */
    public function veTodo(): bool
    {
        return $this->hasAnyRole(['Administrador', 'Gerente']);
    }

    /**
     * La cuenta tiene registros asociados (visitas, citas que agendó, muestras en
     * su poder o asignaciones de stock); borrarla haría perder el historial.
     */
    public function tieneHistorial(): bool
    {
        return Visita::where('user_id', $this->id)->orWhere('creada_por', $this->id)->exists()
            || AsignacionStock::where('asesor_id', $this->id)->orWhere('asignado_por', $this->id)->exists()
            || $this->inventario()->where('cantidad', '>', 0)->exists();
    }
}
