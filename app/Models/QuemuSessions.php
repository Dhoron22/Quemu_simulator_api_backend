<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\MemoryMetric;
use App\Models\MemoryEvent;

class QuemuSessions extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'quemu_sessions';

    /**
     * Campos que se pueden asignar masivamente
     */
    protected $fillable = [
        'user_id',
        'status',
        'pid',
        'serial_port',
        'error_message',
        'started_at',
        'stopped_at',
        'quemu_config',
    ];

    /**
     * Campos que NO se pueden asignar masivamente
     */
    protected $guarded = [
        'id',
    ];

    //CASTS (Conversion automatica de tipos)
    /**
     * Convertir tipos de datos automaticamente
     */
    protected $casts = [
        'user_id' => 'integer',
        'pid' => 'integer',
        'quemu_config' => 'array', //JSON -> ARRAY utomaticamente
        'started_at' => 'datetime', //Sting->Carbon
        'stopped_at' => 'datetime', //Sting->Carbon
        'created_at' => 'datetime',
        'update_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    //CONSTANTES (Estados posibles)

    const STATUS_RUNNING ='running';
    const STATUS_STOPPED ='stopped';
    const STATUS_ERROR ='error';
    const STATUS_PAUSED ='paused';

    /**
     * Estados validos
     */
    public static function getValidStatses(): array{
        return [
            self::STATUS_RUNNING,
            self::STATUS_STOPPED,
            self::STATUS_ERROR,
            self::STATUS_PAUSED,
        ];
    }

    //RELACIONES ENTRE TABLAS

    /**
     * Una sesion pertenece a un usuario
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Una sesion tiene muchas metridcas de memoria
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(MemoryMetric::class, 'session_id');
    }

    /**
     * Una sesion tiene muchos eventos de memoria
     */
    public function events(): HasMany
    {
        return $this->hasMany(MemoryEvent::class, 'session_id');
    }

    //SCOPES (Query Helpers)
    /**
     * Scope:Sesiones de ejecucion
     * Uso:QuemuSessions::running()->get();
     */
    public function scopeRunning($query)
    {
        return $query->where('status', self::STATUS_RUNNING);
    }

    /**
     * Scope: Sesiones detenidas
     *Uso:QuemuSessions::stopped()->get();
     */
    public function scopeStopped($query)
    {
        return $query->where('status', self::STATUS_STOPPED);
    }

    /**
     * Scope:Sesiones con errores
     * Uso:quemu_session::wthErrors()->get();
     */
    public function scopeWithErrors($query)
    {
        return $query->where('status', self::STATUS_ERROR);
    }

    /**
     * Scope: Sesiones de un usuario especifico
     * Uso:QuemuSessions::forUser(1)->get();
     * Uso:QuemuSessions::forUser(auth()->id())->get();
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id',$userId);
    }


    /**
     * Scope: Sesiones recientes (ultimos n dias)
     * Uso: QuemuSessions::recent(7)->get();
     */
    public function scopeRecent($query, int $days =7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    /**
     * Scope:Sesiones activas (running o paused)
     * Uso:QuemuSessions::active()->get();
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [self::STATUS_RUNNING, self::STATUS_PAUSED]);
    }

    /**
     * Scope: Sesiones ordenadas por mas recientes
     * Uso: quemu_sesions::latest()->get();
     */
    public function scopeLatest($query)
    {
        return $query->orderBy('created_at', 'desc');
    }

    //ACCESSORS (Getters-Campos Virtuales)
    /**
     * Accessor: Verificar si la sesion esta corriendo
     * Uso: $session->is_running
     * Retorna: true/false
     */
    public function getIsRunningAttribute():bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    /**
     * Accessor: Verificar si la sesion esta detenida
     * Uso: $session->is_stopped
     */
    public function getIsStoppedAttribute(): bool
    {
        return $this->status === self::STATUS_STOPPED;
    }

    /**
     * Accesor: Verficar si la sesion tiene errores
     * Uso:$session->has_error
     */
    public function getHasErrorAttribute():bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    /**
     * Accesor:Tiempo de ejecucion en segundos
     * Uso: $session->uptime_seconds
     * Retorna: int(segundos) o null si no ha iniciado
     */
    public function getUptimeSecondsAttribute(): ?int
    {
        if (!$this->started_at){
            return null;
        }
        $endTime = $this->stopped_at ?? now();
        return $this->started_at->diffInSeconds($endTime);

    }

    /**
     * Accesor: Tiempo de ejecucion legible para humanos
     *
     * Uso: $session->uptime_human
     * Retorna: "2 hours 30 minutes" o null
     */
    public function getUptimeHumanAttribute(): ?string
    {
        if(!$this->started_at){
            return null;
        }
        $endTime = $this->stopped_at ?? now();
        return $this->started_at->diffForHumans($endTime, [
            'parts' => 2,
            'short' => false
        ]);
    }

    /**
     * Accesor: Verficar si el proceso QUEMU sigue corriendo
     * Uso: $session->proccess_is_alive
     * Retorna: true/false
     */
    public function getProccessIsAliveAttribute(): bool
    {
        if(!$this->pid){
            return false;
        }

        //Verificar si el PID existe en el sistema
        return file_exists("/proc/{$this->pid}");
    }

    /**
     * Accessor: Contar eventos de esta sesion
     * Uso: $session->events_count
     */
    public function getEventCountAttribute(): int
    {
        return $this->events()->count();
    }

    /**
     * Accessor:Ultima metrica registrada
     * Uso:$session->latest_metric
     */
    public function getLatestMetricAttribute(): ?MemoryMetric
    {
        return $this->metrics()->latest('created_at')->first();
    }

    /**
     * Accessor: Badge de color para el status
     * Uso: $sessioni->status_badge
     * Retorna: 'success', 'danger', 'warning', 'secondary'
     */
    public function getStatusBadgeAttribute(): string
    {
        return match($this->status){
            self::STATUS_RUNNING =>'success',
            self::STATUS_ERROR => ' danger',
            self::STATUS_PAUSED => 'warning',
            self::STATUS_STOPPED => 'secondary',
            default => 'secondary',
        };
    }

    //MUTATORS (Setters -Transformar al guardar)
    /**
     * Mutator: Normalizar status a lowercase
     * Uso: $session->status = 'RUNNING'; -> se guarda como 'running'
     */
    public function setStatusAttribute($value): void
    {
        $this->attribute['status'] = strtolower($value);
    }

    /**
     * Mutator: Validar que el PID sea positivo
     */
    public function setPidAttribute($value): void
    {
        $this->attribute['pid'] = $value > 0 ? $value : null;
    }

    //METODOS PERSONALIZADOS
    /**
     * Marcar sesion como iniciada
     */
    public function markAsStarted(int $pid, string $serialPort): self
    {
        $this->update([
            'status' => self::STATUS_RUNNING,
            'pid' => $pid,
            'serial_port' => $serialPort,
            'started_at' => now(),
            'error_message' => null,
        ]);
        return  $this;
    }

    /**
     * Marcar sesion como detenida
     */
    public function markAsStopped(): self
    {
        $this->update([
            'status' => self::STATUS_STOPPED,
            'stopped_at' => now(),
        ]);
        return $this;
    }

    /**
     * Marcar sesion con error
     */
    public function markAsError(string $errorMessage): self
    {
        $this->update([
            'status' => self:: STATUS_ERROR,
            'error_message' => $errorMessage,
            'stopped_at' => now(),
        ]);
        return $this;
    }

    /**
     * Obtener estadistcas de la sesion
     */
    public function getStatistics(): array
    {
        return [
            'total_metrics' => $this->metrics()->count(),
            'total_events' => $this->events()->count(),
            'uptime_seconds' => $this->uptime_seconds,
            'is_running' => $this->is_running,
            'process_alive' => $this-> process_is_alive,
        ];
    }

    /**
     * Verificar si se puede eliminada
     */
    public function canBeDeleted(): bool
    {
        //no se puede eliminar si esta corriendo
        return !$this->is_running;
    }

}
