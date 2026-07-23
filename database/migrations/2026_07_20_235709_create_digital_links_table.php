<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_links', function (Blueprint $table) {
            $table->id();
            $table->text('url');
            $table->string('title', 150)->nullable();
            $table->enum('state', ['available', 'reserved', 'sold', 'disabled'])->default('available');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('sold_by')->nullable()->constrained('users');
            $table->timestamp('sold_at')->nullable();
            $table->foreignId('reserved_by')->nullable()->constrained('users');
            $table->timestamp('reserved_at')->nullable();
            $table->text('observation')->nullable();
            $table->timestamps();

            $table->index('state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_links');
    }
};
