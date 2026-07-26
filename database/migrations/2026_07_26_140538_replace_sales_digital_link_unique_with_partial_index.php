<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El unique() original impedía re-vender un enlace después de anular su venta,
     * porque la fila cancelada seguía ocupando ese digital_link_id para siempre.
     * Un índice único parcial solo sobre ventas completadas mantiene la regla real
     * ("nunca dos ventas activas para el mismo enlace") sin bloquear el historial.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique('sales_digital_link_id_unique');
        });

        DB::statement(
            "CREATE UNIQUE INDEX sales_digital_link_id_completed_unique ON sales (digital_link_id) WHERE status = 'completed'"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sales_digital_link_id_completed_unique');

        Schema::table('sales', function (Blueprint $table) {
            $table->unique('digital_link_id');
        });
    }
};
