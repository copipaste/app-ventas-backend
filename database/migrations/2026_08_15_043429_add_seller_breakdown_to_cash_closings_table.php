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
        Schema::table('cash_closings', function (Blueprint $table) {
            // Desglose por vendedor: ventas, gastos, compras y caja esperada de cada usuario activo.
            $table->json('seller_breakdown')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('cash_closings', function (Blueprint $table) {
            $table->dropColumn('seller_breakdown');
        });
    }
};
