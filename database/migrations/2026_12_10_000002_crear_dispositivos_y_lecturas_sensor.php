<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sensores ESP32: cada dispositivo pertenece a un usuario (y opcionalmente a una parcela)
 * y se identifica con un token. Las lecturas llegan por la API /api/esp32/lecturas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parcela_id')->nullable()->constrained('parcelas')->nullOnDelete();
            $table->string('nombre', 100);
            $table->string('modelo', 40)->default('ESP32');
            $table->string('token', 64)->unique();
            $table->unsignedSmallInteger('intervalo_seg')->default(60);
            $table->boolean('riego_automatico')->default(false);
            $table->boolean('activo')->default(true);
            $table->string('firmware', 30)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('ultima_conexion')->nullable();
            $table->timestamps();
        });

        Schema::create('lecturas_sensor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->foreignId('parcela_id')->nullable()->constrained('parcelas')->nullOnDelete();
            $table->decimal('humedad_suelo', 5, 2)->nullable()->comment('%');
            $table->decimal('temperatura', 5, 2)->nullable()->comment('°C aire');
            $table->decimal('humedad_aire', 5, 2)->nullable()->comment('%');
            $table->decimal('temperatura_suelo', 5, 2)->nullable()->comment('°C');
            $table->decimal('luz', 8, 2)->nullable()->comment('% o lux');
            $table->decimal('lluvia', 5, 2)->nullable()->comment('% de humedad del sensor de lluvia');
            $table->decimal('bateria', 5, 2)->nullable()->comment('voltios');
            $table->smallInteger('rssi')->nullable()->comment('dBm WiFi');
            $table->boolean('bomba')->nullable()->comment('estado del relé');
            $table->json('extra')->nullable();
            $table->timestamp('leido_en')->index();
            $table->timestamps();
            $table->index(['dispositivo_id', 'leido_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lecturas_sensor');
        Schema::dropIfExists('dispositivos');
    }
};
