<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visita extends Model
{
    public const NIVELES_INTERES = ['bajo', 'medio', 'alto'];

    public const ESTADOS_ADOPCION = ['prospecto', 'interesado', 'adoptado', 'desertado'];

    /**
     * Seguimiento de la visita (observación del jurado, TITA2):
     * programada = cita pendiente; realizada = visita hecha y registrada; cancelada = no se hizo.
     */
    public const PROGRAMADA = 'programada';

    public const REALIZADA = 'realizada';

    public const CANCELADA = 'cancelada';

    public const ESTADOS = [self::PROGRAMADA, self::REALIZADA, self::CANCELADA];

    /** Minutos de margen hacia atrás para la fecha de la visita (tiempo de llenado). */
    public const MARGEN_FECHA_MINUTOS = 15;

    /** Días que puede esperar una visita registrada sin conexión para sincronizarse (Sprint 6). */
    public const DIAS_OFFLINE = 7;

    /** Hasta cuántos días hacia el futuro puede programarse una cita. */
    public const MAX_DIAS_FUTURO = 365;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha_visita' => 'datetime',
            'fecha_programada' => 'datetime',
            'realizada_en' => 'datetime',
            'sincronizada_en' => 'datetime',
            'capturada_offline' => 'boolean',
            'latitud' => 'float',
            'longitud' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institucion(): BelongsTo
    {
        return $this->belongsTo(Institucion::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function muestrasEntregadas(): HasMany
    {
        return $this->hasMany(MuestraEntregada::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }

    public function scopeRealizadas(Builder $query): Builder
    {
        return $query->where('estado', self::REALIZADA);
    }

    public function scopeProgramadas(Builder $query): Builder
    {
        return $query->where('estado', self::PROGRAMADA);
    }

    public function esProgramada(): bool
    {
        return $this->estado === self::PROGRAMADA;
    }

    /** Cita que no se realizó ni se canceló y cuya fecha ya pasó. */
    public function estaVencida(): bool
    {
        return $this->esProgramada() && $this->fecha_visita->isPast();
    }

    /** Estado para mostrar: las citas atrasadas aparecen como "vencida". */
    public function getEstadoSeguimientoAttribute(): string
    {
        return $this->estaVencida() ? 'vencida' : $this->estado;
    }
}
