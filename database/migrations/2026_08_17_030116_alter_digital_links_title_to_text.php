<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los links de Google One generados por GeminiOffer usan tokens base64 como código de
     * activación (path segment), que superan el límite de varchar(150). Se convierte a text
     * para soportar cualquier longitud de URL o código.
     */
    public function up(): void
    {
        Schema::table('digital_links', function (Blueprint $table) {
            $table->text('title')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('digital_links', function (Blueprint $table) {
            $table->string('title', 150)->nullable()->change();
        });
    }
};
