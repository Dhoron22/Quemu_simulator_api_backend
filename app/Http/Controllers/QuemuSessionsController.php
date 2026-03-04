<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreQuemuSessionRequest;
use App\Models\quemu_sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class QuemuSessionsController extends Controller
{
    /**
     * Listar todas las sesiones del ususario autenticado
     * GET / api/sessions.
     */
    public function index(Request $request): JsonResponse
    {
        $sessions =  quemu_sessions::forUser(Auth::id())->with(['user'])->latest()->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Crear una nueva sesion QUEMU
     * POST/api/sessions.
     */
    public function store(StoreQuemuSessionRequest $request): JsonResponse
    {
        try {
            //Los datos ya vienen validados desde el FormRequest
            $validated = $request->validate();

            //Crear la sesion
            $session = quemu_sessions::create($validated);

            //Log de auditoria
            Log::info('QUEMU session created', [
                'session_id' => $session->id,
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sesion QUEMU creada exitosamente',
                'data' => $session->load('user'),
            ], 201);
        }catch(\Exception $e){
            Log::error('Failed to created QUEMU session', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success'=> false,
                'message' => 'Error al crear la sesion',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $session = quemu_sessions::forUser(Auth::id())->with(['user', 'metrics', 'events'])->findOrFail($id);

            //Agregar estadisticas
            $statistics = $session->getStatistics();

            return response()->json([
                'success' => true,
                'data' => $session,
                'statistics' => $statistics,
            ]);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){
            return response()->json([
                'success' => false,
                'menssage' => 'Sesion no encontrada o no tiene acceso',
            ], 404);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(quemu_sessions $quemu_sessions)
    {
        //
    }

    /**
     * Actualizar una sesion
     * PUT/api/session/{id}.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try{
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            //Validacion simple para update
            $validated = $request->validated([
                'qemu_config' => 'sometimes|array',
                'qemu_config.memory_mb' => 'sometimes|integer|min:128|max:65536',
                'qemu_config.cpu_cores' => 'sometimes|integer|min:1|max:32',
            ]);

            $session->update($validated);

            Log::info('QUEMU session update', [
                'session_id' => $session->id,
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sesion actualizada exitosamente',
                'data' => $session->fresh(),
            ]);
        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){
            return response()->json([
                'seccess' => false,
                'message' => 'Sesion no encontrada o no tienes acceso',
            ], 404);
        }catch(\Exception $e){
            return response()->json([
                'success' => false,
                'menssage' => 'Error al actualzar la sesion',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Eliminar Sesion
     * DELETE/api/sessions/{id}.
     */
    public function destroy(string $id): JsonResponse
    {
        try{
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            //Verificar que no este corriendo
            if(!$session->canBeDeleted()){
                return response()->json([
                    'seccess' => false,
                    'message' => 'No se puede elminar una sesoin en ejecucion.Detener la sesion primero',
                ], 404);
            }

            $session->delete();

            Log::info('QUEMU session deleted', [
                'success_id' => $id,
                'user_id' => Auth::id(),
            ]);
            return response()->json([
                'success' => true,
                'message' => 'Sesion eliminada exitosamente',
            ]);
        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){
            return response()->json([
                'success' => false,
                'message' => 'Sesion no encontrada o no tiene acceso',
            ], 404);
        }
    }

    //CONTROL DE QUEMU

    /**
     * Iniciar QUEMU
     * POST/api/sessions/{id}/start
     */
    public function start(string $id): JsonResponse
    {
        try{
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            //Verificar que no este ya corriendo
            if($session->is_running){
                return response()->json([
                    'success' =>false,
                    'message' => 'La sesion ya esta en ejecucion',
                ], 404);
            }

            //Configuracion de QUEMU
            $config = $session->quemu_config ?? [];
            $memoryMb = $config['memory_mb'] ?? 512;
            $cpuCores = $config['cpu_cores'] ?? 1;
            $kernelPath = $config['kernel_path'] ?? storage_path('kernel/default-kernel.img');

            //Comando QUEMU
            $process = new Process([
                'quemu-system-x86_64',
                '-m', $memoryMb,
                '-smp', $cpuCores,
                '-kernel', $kernelPath,
                '-serial', 'pty',
                '-nographic',
                '-daemonize',
            ]);

            //Iniciar el proceso
            $process->start();

            //Esperar un momento para que se genere el PTY
            sleep(1);

            //Obtener el PID
            $pid = $process->getPid();

            //Leer el output para obtener el puerto serial
            $output = $process->getOutput();
            preg_match('/\/dev\/pts\/\d+/', $output, $matches);
            $serialPort = $matches[0] ?? null;

            //Actualizar la sesion
            $session->markAsStarted($pid, $serialPort);

            Log::info('QUEMU session started', [
                'session_id' => $session->id,
                'pid' => $pid,
                'serial_port' => $serialPort,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sesion QUEMU iniciada exitosamente',
                'data' => [
                    'session' => $session->fresh(),
                    'pid' => $pid,
                    'serial_port' => $serialPort,
                ],
            ]);
        }catch(ProcessFailedException $e){
            Log::error('Failed to start QUEMU', [
                'session_id' => $id,
                'error' => $e->getMessage(),
            ]);

            $session->markAsError('Error al iniciar QUEMU: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al iniciar QUEMU',
                'error' => $e->getMessage(),
            ], 500);
        }catch(\Exception $e){
            return response()->json([
                'success' => false,
                'message' => 'Error inesperado',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Detener QEMU
     *
     * POST /api/sessions/{id}/stop
     */
    public function stop(string $id): JsonResponse
    {
        try {
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            // Verificar que esté corriendo
            if (!$session->is_running) {
                return response()->json([
                    'success' => false,
                    'message' => 'La sesión no está en ejecución',
                ], 400);
            }

            // Terminar el proceso QEMU
            if ($session->pid && posix_kill($session->pid, SIGTERM)) {
                $session->markAsStopped();

                Log::info('QEMU session stopped', [
                    'session_id' => $session->id,
                    'pid' => $session->pid,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Sesión QEMU detenida exitosamente',
                    'data' => $session->fresh(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No se pudo detener el proceso QEMU',
            ], 500);

        } catch (\Exception $e) {
            Log::error('Failed to stop QEMU', [
                'session_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al detener QEMU',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pausar QEMU
     *
     * POST /api/sessions/{id}/pause
     */
    public function pause(string $id): JsonResponse
    {
        try {
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            if (!$session->is_running) {
                return response()->json([
                    'success' => false,
                    'message' => 'La sesión no está en ejecución',
                ], 400);
            }

            // Enviar señal STOP
            if ($session->pid && posix_kill($session->pid, SIGSTOP)) {
                $session->update(['status' => quemu_sessions::STATUS_PAUSED]);

                return response()->json([
                    'success' => true,
                    'message' => 'Sesión pausada exitosamente',
                    'data' => $session->fresh(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No se pudo pausar el proceso',
            ], 500);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al pausar la sesión',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Reanudar QEMU
     *
     * POST /api/sessions/{id}/resume
     */
    public function resume(string $id): JsonResponse
    {
        try {
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            if ($session->status !== quemu_sessions::STATUS_PAUSED) {
                return response()->json([
                    'success' => false,
                    'message' => 'La sesión no está pausada',
                ], 400);
            }

            // Enviar señal CONT
            if ($session->pid && posix_kill($session->pid, SIGCONT)) {
                $session->update(['status' => quemu_sessions::STATUS_RUNNING]);

                return response()->json([
                    'success' => true,
                    'message' => 'Sesión reanudada exitosamente',
                    'data' => $session->fresh(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No se pudo reanudar el proceso',
            ], 500);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al reanudar la sesión',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtener estado de la sesión
     *
     * GET /api/sessions/{id}/status
     */
    public function status(string $id): JsonResponse
    {
        try {
            $session = quemu_sessions::forUser(Auth::id())->findOrFail($id);

            $isAlive = $session->process_is_alive;

            // Si el proceso murió pero la sesión dice que está corriendo
            if ($session->is_running && !$isAlive) {
                $session->markAsError('El proceso QEMU terminó inesperadamente');
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'session_id' => $session->id,
                    'status' => $session->status,
                    'is_running' => $session->is_running,
                    'process_alive' => $isAlive,
                    'pid' => $session->pid,
                    'serial_port' => $session->serial_port,
                    'uptime_seconds' => $session->uptime_seconds,
                    'uptime_human' => $session->uptime_human,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el estado',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
