<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una lectura enviada por un dispositivo ESP32. */
class LecturaSensor extends Model
{
    protected $table = 'lecturas_sensor';

    /** Campos numericos que acepta la API, con sus limites validos. */
    public const CAMPOS = [
        'humedad_suelo' => [0, 100],
        'temperatura' => [-40, 80],
        'humedad_aire' => [0, 100],
        'temperatura_suelo' => [-30, 70],
        'luz' => [0, 200000],
        'lluvia' => [0, 100],
        'bateria' => [0, 30],
        'rssi' => [-130, 0],
    ];

    protected $fillable = [
        'dispositivo_id', 'parcela_id', 'humedad_suelo', 'temperatura', 'humedad_aire',
        'temperatura_suelo', 'luz', 'lluvia', 'bateria', 'rssi', 'bomba', 'extra', 'leido_en',
    ];

    protected $casts = [
        'humedad_suelo' => 'float',
        'temperatura' => 'float',
        'humedad_aire' => 'float',
        'temperatura_suelo' => 'float',
        'luz' => 'float',
        'lluvia' => 'float',
        'bateria' => 'float',
        'rssi' => 'integer',
        'bomba' => 'boolean',
        'extra' => 'array',
        'leido_en' => 'datetime',
    ];

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }

    public function parcela(): BelongsTo
    {
        return $this->belongsTo(Parcela::class)->withTrashed();
    }
}
