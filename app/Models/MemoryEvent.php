<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemoryEvent extends Model
{
    use HasFactory;

    /**
     * Nombre de la tabla
     */
    protected $table = 'memory_events';

    /**
     * Campos que se pueden asignar masivamente
     */
    protected $fillable = [
        'session_id',
        'event_type',
        'address',
        'size',
        'process_name',
        'process_id',
        'severity',
        'occurred_at',
        'metadata',
    ];

    /**
     * Campos que nos se pueden asignar masivamente
     */
    protected $guarded = [
        'id',
    ];

    /**
     * Cast (Conversion automatica de tipos)
     */
    protected $casts =[
        'session_id' => 'integer',
        'address' => 'string',
        'size' => 'integer',
        'process_id' => 'integer',
        'metadata' => 'array', //JSON -> Array automaticamente
        'occurred_at' => 'datetime', //String->Carbon
        'created_at' => 'datetime',
        'update_at' => 'datetime',
    ];

    //Constantes: Tipos de Eventos
    const TYPE_KMALLOC = 'kmalloc';
    const TYPE_KFREE = 'kfree';
    const TYPE_PAGE_FAULT = 'page_fault';
    const TYPE_VMALLOC = 'vmalloc';
    const TYPE_VFREE = 'vfree';
    const TYPE_OOM = 'oom';
    const TYPE_PAGE_ALLOCATION = 'page_allocation';
    const TYPE_PAGE_FREE = 'page_free';
    const TYPE_TLB_MISS = 'tlb_miss';

    //Severidades
    const SEVERITY_INFO = 'info';
    const SEVERITY_WARNING = 'warning';
    const SEVERITY_ERROR = 'error';
    const SEVERITY_CRITICAL = 'critical';

    /**
     * Tipos de eventos validos
     */
    public static function getValidEventTypes(): array
    {
        return [
            self::TYPE_KMALLOC,
            self::TYPE_KFREE,
            self::TYPE_PAGE_FAULT,
            self::TYPE_VMALLOC,
            self::TYPE_VFREE,
            self::TYPE_OOM,
            self::TYPE_PAGE_ALLOCATION,
            self::TYPE_PAGE_FREE,
            self::TYPE_TLB_MISS,
        ];
    }

    /**
     * Severidades validas
     */
    public static function getValidSeverities(): array
    {
        return [
            self::SEVERITY_INFO,
            self::SEVERITY_WARNING,
            self::SEVERITY_ERROR,
            self::SEVERITY_CRITICAL,
        ];
    }

    //RELACIONES
    /**
     * Un evento pertenece a una seson de QUEMU
     */

    public function session(): BelongsTo
    {
        return $this->belongsTo(QuemuSessions::class, 'session_id');
    }

    //SCOPES (Query Helpers)

    /**
     * Scope:Eventos de una sesion especifica
     *
     * Uso: MemoryEvent::forSession(1)->get();
     */
    public function scopeForSession($query, int $sessionId)
    {
        return $query->where('session_id', $sessionId);
    }

    /**
     * Scope:Eventos de un tipo especifico
     *
     * Uso: MemoryEvent::ofType('kmalloc)->get();
     */
    public function scopeOfType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    /**
     * Scope: Eventos de tipo kmalloc
     *
     * Uso: MemoryEvent::kmalloc()->get();
     */
    public function scopeKmalloc($query)
    {
        return $query->where('event_type', self::TYPE_KMALLOC);
    }

    /**
     * Scope: Eventos de tipos kfree
     *
     * Uso: MemoryEvent::kfree()->get();
     */
    public function scopeKfree($query)
    {
        return $query->where('event_type', self::TYPE_KFREE);
    }

    /**
     * Scope: Eventos OOM (Out of Memory)
     *
     * Uso: MemoryEvent::oom()->get();
     */
    public function scopeOom($query)
    {
        return $query->where('event_type', self::TYPE_OOM);
    }

    /**
     * Scope: Eventos de tpo page_fault
     *
     * Uso: MemoryEvent::pageFaults()->get();
     */
    public function scopePagesFaults($query)
    {
        return $query->where('event_type', self::TYPE_PAGE_FAULT);
    }

    /**
     * Scope:Eventos por severidad
     *
     * Uso: MemoryEvent:: withSeverity('critical')->get();
     */
    public function scopeWithSeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope: Solo eventos criticos
     *
     * Uso: MemoryEvent::critical()->ger();
     */
    public function scopeCritical($query)
    {
        return $query->where('severity', self:: SEVERITY_CRITICAL);
    }

    /**
     * Scope: Eventos de error o criticos
     *
     * Uso: MemoryEvent::errors()->get();
     */
    public function scopeErrors($query)
    {
        return $query->whereIn('severity', [self::SEVERITY_ERROR, self::SEVERITY_CRITICAL]);
    }

    /**
     * Scope: Eventos informaticos
     *
     * Uso: MemoryEvent::info()->get();
     */
    public function scopeInfo($query)
    {
        return $query->where('severity', self::SEVERITY_INFO);
    }

    /**
     * Scope: Eventos recientes (ultimos N minutos)
     *
     * Uso: MemoryEvent:: recent(5)->get();
     */
    public function scopeRecent($query, int $minutes = 5)
    {
        return $query->where('created_at', '>=', now()->subMinutes($minutes));
    }

    /**
     * Scope: Eventos entre dos fechas
     *
     * Uso: MemoryEvent:between($start, $end)->get();
     */
    public function scopeBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Scope: Eventos del dia de hoy
     *
     * Uso: MemoryEvent::today()->get();
     */
    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    /**
     * Scope: Eventos de un proceso especfico
     *
     * Uso: MemoryEvent::forProcess('chrome')->get();
     * Uso: MemoryEvent::forProcess(null, 1234)->get();
    */
    public function scopeForProcess($query, ?string $processName = null, ?int $processId = null)
    {
        if($processName){
            $query->where('process_name', $processName);
        }
        if($processId){
            $query->where('process_id', $processId);
        }
        return $query;
    }

    /**
     * Scope: Eventos con tamaño mayor a X bytes
     *
     * Uso: MemoryEvent::largeAllocations(1048576)->get(); //>1MB
     */
    public function scopeLargeAllocations($query, int $minSize)
    {
        return $query->whereNotNull('size')->where('size', '>=', $minSize);
    }

    /**
     * Scope: Ordenar por mas recientes
     *
     * Uso: MemoryEvent::latest()->get();
     */
    public function scopeLatest($query)
    {
        return $query->orderBy('created_at', 'desc');
    }

    /**
     * Scope: Ordenar por mas antiguos
     *
     * Uso: MemoryEvent::oldest()->get();
     */
    public function scopeOldest($query)
    {
        return $query->orderBy('created_at', 'asc');
    }

    //ACCESSORS (Getters- Campos Virtuales)

    /**
     * Accesors: Verificar si el evento es critico
     *
     * Uso: $event->is_critical
     */
    public function getIsCriticalAttribute(): bool
    {
        return $this->severity === self::SEVERITY_CRITICAL;
    }

    /**
     * Accessor: Verificar si el evento es un error
     *
     * Uso: $event->is_error
     */
    public function getIsErrorAttribute():bool
    {
        return in_array($this->severity, [self::SEVERITY_ERROR, self::SEVERITY_CRITICAL]);
    }

    /**
     * Accessor: Verficar si el evento es nformativo
     *
     * Uso: $event->is_info
     */
    public function getInfoAttribute(): bool
    {
        return $this->severity === self::SEVERITY_INFO;
    }

    /**
     * Accesor: Direccion de memoria en hexadecimal
     *
     * Uso: $event->address_hex
     * Retorna: "0cDEADBEEF"
     */
    public function getAddressHexAttribute(): string
    {
        return '0x' . strtoupper(dechex($this->address));
    }

    /**
     * Accessor: Tamaño en formato legible
     *
     * Uso: $event->size_human
     * Retorn: "1.5MB", "512KB", etc.
     */
    public function getSizeHumanAttribute(): ?string
    {
        if($this->size === null){
            return null;
        }
        return $this->formatBytes($this->size);
    }

    /**
     * Accesor: Tamaño en KB
     *
     * Uso: $event->size_kb
     */
    public function getSizeKbAttribute(): ?float
    {
        if($this->size === null){
            return null;
        }
        return round($this->size / 1024, 2);
    }

    /**
     * Accesor: Tamaño en MB
     *
     * Uso: $event->size_mb
     */
    public function getSizeMbAttribute(): ?float
    {
        if($this->size === null){
            return null;
        }
        return round($this->size / 1048576, 2);
    }

    /**
     * Accessor: Icono para el tipo de evento
     *
     * Uso: $event->event_icon
     * Retorna: emoji o clase de icono
     */
    public function getEventIconAttribute(): string
    {
        return match($this->event_type){
            self::TYPE_KMALLOC, self::TYPE_VMALLOC => '➕',
            self::TYPE_KFREE, self::TYPE_VFREE => '➖',
            self::TYPE_PAGE_FAULT => '⚠️',
            self::TYPE_OOM => '🔴',
            self::TYPE_PAGE_ALLOCATION => '📄',
            self::TYPE_PAGE_FREE => '📭',
            self::TYPE_TLB_MISS => '🔍',
            default => '📌',
        };
    }

    /**
     * Accessor: Color para el tipo de evento
     *
     * Uso: $event->event_color
     * Retorna: 'success', 'danger', 'warning', 'info'
     */
    public function getEventColorAttribute(): string
    {
        return match($this->event_type){
            self::TYPE_KMALLOC, self::TYPE_VMALLOC, self::TYPE_PAGE_ALLOCATION => 'success',
            self::TYPE_KFREE, self::TYPE_VFREE, self::TYPE_PAGE_FREE => 'info',
            self::TYPE_PAGE_FAULT => 'warning',
            self::TYPE_OOM => 'danger',
            default => 'secondary',
        };
    }

    /**
     * Accesor: Badge de color para la severidad
     *
     * Uso: $event->severity_badge
     * Retorna: 'success', 'warning', 'danger', 'info'
     */
    public function getSeverityBadgeAttribute(): string
    {
        return match($this->severity){
            self::SEVERITY_INFO => 'info',
            self::SEVERITY_WARNING => 'warning',
            self::SEVERITY_ERROR => 'danger',
            self::SEVERITY_CRITICAL => 'danger',
            default => 'secondary',
        };
    }

    /**
     * Accessor: Nombre del tpo de evento legible
     *
     * Uso: $event->event_type_label
     * Retorna:"Kernel Malloc", "Page Fault", etc.
     */
    public function getEventTypeLabelAttribute(): string
    {
        return match($this->event_type){
            self::TYPE_KMALLOC => 'Kernel Malloc',
            self::TYPE_KFREE => 'Kernel Free',
            self::TYPE_PAGE_FAULT => 'Page Fault',
            self::TYPE_VMALLOC => 'Virtual Malloc',
            self::TYPE_VFREE => 'Virtual Free',
            self::TYPE_OOM => 'Out of Memory',
            self::TYPE_PAGE_ALLOCATION => 'Page Allocation',
            self::TYPE_PAGE_FREE => 'Page Free',
            self::TYPE_TLB_MISS => 'TLB Miss',
            default => ucfirst(str_replace('_', ' ', $this->event_type)),
        };
    }

    /**
     * Accessor: Verificar si el evento es una asignacion de memoria
     *
     * Uso: $event->is_allocation
     */
    public function getIsAllocationAttribute():bool
    {
        return in_array($this->event_type, [
            self::TYPE_KMALLOC,
            self::TYPE_VMALLOC,
            self::TYPE_PAGE_ALLOCATION,
        ]);
    }

    /**
     * Accessor: Verificar si el evento es una liberacion de memoria
     *
     * Uso: $event->is_deallocation
     */
    public function getIsDeallocationAttribute(): bool
    {
        return in_array($this->event_type, [
            self::TYPE_KFREE,
            self::TYPE_VFREE,
            self::TYPE_PAGE_FREE,
        ]);
    }

    /**
     * Accessor: Tiempo trascurrido desde el evento
     *
     * Uso: $event->time_ago
     * Retorna: "5 minutes ago", "2 hours ago"
     */
    public function getTimeAgoAttribute(): string
    {
        $timestamp = $this->occurred_at ?? $this->created_at;
        return $timestamp->diffForHumans();
    }

    /**
     * Accessor: Verificar so tiene metadata
     *
     * Uso: $event->has_metadata
     */
    public function getHasMetadataAttribute(): bool
    {
        return !empty($this->metadata);
    }

    //MUTATOR (Setters - Trasformar al guardar)

    /**
     * Mutator: Normalizar event_type a lowercase
     *
     * Uso: $event->event_type = 'KMALLOC';-> se guarda como 'kmalloc'
     */
    public function setEventTypeAttribute($value): void
    {
        $this->attributes['event_type'] = strtolower($value);
    }

    /**
     * Mutator: Normalizar severity a lowercase
     */
    public function setSeverityAttribute($value): void
    {
        $this->attributes['severity'] = strtolower($value);
    }

    /**
     * Mutator: Validar que address sea positivo
     */
    public function setAddressAttribute($value): void
    {
        $this->attributes['address'] = max(0, $value);
    }

    /**
     * Mutator: Validar que size sea positivo (si existe)
     */
    public function setSizeAttribute($value): void
    {
        $this->attributes['size'] = $value !== null ? max(0, $value) : null;
    }

    /**
     * Mutator: Lmpiar process_name (trim)
     */
    public function setProcessNameAttribute($value): void
    {
        $this->attributes['process_name'] = $value ? trim($value) : null;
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
        if($bytes >= 1073741824){
            return round($bytes / 1073741824, 2) . 'GB';
        }elseif($bytes >= 1048576){
            return round($bytes / 1048576, 2) . 'MB';
        }elseif($bytes >= 1024){
            return round($bytes / 1024, 2) . 'KB';
        }else{
            return $bytes . 'B';
        }
    }
    /**
     * Obtener resumen del evento
     *
     * @return array
     */
    public function getSummary(): array
    {
        return [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'type' => $this->event_type_label,
            'address' => $this->address_hex,
            'size' => $this->size_human,
            'process' => $this->process_name ?? 'Unknown',
            'severity' => $this->severity,
            'occurred_at' => $this->occurred_at?->toDateTimeString() ?? $this->created_at->toDateTimeString(),
            'time_ago' => $this->time_ago,
            'is_critical' => $this->is_critical,
        ];
    }

    /**
     * Obtener el backtrace desde metadata (si existe)
     *
     * @return array|null
     */
    public function getBacktrace(): ?array
    {
        return $this->metadata['backtrace'] ?? null;
    }

    /**
     * Obtener flags desde metadata (si existe)
     *
     * @return string|null
     */
    public function getFlags(): ?string
    {
        return $this->metadata['flags'] ?? null;
    }

    /**
     * Obtener caller desde metadata (si existe)
     *
     * @return string|null
     */
    public function getCaller(): ?string
    {
        return $this->metadata['caller'] ?? null;
    }

    /**
     * Verificar si el evento requiere atención
     *
     * @return bool
     */
    public function requiresAttention(): bool
    {
        // OOM siempre requiere atención
        if ($this->event_type === self::TYPE_OOM) {
            return true;
        }

        // Eventos críticos o errores
        if ($this->is_error) {
            return true;
        }

        // Asignaciones muy grandes (>100MB)
        if ($this->is_allocation && $this->size > 104857600) {
            return true;
        }

        return false;
    }

    /**
     * Marcar como crítico
     */
    public function markAsCritical(): self
    {
        $this->update(['severity' => self::SEVERITY_CRITICAL]);

        return $this;
    }

    /**
     * Comparar con otro evento
     *
     * @param MemoryEvent $other
     * @return array
     */
    public function compareWith(MemoryEvent $other): array
    {
        return [
            'same_type' => $this->event_type === $other->event_type,
            'same_process' => $this->process_name === $other->process_name,
            'address_diff' => $this->address - $other->address,
            'size_diff' => ($this->size ?? 0) - ($other->size ?? 0),
            'time_diff_seconds' => $this->created_at->diffInSeconds($other->created_at),
        ];
    }

}
