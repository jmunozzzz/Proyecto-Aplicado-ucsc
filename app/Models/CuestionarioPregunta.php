<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuestionarioPregunta extends Model
{
    protected $table = 'cuestionario_pregunta';
    public $timestamps = false;

    public const TIPO_ALTERNATIVA_UNICA = 'alternativa_unica';
    public const TIPO_VERDADERO_FALSO = 'verdadero_falso';

    public const TIPOS = [
        self::TIPO_ALTERNATIVA_UNICA => 'Alternativa única',
        self::TIPO_VERDADERO_FALSO   => 'Verdadero o falso',
    ];

    public const MAX_ALTERNATIVAS = 6;
    public const MIN_ALTERNATIVAS = 2;
    public const MAX_PUNTAJE = 10;

    protected $fillable = ['cuestionario_id', 'orden', 'tipo', 'enunciado', 'puntaje'];

    protected $casts = [
        'orden'   => 'integer',
        'puntaje' => 'integer',
    ];

    public function cuestionario(): BelongsTo
    {
        return $this->belongsTo(Cuestionario::class, 'cuestionario_id');
    }

    public function alternativas(): HasMany
    {
        return $this->hasMany(CuestionarioAlternativa::class, 'pregunta_id')->orderBy('orden')->orderBy('id');
    }

    public function tipoLabel(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }
}
