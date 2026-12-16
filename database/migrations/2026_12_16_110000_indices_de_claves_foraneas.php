<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rendimiento (aviso "unindexed_foreign_keys" de Supabase): PostgreSQL no indexa
 * solo las claves foráneas. Sin índice, los listados de visitas por asesor o por
 * colegio y los indicadores recorren toda la tabla cuando crecen los datos.
 */
return new class () extends Migration {
    private const INDICES = [
        'visitas' => ['user_id', 'institucion_id', 'docente_id', 'creada_por'],
        'muestra_entregadas' => ['visita_id', 'producto_id'],
        'docentes' => ['institucion_id'],
        'asignaciones_stock' => ['asesor_id', 'asignado_por', 'producto_id'],
        'inventario_asesores' => ['producto_id'],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $columnas) {
                foreach ($columnas as $columna) {
                    if (! Schema::hasIndex($tabla, [$columna])) {
                        $table->index($columna);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $columnas) {
                foreach ($columnas as $columna) {
                    if (Schema::hasIndex($tabla, "{$tabla}_{$columna}_index")) {
                        $table->dropIndex([$columna]);
                    }
                }
            });
        }
    }
};
