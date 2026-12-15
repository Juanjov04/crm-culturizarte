<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Models\Visita;
use App\Rules\CedulaEcuatoriana;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * RF-05: un docente debe estar asociado a una institución activa.
     */
    public function rules(): array
    {
        $docente = $this->route('docente');

        return [
            'institucion_id' => [
                'required',
                Rule::exists('institucions', 'id')->where('activo', true),
            ],
            'nombres' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:100'],
            // Observación del jurado (TITA2): la cédula no es obligatoria porque los
            // docentes no siempre la entregan; si se escribe, debe ser ecuatoriana válida.
            'cedula' => [
                'nullable', 'digits:10', new CedulaEcuatoriana(),
                Rule::unique('docentes', 'cedula')->ignore($docente?->id),
            ],
            'email' => ['required', 'email', 'max:255'],
            'telefono' => ['required', 'regex:/^[0-9]{9,10}$/'],
            'area_asignatura' => ['required', 'string', 'max:100'],
        ] + ($docente ? [] : [
            // Observación del jurado (TITA2): al registrar el docente se genera su
            // primera cita para el asesor asignado, que solo debe confirmarla.
            'asesor_id' => [
                'required', 'integer',
                Rule::exists('model_has_roles', 'model_id')->where(fn ($q) => $q
                    ->where('model_type', User::class)
                    ->whereIn('role_id', fn ($r) => $r->select('id')->from('roles')->where('name', 'Asesor'))),
            ],
            'fecha_cita' => [
                'required', 'date',
                'after_or_equal:'.now()->subMinutes(Visita::MARGEN_FECHA_MINUTOS)->toDateTimeString(),
                'before_or_equal:'.now()->addDays(Visita::MAX_DIAS_FUTURO)->toDateTimeString(),
            ],
        ]);
    }

    public function messages(): array
    {
        return [
            'institucion_id.exists' => 'El contacto debe asignarse a una institución activa.',
            'cedula.unique' => 'Ya existe un contacto con esta cédula.',
            'cedula.digits' => 'La cédula debe tener 10 números, sin letras ni símbolos.',
            'telefono.regex' => 'El teléfono debe tener 9 o 10 números (fijo o celular), sin letras ni símbolos.',
            'asesor_id.exists' => 'Seleccione un asesor comercial.',
            'fecha_cita.after_or_equal' => 'La cita no puede quedar con fecha u hora anteriores a este momento.',
        ];
    }

    public function attributes(): array
    {
        return [
            'institucion_id' => 'institución',
            'area_asignatura' => 'área / asignatura',
            'cedula' => 'cédula',
            'telefono' => 'teléfono',
            'asesor_id' => 'asesor',
            'fecha_cita' => 'fecha y hora de la primera cita',
            'email' => 'correo',
        ];
    }
}
