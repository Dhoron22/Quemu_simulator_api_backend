<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quemu_sessions', function (Blueprint $table) {
            $table->id();

            //Relacion con usuarios
            $table->foreignId('user_id')->constrained()->onDelete('cascade');

            //Estado de la sesion
            $table->string('status')->default('stopped');
            $table->index('status'); // Para busquedas rapidas

            //Informacion del Proceso QEMU
            $table->integer('pid')->nullable();
            $table->string('serial_port')->nullable(); // /dev/pts/x

            //Metadatos para debugging y analtics
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->json('quemu_config')->nullable();

            //timestamps automaticos
            $table->timestamps();

            //softdeletes para auditoria
            $table->softDeletes();

            //Indces compuestos para queries comunes
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quemu_sessions');
    }
};
