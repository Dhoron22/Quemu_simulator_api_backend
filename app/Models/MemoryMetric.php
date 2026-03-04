<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemoryMetric extends Model
{
    use HasFactory;

    /**
     * Nombre de la tabla
     */
    protected $table = 'memory_metrics';

    /**
     * Campos que se pueden asignar masivamente
     */
    protected $fillable = [
        'session_id',
        'heap_used',
        'heap_free',
        'pages_allocated',
        'pages_free',
        'measured_at',
    ];

    /**
     * Campos que NO se pueden asignar masivamente
     */
    protected $guarded = [
        'id',
    ];

    /**
     * Convertit tipos de datos automaticamente
     */
    protected $casts = [
        'session_id' => 'integer',
        'heap_used' => 'integer',
        'heap_free' => 'integer',
        'pages_allocated' => 'integer',
        'pages_free' => 'integer',
        'measured_at' => 'datetime',
        'created_at' => 'datetime',
        'update_at' => 'datetime',
    ];

    const BYTES_PER_KB = 1024;
    const BYTES_PER_MB = 1048576; //1024*1024
    const BYTES_PER_GB = 1073741824; //1024*1024*1024
    const DEFAULT_PAGE_SIZE = 4096; //4KB por pagina

    /**
     * Una metrica pertenece a una sesion QUEMU
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(QuemuSessions::class, 'session_id');
    }

    /**
     * Scope: Metricas de una sesion especifica
     *
     * Uso: MemoryMetric::forSession(1)->get()
     */
    public function scopeForSession($query, int $sessionId)
    {
        return $query->where('session_id', $sessionId);
    }

    /**
     * Scope: Metricas recientes (ultimos N minutos)
     *
     * Uso: MemoryMetric::recent(5)->get()
     */
    public function scopeRecent($query, int $minutes =5)
    {
        return $query->where('created_at', '>=', now()->subMinutes($minutes));
    }

    /**
     * Scope: Metricas entre dos fechas
     *
     * Uso: MemoryMetric::between($start, $end)->get();
     */
    public function scopeBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Scope:Metricas del dia de hoy
     *
     * Uso: MemoryMetric::today()->get();
     */
    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    /**
     * Scope:Metricas con heap casi lleno (>90% usado)
     *
     * Uso: MemoryMetric::heapAlmostFull()->get();
     */
    public function scopeHeapAlmostFull($query, int $threshold = 90)
    {
        return $query->whereRaw('(heap_used * 100 / (heap_used + heap_free)) >= ?', [$threshold]);
    }

    /**
     * Scope: Metricas con poco heap libre (<10%)
     *
     * Uso: MemoryMetric::lowHeapMemory()->get();
     */
    public function scopeLowHeapMemory($query, int $threshold = 10)
    {
        return $query->whereRaw('(heap_free * 100 / (heap_used + heap_free)) <= ?', [$threshold]);
    }

    /**
     * Scope: Ordenar por mas recientes
     *
     * Uso: MemoryMetric::latest()->get();
     */
    public function scopeOldest($query)
    {
        return $query->orderBy('created_at','asc');
    }
    //ACCESSORS (Getters - Campos Virtuales)

    /**
     * Accessor: Memoria total del heap
     *
     * Uso: $metric->total_memory
     * Retorna: int (bytes)
     */
    public function getTotalMemoryAttribute(): int
    {
        return $this->heap_used + $this->heap_free;
    }

    /**
     * Accessor: Porcentaje de uso del heap
     *
     * Uso: $metric->heap_usage_percent
     * Retorna: float (0-100)
     */
    public function getHeapUsagePercentAttribute(): float
    {
        $total = $this->total_memory;

        if ($total === 0){
            return 0.0;
        }
        return round(($this->heap_used / $total) * 100, 2);
    }

    /**
     * Accessor: Heap usado en KB
     *
     * Usa: $metric->heap_used_kb
     */
    public function getHeapUsedKbAttribute(): float
    {
        return round($this->heap_used / self::BYTES_PER_KB, 2);
    }

    /**
     * Accessor: Heap usado en MB
     *
     * Uso: $metric->heap_used_mb
     */
    public function getHeapUsedMbAttribute(): float
    {
        return round($this->heap_used / self::BYTES_PER_MB, 2);
    }

    /**
     * Accessor: Heap usado en GB
     *
     * Uso: $metric->heap_used_gb
     */
    public function getHeapUsedGbAttribute(): float
    {
        return round($this->heap_used / self::BYTES_PER_GB, 2);
    }

    /**
     * Accessor: Heap libre en MB
     *
     * Uso: $metric->heap_free_mb
     */
    public function getHeapFreeMbAttribute(): float
    {
        return round($this->heap_free / self::BYTES_PER_MB, 2);
    }

    /**
     * Accesor: Memoria total en formato legible
     *
     * Uso: $metric->total_memory_human
     * Retorna: "512 MB", "2.5 GB",etc
     */
    public function getTotalMemoryHumanAttribute(): string
    {
        return $this->formatBytes($this->total_memory);
    }

    /**
     * Accessor: Heap libre en formato legible
     *
     * Uso: $metric->heap_free_human
     */
    public function getHeapFreeHumanAttribute(): string
    {
        return $this->formatBytes($this->heap_free);
    }

    /**
     * Accessor: Porcentaje de paginas asignadas
     *
     * Uso: $metric->pages_usage_percent
     */
    public function getPagesUsagePercentAttribute(): float
    {
        $total = $this->total_pages;
        if($total === 0){
            return 0.0;
        }
        return round(($this->pages_allocated / $total) * 100, 2);
    }

    /**
     * Accessor: Memoria de paginas asignadas en bytes
     *
     * Uso: $metric->pages_allocated_bytes
     */
    public function getPagesAllocatedBytesAttribute(): int
    {
        return $this->pages_allocated * self::DEFAULT_PAGE_SIZE;
    }

    /**
     * Accessor: Estado de la Memoria (healthy, warning, critical)
     *
     * Uso: $metric->memory_status
     */
    public function getMemoryStatusAttribute(): string
    {
        $usage = $this->heap_usage_percent;
        if($usage <70){
            return 'healthy';
        }elseif($usage < 90){
            return 'warning';
        }else{
            return 'critical';
        }
    }

    /**
     * Accessor:Badge de color para el estado
     *
     * Uso: $metric->status_badge
     * Retorna: 'success', 'warning', 'danger'
     */
    public function getStatusBadgeAttribute(): string
    {
        return match($this->memory_status){
            'healthy' => 'success',
            'warning' => 'warning',
            'critical' => 'danger',
            default => 'secondary',
        };
    }

    /**
     * Accessor: Verificar s la memoria esta critica
     *
     * Uso: $metric->is_critical
     */
    public function getIsCriticalAttribute(): bool
    {
        return $this->memory_status === 'critical';
    }

    /**
     * Accessor: Fragmentacion estimada (simple)
     *
     * Uso: $metric->fragmentacion_estimate
     * Retorna: float (0-100)
     * Nota: Esta es una estimacion simple. Para calculo real necestaria analizar los bloques de memoria individuales
     */
    public function getFragmentationEstimateAttribute(): float
    {
        //Heuristica simple: Si hay mucho heap libre pero pocas paginas libres probablemente hay fragmentacion
        $heapFreePercent = ($this->heap_free / $this->total_memory) * 100;
        $pagesFreePercent = $this->pages_usage_percent;

        //Si el heap libre es alto pero las paginas estan muy usadas = fragmentacion
        $fragmentation = max(0, $pagesFreePercent - $heapFreePercent);

        return round($fragmentation, 2);
    }

    //MUTATORS (Setters - Transformar al guardar)

    /**
     * Mutator: Validar que heap_used sea positivo
     */
    public function setHeapUsedAttribute($value): void
    {
        $this->attributes['heap_used'] = max(0, $value);
    }

    /**
     * Mutator: Validar que heap_free sea positivo
     */
    public function setPagesAllocatedAttribute($value): void
    {
        $this->attributes['pages_allocated'] = max(0,$value);
    }

    /**
     * Mutator: Validar que pages_free sea positivo
     */
    public function setPagesFreeAttribute($value): void
    {
        $this->attributes['pages_free'] = max(0, $value);
    }

    //METODOS PERSONALIZADOS

    /**
     * Formatear bytes a formato legible
     *
     * @param int $bytes
     * @return string
     */
    private function formatBytes(int $bytes): string
    {
        if($bytes >= self::BYTES_PER_GB){
            return round($bytes / self::BYTES_PER_GB, 2) . 'GB';
        }elseif($bytes >= self::BYTES_PER_MB){
            return round($bytes / self::BYTES_PER_MB, 2) . 'MB';
        }elseif($bytes >= self::BYTES_PER_KB){
            return round($bytes / self::BYTES_PER_KB, 2) . 'KB';
        }else{
            return $bytes . 'B';
        }
    }

    /**
     * Comparar con otra metrica
     *
     * @param MemoryMetric $other
     * @return array
     */
    public function compareWith(MemoryMetric $other): array
    {
        return [
            'heap_used_diff' => $this->heap_used - $other->heap_used,
            'heap_free_diff' => $this->heap_free - $other->heap_free,
            'pages_allocated_diff' => $this->pages_allocated - $other->pages_allocated,
            'pages_free_diff' => $this->pages_free - $other->pages_free,
            'usage_percent_diff' => $this->heap_usage_percent - $other->heap_usage_percent,
            'time_diff_seconds' => $this->created_at->diffInSeconds($other->created_at),
        ];
    }

    /**
     * Obtener resumen de la metrica
     *
     * @return array
     */
    public function getSummary(): array
    {
        return [
            'session_id' => $this->session_id,
            'total_memory' => $this->total_memory_human,
            'heap_used' => $this->heap_used_human,
            'heap_free' => $this->heap_free_human,
            'heap_usage_percent' => $this->heap_usage_percent . '%',
            'pages_allocated' => $this->pages_allocated,
            'pages_free' => $this->pages_free,
            'pages_usage_percent' => $this->pages_usage_percent . '%',
            'memory_status' => $this->memory_status,
            'measured_at' => $this->measured_at?->toDateTimeString() ?? $this->created_at->toDateTimeString(),
        ];
    }

    /**
     * Verificar si hay suficiente memoria disponible
     *
     * @param int $requiredBytes
     * @return bool
     */
    public function hasEnoughMemory(int $requiredBytes): bool
    {
        return $this->heap_free >= $requiredBytes;
    }

    /**
     * Estimar cuantas asignaciones mas se pueden hacer
     *
     * @param int $allocationSize tamaño promedio de asignacon en bytes
     * @return int
     */
    public function estmateRemainingAllocations(int $allocationSize): int
    {
        if($allocationSize <= 0){
            return 0;
        }
        return(int) floor($this->heap_free / $allocationSize);
    }


}
