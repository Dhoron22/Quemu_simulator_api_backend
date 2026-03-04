<?php

namespace App\Http\Controllers;

use App\Models\MemoryEvent;
use App\Models\QuemuSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class EventsController extends Controller
{
    // ═══════════════════════════════════════════════
    // RECEPCIÓN DE EVENTOS (Desde el Kernel)
    // ═══════════════════════════════════════════════

    /**
     * Recibir y almacenar un evento del kernel
     * POST /api/sessions/{sessionId}/events
     */
    public function store(Request $request, string $sessionId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $validated = $request->validate([
                'event_type'   => ['required', 'string', 'in:' . implode(',', MemoryEvent::getValidEventTypes())],
                'address'      => ['required', 'integer', 'min:0'],
                'size'         => ['nullable', 'integer', 'min:0'],
                'process_name' => ['nullable', 'string', 'max:100'],
                'process_id'   => ['nullable', 'integer', 'min:1'],
                'severity'     => ['sometimes', 'string', 'in:' . implode(',', MemoryEvent::getValidSeverities())],
                'occurred_at'  => ['nullable', 'date_format:Y-m-d H:i:s.v'],
                'metadata'     => ['nullable', 'array'],
            ]);

            // Inyectar session_id y defaults
            $validated['session_id']  = $session->id;
            $validated['severity']    = $validated['severity'] ?? MemoryEvent::SEVERITY_INFO;
            $validated['occurred_at'] = $validated['occurred_at'] ?? now()->format('Y-m-d H:i:s.v');

            $event = MemoryEvent::create($validated);

            Log::info('Memory event stored', [
                'event_id'   => $event->id,
                'session_id' => $session->id,
                'event_type' => $event->event_type,
                'severity'   => $event->severity,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Evento almacenado exitosamente',
                'data'    => $event,
            ], 201);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos inválidos',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Failed to store memory event', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Error al almacenar el evento',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    // ═══════════════════════════════════════════════
    // CONSULTA DE EVENTOS (Para el Frontend)
    // ═══════════════════════════════════════════════

    /**
     * Listar eventos de una sesión con filtros
     * GET /api/sessions/{sessionId}/events
     */
    public function index(Request $request, string $sessionId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $validated = $request->validate([
                'event_type' => ['nullable', 'string', 'in:' . implode(',', MemoryEvent::getValidEventTypes())],
                'severity'   => ['nullable', 'string', 'in:' . implode(',', MemoryEvent::getValidSeverities())],
                'minutes'    => ['nullable', 'integer', 'min:1', 'max:1440'],
                'per_page'   => ['nullable', 'integer', 'min:1', 'max:500'],
            ]);

            $query = MemoryEvent::forSession($sessionId)->latest();

            // Filtros opcionales
            if (!empty($validated['event_type'])) {
                $query->ofType($validated['event_type']);
            }
            if (!empty($validated['severity'])) {
                $query->withSeverity($validated['severity']);
            }
            if (!empty($validated['minutes'])) {
                $query->recent($validated['minutes']);
            }

            $events = $query->paginate($validated['per_page'] ?? 50);

            return response()->json([
                'success' => true,
                'data'    => [
                    'session' => $session,
                    'events'  => $events,
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Detalle de un evento específico
     * GET /api/sessions/{sessionId}/events/{eventId}
     */
    public function show(string $sessionId, string $eventId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $event = MemoryEvent::forSession($sessionId)->findOrFail($eventId);

            return response()->json([
                'success' => true,
                'data'    => [
                    'session'   => $session,
                    'event'     => $event,
                    'summary'   => $event->getSummary(),
                    'backtrace' => $event->getBacktrace(),
                    'caller'    => $event->getCaller(),
                    'flags'     => $event->getFlags(),
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión o evento no encontrado',
            ], 404);
        }
    }

    /**
     * Resumen de eventos agrupados por tipo
     * GET /api/sessions/{sessionId}/events/summary
     */
    public function summary(string $sessionId): JsonResponse
    {
        try {
            QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $byType = MemoryEvent::forSession($sessionId)
                ->selectRaw('event_type, COUNT(*) as total, MAX(created_at) as last_seen')
                ->groupBy('event_type')
                ->orderByDesc('total')
                ->get();

            $bySeverity = MemoryEvent::forSession($sessionId)
                ->selectRaw('severity, COUNT(*) as total')
                ->groupBy('severity')
                ->orderByDesc('total')
                ->get();

            $totalMemoryAllocated = MemoryEvent::forSession($sessionId)
                ->whereIn('event_type', [
                    MemoryEvent::TYPE_KMALLOC,
                    MemoryEvent::TYPE_VMALLOC,
                    MemoryEvent::TYPE_PAGE_ALLOCATION,
                ])
                ->sum('size');

            $totalMemoryFreed = MemoryEvent::forSession($sessionId)
                ->whereIn('event_type', [
                    MemoryEvent::TYPE_KFREE,
                    MemoryEvent::TYPE_VFREE,
                    MemoryEvent::TYPE_PAGE_FREE,
                ])
                ->sum('size');

            return response()->json([
                'success' => true,
                'data'    => [
                    'session_id'             => $sessionId,
                    'total_events'           => MemoryEvent::forSession($sessionId)->count(),
                    'by_type'                => $byType,
                    'by_severity'            => $bySeverity,
                    'total_memory_allocated' => $totalMemoryAllocated,
                    'total_memory_freed'     => $totalMemoryFreed,
                    'memory_balance_bytes'   => $totalMemoryAllocated - $totalMemoryFreed,
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Solo eventos críticos y errores
     * GET /api/sessions/{sessionId}/events/critical
     */
    public function critical(string $sessionId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            $events = MemoryEvent::forSession($sessionId)
                ->errors()
                ->latest()
                ->paginate(50);

            return response()->json([
                'success' => true,
                'data'    => [
                    'session' => $session,
                    'events'  => $events,
                    'count'   => $events->total(),
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    /**
     * Candidatos a memory leak (kmalloc sin kfree correspondiente)
     * GET /api/sessions/{sessionId}/events/leaks
     */
    public function leaks(string $sessionId): JsonResponse
    {
        try {
            $session = QuemuSessions::forUser(Auth::id())->findOrFail($sessionId);

            // Direcciones que fueron allocadas pero nunca liberadas
            $allocations = MemoryEvent::forSession($sessionId)
                ->whereIn('event_type', [MemoryEvent::TYPE_KMALLOC, MemoryEvent::TYPE_VMALLOC])
                ->pluck('address')
                ->toArray();

            $frees = MemoryEvent::forSession($sessionId)
                ->whereIn('event_type', [MemoryEvent::TYPE_KFREE, MemoryEvent::TYPE_VFREE])
                ->pluck('address')
                ->toArray();

            $leakAddresses = array_diff($allocations, $frees);

            $leaks = MemoryEvent::forSession($sessionId)
                ->whereIn('address', $leakAddresses)
                ->whereIn('event_type', [MemoryEvent::TYPE_KMALLOC, MemoryEvent::TYPE_VMALLOC])
                ->latest()
                ->get();

            $totalLeakedBytes = $leaks->sum('size');

            return response()->json([
                'success' => true,
                'data'    => [
                    'session'            => $session,
                    'leak_count'         => $leaks->count(),
                    'total_leaked_bytes' => $totalLeakedBytes,
                    'total_leaked_human' => $this->formatBytes($totalLeakedBytes),
                    'leaks'              => $leaks->map->getSummary(),
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada o no tienes acceso',
            ], 404);
        }
    }

    // ═══════════════════════════════════════════════
    // MÉTODOS AUXILIARES
    // ═══════════════════════════════════════════════

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)   return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)      return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
