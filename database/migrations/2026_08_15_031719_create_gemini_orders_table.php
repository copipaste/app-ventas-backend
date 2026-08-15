<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gemini_orders', function (Blueprint $table) {
            $table->id();
            $table->json('task_ids');           // array de task_ids devueltos por GeminiOffer
            $table->unsignedSmallInteger('quantity');
            $table->string('status')->default('pending');
            $table->unsignedSmallInteger('links_created')->nullable();
            $table->string('error_message')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gemini_orders');
    }
};
