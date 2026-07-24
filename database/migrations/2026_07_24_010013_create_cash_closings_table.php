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
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->dateTime('period_start', 6);
            $table->dateTime('period_end', 6);
            $table->decimal('total_sales', 10, 2);
            $table->decimal('total_expenses', 10, 2);
            $table->decimal('total_purchases', 10, 2);
            $table->decimal('net_profit', 10, 2);
            $table->unsignedInteger('partners_count');
            $table->decimal('profit_per_partner', 10, 2);
            $table->foreignId('closed_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('period_end');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_closings');
    }
};
