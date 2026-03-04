<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMemoryMetricRequest;
use App\Models\QuemuSessions;
use App\Models\MemoryMetric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MetricsController extends Controller
{
    //RECEPCION DE METRICAS (Desde el Kernel)
    /**
     * Recibir y almacenar metricas del kernel
     * POST/api/metrics
     * Este endpoint es llamado desde kernel via serial port
     */
    public function store(StoreMemoryMetricRequest $request): JsonResponse
    {
        try{
            //Los datos ya vienen valdados del FormRequest
            $validated = $request->validated();

            //Crear la metric
            $metric = MemoryMetric::create($validated);

            Log::info('Mmeory metric stored', [
                'metric_id' => $metric->id,
                'session_id' => $metric->session_id,
                'heap_usage_percent' => $metric->heap_usage_percent,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Metrica almacenada exitosamente',
                'data' => $metric,
            ], 201);
        }catch(\Exception $e){
            Log::error('Failed to store memory metric', [
                'error' => $e->getMessage(),
                'data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al almamacenar la metrica',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Leer metrcas del serial port y almacenarlas
     * POST/api/metrics/read-serial/{sessionId}
     * Este enpoind lee del puerto serial y guarda las metricas
     */
    public function readFromSerial(string $sessionId): JsonResponse
    {
        try{
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            //Verificar que la sesion este corriendo
            if(!$session->is_running){
                return response()->json([
                    'success' => false,
                    'message' => 'La sesion no esta en ejecucion',
                ], 400);
            }

            //Verificar que tenga puerto serial
            if(!$session->serial_port){
                return response()->json([
                    'success' => false,
                    'message' => 'La sesion no tiene puerto serial configurado',
                ], 400);
            }

            // Leer del puerto serial
            $serialData = $this->readSerialPort($session->serial_port);

            if (!$serialData) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay datos disponibles en el puerto serial',
                ], 404);
            }

            // Parsear JSON del kernel
            $data = json_decode($serialData, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos JSON inválidos desde el kernel',
                    'raw_data' => $serialData,
                ], 400);
            }

            // Agregar session_id
            $data['session_id'] = $session->id;

            // Crear la métrica
            $metric = MemoryMetric::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Métrica leída y almacenada desde serial',
                'data' => $metric,
            ], 201);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }catch(\Exception $e) {
            Log::error('Failed to read from serial', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al leer del puerto serial',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // ═══════════════════════════════════════════════
    // CONSULTA DE MÉTRICAS (Para el Frontend)
    // ═══════════════════════════════════════════════

    /**
     * Obtener métricas de una sesión
     *
     * GET /api/metrics/{sessionId}
     */
    public function index(Request $request, string $sessionId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            // Validar parámetros de consulta
            $validated = $request->validate([
                'limit' => 'nullable|integer|min:1|max:1000',
                'minutes' => 'nullable|integer|min:1|max:1440', // Máximo 24 horas
            ]);

            $limit = $validated['limit'] ?? 100;
            $minutes = $validated['minutes'] ?? null;

            // Query base
            $query = MemoryMetric::forSession($sessionId);

            // Filtrar por tiempo si se especifica
            if ($minutes) {
                $query->recent($minutes);
            }

            // Obtener métricas
            $metrics = $query->latest()
                            ->limit($limit)
                            ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'session' => $session,
                    'metrics' => $metrics,
                    'count' => $metrics->count(),
                ],
            ]);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Obtener la última métrica de una sesión
     *
     * GET /api/metrics/{sessionId}/latest
     */
    public function latest(string $sessionId): JsonResponse
    {
        try{
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $metric = MemoryMetric::forSession($sessionId)
                                  ->latest()
                                  ->first();

            if(!$metric) {
                return response()->json([
                    'success' => false,
                    'message' => 'No hay métricas disponibles para esta sesión',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'session' => $session,
                    'metric' => $metric,
                    'summary' => $metric->getSummary(),
                ],
            ]);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Obtener histórico de métricas para gráficos
     *
     * GET /api/metrics/{sessionId}/history
     */
    public function history(Request $request, string $sessionId): JsonResponse
    {
        try{
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $validated = $request->validate([
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'interval_minutes' => 'nullable|integer|in:1,5,10,30,60',
            ]);

            $startDate = $validated['start_date'] ?? now()->subHours(1);
            $endDate = $validated['end_date'] ?? now();
            $interval = $validated['interval_minutes'] ?? 1;

            // Obtener métricas en el rango
            $metrics = MemoryMetric::forSession($sessionId)
                                   ->between($startDate, $endDate)
                                   ->oldest()
                                   ->get();

            // Agrupar por intervalo si es necesario
            if($interval > 1) {
                $metrics = $this->groupByInterval($metrics, $interval);
            }

            // Formatear para gráficos
            $chartData = $metrics->map(function ($metric) {
                return [
                    'timestamp' => $metric->created_at->timestamp,
                    'heap_used_mb' => $metric->heap_used_mb,
                    'heap_free_mb' => $metric->heap_free_mb,
                    'heap_usage_percent' => $metric->heap_usage_percent,
                    'pages_allocated' => $metric->pages_allocated,
                    'pages_free' => $metric->pages_free,
                    'memory_status' => $metric->memory_status,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'session' => $session,
                    'session_id' => $sessionId,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'interval_minutes' => $interval,
                    'data_points' => $chartData->count(),
                    'metrics' => $chartData,
                ],
            ]);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Obtener estadísticas de memoria
     *
     * GET /api/metrics/{sessionId}/stats
     */
    public function statistics(string $sessionId): JsonResponse
    {
        try{
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $stats = [
                'total_metrics' => MemoryMetric::forSession($sessionId)->count(),
                'latest_metric' => MemoryMetric::forSession($sessionId)->latest()->first(),

                // Estadísticas de heap
                'heap' => [
                    'avg_used_mb' => MemoryMetric::forSession($sessionId)
                        ->avg('heap_used') / 1048576,
                    'max_used_mb' => MemoryMetric::forSession($sessionId)
                        ->max('heap_used') / 1048576,
                    'min_free_mb' => MemoryMetric::forSession($sessionId)
                        ->min('heap_free') / 1048576,
                ],

                // Estadísticas de páginas
                'pages' => [
                    'avg_allocated' => MemoryMetric::forSession($sessionId)
                        ->avg('pages_allocated'),
                    'max_allocated' => MemoryMetric::forSession($sessionId)
                        ->max('pages_allocated'),
                ],

                // Métricas críticas
                'critical_count' => MemoryMetric::forSession($sessionId)
                    ->heapAlmostFull(90)
                    ->count(),

                'low_memory_count' => MemoryMetric::forSession($sessionId)
                    ->lowHeapMemory(10)
                    ->count(),
            ];

            return response()->json([
                'success' => true,
                'session' => $session,
                'data' => $stats,
            ]);

        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }

    }

    // ═══════════════════════════════════════════════
    // MÉTODOS AUXILIARES
    // ═══════════════════════════════════════════════

    /**
     * Leer datos del puerto serial
     *
     * @param string $serialPort
     * @return string|null
     */
    private function readSerialPort(string $serialPort): ?string
    {
        try{
            // Verificar que el puerto existe
            if(!file_exists($serialPort)) {
                return null;
            }

            // Leer del puerto serial (no bloqueante)
            $handle = fopen($serialPort, 'r');

            if(!$handle) {
                return null;
            }

            // Configurar lectura no bloqueante
            stream_set_blocking($handle, false);

            // Leer una línea (el kernel envía JSON por línea)
            $data = fgets($handle);

            fclose($handle);

            return $data ? trim($data) : null;

        }catch(\Exception $e) {
            Log::error('Failed to read serial port', [
                'port' => $serialPort,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Agrupar métricas por intervalo de tiempo
     *
     * @param \Illuminate\Support\Collection $metrics
     * @param int $intervalMinutes
     * @return \Illuminate\Support\Collection
     */
    private function groupByInterval($metrics, int $intervalMinutes)
    {
        return $metrics->groupBy(function ($metric) use ($intervalMinutes) {
            // Agrupar por intervalos de tiempo
            $timestamp = $metric->created_at->timestamp;
            $interval = $intervalMinutes * 60;

            return floor($timestamp / $interval) * $interval;
        })->map(function ($group) {
            // Promediar los valores del grupo
            return [
                'created_at' => $group->first()->created_at,
                'heap_used' => $group->avg('heap_used'),
                'heap_free' => $group->avg('heap_free'),
                'pages_allocated' => $group->avg('pages_allocated'),
                'pages_free' => $group->avg('pages_free'),
            ];
        })->values();
    }
}
