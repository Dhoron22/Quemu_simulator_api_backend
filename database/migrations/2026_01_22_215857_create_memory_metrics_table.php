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
        Schema::create('memory_metrics', function (Blueprint $table) {
            $table->id();
            //Relacion con sesion
            $table->foreignId('session_id')->constrained('quemu_sessions')->onDelete('cascade')->comment('Sesion QUEMU a la que pertenece esta metrica');


            //metricas de  Heap (bigint para > 2gb)
            $table->unsignedBigInteger('heap_used')->comment('Bytes de heap usados');
            $table->unsignedBigInteger('heap_free')->comment('Bytes de heap libres');

            //metricas de paginas
            $table->integer('pages_allocated')->comment('Numero de paginas asignadas');
            $table->integer('pages_free')->comment('Numero de paginas libres');

            //timestamp del kernel
            $table->timestamp('measured_at', 3)->nullable()->comment('Momento exacto en que el kernel tomo esta medicion (precsion: milisegundos)');

            //timestamp de laravel
            $table->timestamps();

            /**
             * Indices optimizados para produccion
             * INDICE 1: Timeline de sesion especifica
             * Optimiza: Queries que obtienen metricas de una sesion ordenadas por tiempo
             * Ejemplo: "Dame las ultimas 100 metricas de la sesion 5"
             */
            $table->index(['session_id', 'created_at'], 'idx_session_timeline');

            /**
             * INDICE 2: Limpieza automatica de datos viejos
             * Optimiza: Job diario que borra metricas antiguas de todas las sesiones.
             * Ejemplo:"Borra todas las metricas mayores a 7 dias"
             */
            $table->index('created_at', 'idx_cleanup');

            /**
             * INDICE 3: Busquedas por timestamp especifico
             * Optimiza: Queries que buscan metricas en un momento exacto (cross-session)
             * Ejemplo: "Dame todas las metrcas tomadas a las 10:000:00.123"
             */
            $table->index('measured_at', 'idx_measured');
        });
         // Compresión de filas (ahorra ~50% espacio en disco)
            if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE memory_metrics ROW_FORMAT=COMPRESSED');
            DB::statement('ALTER TABLE memory_events ROW_FORMAT=COMPRESSED');
            }

             // Optimizar para inserts masivos (solo si insertas > 1000/segundo)
            // DB::statement('ALTER TABLE memory_metrics ENGINE=InnoDB ROW_FORMAT=DYNAMIC');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('memory_metrics');
    }
};
