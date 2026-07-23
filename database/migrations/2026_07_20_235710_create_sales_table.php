<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('digital_link_id')->unique()->constrained('digital_links');
            $table->foreignId('seller_id')->constrained('users');
            $table->decimal('price', 10, 2);
            $table->timestamp('sale_date');
            $table->text('observation')->nullable();
            $table->enum('status', ['completed', 'cancelled'])->default('completed');
            $table->text('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('sale_date');
        });

        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_price_positive CHECK (price > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
