<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Un ESP32 (u otra placa) que envia lecturas de sensores a Makiyaku. */
class Dispositivo extends Model
{
    protected $table = 'dispositivos';

    protected $fillable = [
        'user_id', 'parcela_id', 'nombre', 'modelo', 'token', 'intervalo_seg',
        'riego_automatico', 'activo', 'firmware', 'ip', 'ultima_conexion',
    ];

    protected $hidden = ['token'];

    protected $casts = [
        'riego_automatico' => 'boolean',
        'activo' => 'boolean',
        'ultima_conexion' => 'datetime',
        'intervalo_seg' => 'integer',
    ];

    public static function nuevoToken(): string
    {
        do {
            $t = 'mk_' . Str::random(40);
        } while (static::where('token', $t)->exists());

        return $t;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parcela(): BelongsTo
    {
        return $this->belongsTo(Parcela::class)->withTrashed();
    }

    public function lecturas(): HasMany
    {
        return $this->hasMany(LecturaSensor::class);
    }

    public function ultimaLectura(): HasOne
    {
        return $this->hasOne(LecturaSensor::class)->latestOfMany('leido_en');
    }

    /** En linea si envio algo dentro de 3 intervalos (minimo 3 minutos). */
    public function getEnLineaAttribute(): bool
    {
        return $this->ultima_conexion !== null
            && $this->ultima_conexion->gt(now()->subSeconds(max(180, $this->intervalo_seg * 3)));
    }

    public function getEstadoAttribute(): string
    {
        return match (true) {
            !$this->activo => 'pausado',
            $this->ultima_conexion === null => 'esperando',
            $this->en_linea => 'en_linea',
            default => 'desconectado',
        };
    }

    public function getTokenVisibleAttribute(): string
    {
        return substr($this->token, 0, 7) . str_repeat('•', 10) . substr($this->token, -4);
    }
}
