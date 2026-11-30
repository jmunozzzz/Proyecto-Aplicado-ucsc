<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CuestionarioRespuesta extends Model
{
    protected $table = 'cuestionario_respuesta';
    public $timestamps = false;

    protected $fillable = ['intento_id', 'pregunta_id', 'alternativa_id', 'es_correcta', 'respondido_en'];

    protected $casts = [
        'es_correcta'   => 'boolean',
        'respondido_en' => 'datetime',
    ];

    public function intento(): BelongsTo
    {
        return $this->belongsTo(CuestionarioIntento::class, 'intento_id');
    }

    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(CuestionarioPregunta::class, 'pregunta_id');
    }

    public function alternativa(): BelongsTo
    {
        return $this->belongsTo(CuestionarioAlternativa::class, 'alternativa_id');
    }
}
