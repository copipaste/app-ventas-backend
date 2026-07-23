<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->decimal('amount', 10, 2);
            $table->date('purchase_date');
            $table->string('concept', 150);
            $table->text('description')->nullable();
            $table->string('receipt_path')->nullable();
            $table->foreignId('responsible_user_id')->constrained('users');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
