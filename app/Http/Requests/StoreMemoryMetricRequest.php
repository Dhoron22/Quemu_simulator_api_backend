<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use App\Models\QuemuSessions;

class StoreMemoryMetricRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        //Verificar que la sesion existe y pertenece al usuario
        $sessionId = $this->input('session_id');
        if(!$sessionId){
            return false;
        }
        $session = QuemuSessions::find($sessionId);

        //Permitir si:
        //1. El ususario esta autenticado y es dueño de la sesion
        //2. O si viene del kernel(sin auth)-para permitir que el kernel envie datos
        return $session && ($session->user_id === Auth::id() || !Auth::check());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //ID de la sesion
            'session_id' => [
                'required',
                'integer',
                'exists:quemu_sessions,id'
                ],

            //Metricas de heap
            'heap_used' => [
                'required',
                'integer',
                'min:0'
            ],

            'heap_free' => [
                'required',
                'integer',
                'min:0'
            ],

            //Metricas de paginas
            'pages_allocated' => [
                'required',
                'integer',
                'min:0'
            ],

            'pages_free' => [
                'required',
                'integer',
                'min:0'
            ],

            //Timestamp del kernel
            'measured_at' => [
                'nullable',
                'date_format:Y-m-d H:i:s.v' //Formato con milisegundos
            ],
        ];
    }

    /**
     * Mensajes de error personalizados
     */
    public function messages(): array
    {
        return [
            'session_id.required' => 'El ID de sesion es obligatorio',
            'session_id.exist' => 'La sesion especificada no existe',

            'heap_used.required' => 'El valor de heap usado es obligatorio',
            'heap_used.integer' => 'El heap usado debe ser un numero entero',
            'heap_used.min' => 'El heap no puede ser negativo',

            'heap_free.required' => 'El valor de heap libre es obligatorio',
            'heap_free.integer' => 'El heap debe ser un numero entero',
            'heap_free.min' => 'El heap no puede ser negativo',

            'pages_allocated.required' => 'El numero de paginas asignadas es obligatorio',
            'pages_allocated.integer' => 'Las paginas asignadas deben ser un numero entero',
            'pages_allocated.min' => 'Las paginas asignadas no pueden ser negativas',

            'pages_free.required' => 'El numero de paginas libres es oblgatorio',
            'pages_free.integer' => 'Las paginas libres deben ser un numero entero',
            'pages_free.min' => 'Las paginas libres no pueden ser negativas',

            'measured_at.date_format' => 'El formato de fecha debe ser: Y-m-d H:i:s.v (con milsegundos).',
        ];
    }

    /**
     * Nombres de atributos personalzados
     */
    public function attributes(): array
    {
        return [
            'session_id' => 'ID de sesión',
            'heap_used' => 'heap usado',
            'heap_free' => 'heap libre',
            'pages_allocated' => 'páginas asignadas',
            'pages_free' => 'páginas libres',
            'measured_at' => 'timestamp de medición',
        ];
    }

    /**
     * Preparar datos antes de la validacion
     */
    protected function prepareForValidation(): void
    {
        //Si no viene measured_at,usar timestamp actual
        if(!$this->has('measured_at')){
            $this->merge([
                'measured_at' => now()->format('Y-m-d H:i:s.v'),
            ]);
        }
    }

    /**
     * Configurar validador después de crearlo
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Validar que la sesión esté en estado 'running'
            $sessionId = $this->input('session_id');

            if ($sessionId) {
                $session = QuemuSessions::find($sessionId);

                if ($session && !$session->is_running) {
                    $validator->errors()->add(
                        'session_id',
                        'Solo se pueden enviar métricas de sesiones en ejecución.'
                    );
                }
            }

            // Validar que heap_used + heap_free sea consistente
            $heapUsed = $this->input('heap_used', 0);
            $heapFree = $this->input('heap_free', 0);
            $totalHeap = $heapUsed + $heapFree;

            // Verificar que el total no sea 0 (datos inválidos)
            if ($totalHeap === 0) {
                $validator->errors()->add(
                    'heap_used',
                    'La suma de heap usado y libre no puede ser cero.'
                );
            }

            // Validar que pages_allocated + pages_free sea consistente
            $pagesAllocated = $this->input('pages_allocated', 0);
            $pagesFree = $this->input('pages_free', 0);
            $totalPages = $pagesAllocated + $pagesFree;

            if ($totalPages === 0) {
                $validator->errors()->add(
                    'pages_allocated',
                    'La suma de páginas asignadas y libres no puede ser cero.'
                );
            }
        });
    }

    /**
     * Obtener datos validados con transformaciones
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Convertir measured_at a Carbon si existe
        if (isset($validated['measured_at'])) {
            $validated['measured_at'] = \Carbon\Carbon::parse($validated['measured_at']);
        }

        return $validated;
    }
}
