<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CuestionarioAlternativa extends Model
{
    protected $table = 'cuestionario_alternativa';
    public $timestamps = false;

    protected $fillable = ['pregunta_id', 'orden', 'texto', 'es_correcta'];

    protected $casts = [
        'orden'       => 'integer',
        'es_correcta' => 'boolean',
    ];

    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(CuestionarioPregunta::class, 'pregunta_id');
    }
}
