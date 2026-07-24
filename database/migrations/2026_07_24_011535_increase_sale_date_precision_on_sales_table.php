<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sale_date se creó con precisión de segundo (default de Laravel en Postgres).
     * Los cierres de caja necesitan microsegundos para no confundir una venta con el
     * instante exacto de un cierre cuando ambos caen en el mismo segundo.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE sales ALTER COLUMN sale_date TYPE timestamp(6)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sales ALTER COLUMN sale_date TYPE timestamp(0)');
    }
};
