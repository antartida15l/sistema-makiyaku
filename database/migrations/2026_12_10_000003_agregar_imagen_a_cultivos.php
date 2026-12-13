<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cultivos', function (Blueprint $table) {
            // Foto propia subida por el usuario (ruta relativa a public/). Sin ella se usa la foto del catalogo.
            $table->string('imagen', 255)->nullable()->after('observaciones');
        });
    }

    public function down(): void
    {
        Schema::table('cultivos', function (Blueprint $table) {
            $table->dropColumn('imagen');
        });
    }
};
