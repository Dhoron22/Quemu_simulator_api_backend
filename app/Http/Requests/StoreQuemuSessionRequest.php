<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\QuemuSessions;
use Illuminate\Support\Facades\Auth;

class StoreQuemuSessionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Solo usuarios autenticados pueden crear sesiones
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //Estado inicial (opcional,default: 'stopped')
            'status' => [
                'sometimes',
                'string',
                'in:' . implode(',', QuemuSessions::getValidStatuses())
            ],

            //Configuracion de QUEMU(opcional)
            'quemu_config' => [
                'nullable',
                'array'
            ],

            //Configuraciones especficas dentro de quemu_config
            'quemu_config.memory_mb' => [
                'nullable',
                'integer',
                'min:128',
                'max:65536' // Maximo 64GB
            ],

            'quemu_config.cpu_cores' => [
                'nullable',
                'integer',
                'min:1',
                'max:32'
            ],

            'quemu_config.architecture' => [
                'nullable',
                'string',
                'in:x86_64, i386,arm,aarch64'
            ],

            'quemu_config.kernel_path' => [
                'nullable',
                'string',
                'max:500'
            ],

        ];
    }

    /**
     * Mensages de error persanlizasdos
     */
    public function messages(): array
    {
        return [
            'status.in' => 'El estado debe ser uno de los siguientes: ' . implode(', ', QuemuSessions::getValidStatuses()),
            'quemu_config.array' => 'La configuracoin de QUEMU debe ser un objeto JSON valido.',
            'quemu_config.memory_mb.min' => 'La memoria debe ser al menos 128 MB.',
            'quemu_config.memory_mb.max' => 'La memoria no puede exceder 64 GB (64536 MB)',
            'quemu_config.cpu_cores.min' => 'Debe haber al menos 1 CPU core.',
            'quemu_config.cpu_cores.max' => 'No se pueden asignar mas de 32 CPU cores.',
            'quemu_config.architecture.in' => 'La arquitectura debe ser: x86_64, i386, arm o aarch64.',
        ];
    }

    /**
     * Nombres de atributos personalizados (para mensajes de error)
     */
    public function attributes(): array
    {
        return [
            'status' => 'estado',
            'quemu_config' => 'configuracion QUEMU',
            'quemu_config.memory_mb' => 'memoria RAM',
            'quemu_config.cpu_cores' => 'nucleos de CPU',
            'quemu_config.architecture' => 'arquitectura',
            'quemu_cnofig.kernel_path' => 'ruta del kernel'
        ];
    }

    /**
     * Preparar datos antes de la validacion
     */
    protected function prepareForValidation(): void
    {
        //Asignar user_id automaticamente del usuario autenticado
        $this->merge([
            'user_id' => Auth::id(),
        ]);

        //Si no proporciona status, usar 'stopped'
        if(!$this->has('status')) {
            $this->merge([
                'status' => QuemuSessions::STATUS_STOPPED,
            ]);
        }
    }

    /**
     * Configurar validador despues de crearlo
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator){
            //Validacion personalizada: verificar que el usuaroi no tenga
            //demasiadas sesiones activas simultaneamente
            $activeSessionsCount = QuemuSessions::where('user_id', Auth::id())
                                                    ->active()
                                                    ->count();
            if($activeSessionsCount >=5){
                $validator->errors()->add(
                    'sessions',
                    'No puedes tener mas de 5 sesiones activas al mismo tiempo.'
                );
            }
        });
    }

    /**
     * Obtener datos validados con valores por defecto
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Agregar valores por defecto para quemu_config s no existen
        if(isset($validated['quemu_config'])) {
            $validated['quemu_config'] = array_merge([
                'memory_mb' => 512,
                'cpu_cores' => 1,
                'architecture' => 'x86_64',
            ], $validated['quemu_config']);
        }
        return $validated;
    }


}
