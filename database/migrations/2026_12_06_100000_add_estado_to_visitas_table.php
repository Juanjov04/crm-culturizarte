<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Observación del jurado (TITA2): separar la cita (visita programada) de la
     * visita realizada y llevar un estado de seguimiento de cada una.
     * Las visitas que ya existían eran registros de visitas hechas: quedan "realizada".
     */
    public function up(): void
    {
        Schema::table('visitas', function (Blueprint $table) {
            $table->string('estado', 12)->default('realizada')->index();
            $table->dateTime('fecha_programada')->nullable();
            $table->timestamp('realizada_en')->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('creada_por')->nullable()->constrained('users')->nullOnDelete();
        });

        // Una cita todavía no tiene resultado: interés y estado del docente se llenan al realizarla.
        Schema::table('visitas', function (Blueprint $table) {
            $table->string('nivel_interes', 10)->nullable()->default(null)->change();
            $table->string('estado_adopcion', 20)->nullable()->default(null)->change();
        });

        DB::table('visitas')->whereNull('realizada_en')->update(['realizada_en' => DB::raw('fecha_visita')]);
    }

    public function down(): void
    {
        Schema::table('visitas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('creada_por');
            $table->dropColumn(['estado', 'fecha_programada', 'realizada_en', 'motivo_cancelacion']);
        });
    }
};
