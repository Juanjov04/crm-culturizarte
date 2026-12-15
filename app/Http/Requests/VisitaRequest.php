<?php

namespace App\Http\Requests;

use App\Models\MuestraEntregada;
use App\Models\Visita;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de las visitas comerciales (RF-01) y de las muestras entregadas (RF-03).
 * Según el estado: agendar una cita (programada), registrar lo ocurrido en la
 * visita (realizada) o cancelar una cita (cancelada).
 * La usan tanto el panel web como la API de la app móvil.
 */
class VisitaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::reglas($this->all());
    }

    /**
     * Reglas compartidas por el formulario web, la API y la sincronización por
     * lotes de la app (Sprint 6), que valida cada visita del paquete por separado.
     */
    public static function reglas(array $datos): array
    {
        $offline = filter_var($datos['capturada_offline'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $estado = $datos['estado'] ?? Visita::REALIZADA;

        $reglas = [
            'uuid_offline' => [$estado === Visita::CANCELADA ? 'required' : 'nullable', 'uuid'],
            'capturada_offline' => ['sometimes', 'boolean'],
            'estado' => ['sometimes', Rule::in(Visita::ESTADOS)],
        ];

        // Cancelar una cita solo necesita su identificador y el motivo.
        if ($estado === Visita::CANCELADA) {
            return $reglas + ['motivo_cancelacion' => ['required', 'string', 'max:500']];
        }

        $reglas += [
            'institucion_id' => [
                'required', 'integer',
                Rule::exists('institucions', 'id')->where('activo', true),
            ],
            // El docente es obligatorio y debe pertenecer a la institución seleccionada.
            'docente_id' => [
                'required', 'integer',
                Rule::exists('docentes', 'id')->where('institucion_id', (int) ($datos['institucion_id'] ?? 0)),
            ],
        ];

        // Observación del jurado: una cita nueva nunca puede quedar con fecha u hora
        // anteriores al momento de agendarla (margen de unos minutos por el llenado).
        // Agendada sin conexión, se acepta al sincronizar hasta DIAS_OFFLINE días después.
        if ($estado === Visita::PROGRAMADA) {
            return $reglas + [
                'fecha_visita' => [
                    'required', 'date',
                    'after_or_equal:'.($offline
                        ? now()->subDays(Visita::DIAS_OFFLINE)
                        : now()->subMinutes(Visita::MARGEN_FECHA_MINUTOS))->toDateTimeString(),
                    'before_or_equal:'.now()->addDays(Visita::MAX_DIAS_FUTURO)->toDateTimeString(),
                ],
            ];
        }

        // Visita realizada: se registra lo que ocurrió, con la fecha y hora del registro
        // (o la del teléfono si se registró sin conexión, hasta DIAS_OFFLINE días antes).
        return $reglas + [
            'fecha_visita' => [
                $offline ? 'required' : 'nullable', 'date',
                'after_or_equal:'.($offline
                    ? now()->subDays(Visita::DIAS_OFFLINE)
                    : now()->subMinutes(Visita::MARGEN_FECHA_MINUTOS))->toDateTimeString(),
                'before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            ],
            'nivel_interes' => ['required', Rule::in(Visita::NIVELES_INTERES)],
            'estado_adopcion' => ['required', Rule::in(Visita::ESTADOS_ADOPCION)],
            // Todos los campos del registro de la visita son obligatorios.
            'acuerdos' => ['required', 'string', 'max:2000'],
            'observaciones' => ['required', 'string', 'max:2000'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],

            // Sprint 5 (RF-03): muestras entregadas al docente en la visita.
            'muestras' => ['nullable', 'array', 'max:20'],
            'muestras.*.producto_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('productos', 'id')->where('activo', true),
            ],
            // Solo hay libros físicos; el campo es opcional para versiones anteriores de la app.
            'muestras.*.formato' => ['sometimes', Rule::in(MuestraEntregada::FORMATOS)],
            'muestras.*.cantidad' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'institucion_id.exists' => 'La institución no existe o está inactiva.',
            'docente_id.exists' => 'El docente seleccionado no pertenece a la institución.',
            'fecha_visita.after_or_equal' => 'La fecha y hora no pueden ser anteriores al momento del registro.',
            'fecha_visita.required' => 'Indica la fecha y hora de la cita.',
            'fecha_visita.before_or_equal' => 'La fecha no es válida: una cita puede agendarse hasta un año adelante y una visita realizada se registra con la hora actual.',
            'motivo_cancelacion.required' => 'Indica por qué se cancela la cita.',
            'muestras.*.producto_id.exists' => 'El texto seleccionado no existe o no está disponible.',
            'muestras.*.producto_id.distinct' => 'El mismo texto se agregó más de una vez.',
        ];
    }

    public function attributes(): array
    {
        return [
            'institucion_id' => 'institución',
            'docente_id' => 'contacto',
            'fecha_visita' => 'fecha de la visita',
            'nivel_interes' => 'nivel de interés',
            'estado_adopcion' => 'estado del contacto frente a la adopción',
            'acuerdos' => 'acuerdos alcanzados',
            'motivo_cancelacion' => 'motivo de la cancelación',
            'muestras.*.producto_id' => 'texto escolar',
            'muestras.*.formato' => 'formato de la muestra',
            'muestras.*.cantidad' => 'cantidad',
        ];
    }
}
