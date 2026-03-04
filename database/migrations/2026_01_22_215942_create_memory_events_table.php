<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('memory_events', function (Blueprint $table) {
            $table->id();

            //Relacion con session
            $table->foreignId('session_id')->constrained('quemu_sessions')->onDelete('cascade');

            //Informacion del evento
            $table->string('event_type', 50)->comment('Tipo de evento: kmalloc, kfree, page_fault, oom, etc.');
            $table->unsignedBigInteger('address')->comment('Direccion de memora (64bits)');
            $table->unsignedBigInteger('size')->nullable()->comment('Tamaño en bytes (solo para kmall/kfree)');

            //Contexto del evento
            $table->string('process_name', 100)->nullable()->comment('Nombre del proceso que causo el evento');
            $table->integer('process_id')->nullable()->comment('PID del proceso');
            $table->enum('severity', ['info', 'warning', 'error', 'critical'])->default('info')->comment('Severdad del evento');

            //Tmestamp del kernell
            $table->timestamp('occurred_at', 3)->nullable()->comment('Momento exacto del evento desde el kernel (milsegundos)');

            //Metadatos adicionales
            $table->json('metadata')->nullable()->comment('Datos adicionales: backtrace, flags, registers, etc.');

            //Timestamp delaravel
            $table->timestamps();

            //Indices optimizados para produccion
            //INDICE 1: Timeline de eventos por sesion
            $table->index(['session_id', 'created_at'], 'idx_session_timeline');

            //INDICE 2: Filtrar por tipo de evento
            $table->index(['session_id', 'event_type'], 'idx_session_event_type');

            //INDICE 3: Filtrar por severidad
            $table->index(['session_id', 'severity'], 'idx_session_severity');

            //INDICE 4: Limpeza automatica
            $table->index('created_at', 'idx_cleanup');

        });

        //Optimizacion para la bd phpMyAdmin
        DB::statement('ALTER TABLE memory_events ROW_FORMAT=COMPRESSED');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('memory_events');
    }
};
