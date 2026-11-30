<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cuestionario de un módulo: se responde al terminar el módulo, en un solo intento, y se califica
 * de 1,0 a 7,0 con la exigencia guardada (App\Services\Cuestionarios\EscalaNota).
 * Las reglas de edición y publicación están en App\Services\Cuestionarios\GestionCuestionarios.
 */
class Cuestionario extends Model
{
    protected $table = 'cuestionario';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    public const ESTADO_BORRADOR = 'borrador';
    public const ESTADO_PUBLICADO = 'publicado';

    public const ESTADOS = [
        self::ESTADO_BORRADOR  => 'Borrador',
        self::ESTADO_PUBLICADO => 'Publicado',
    ];

    /** Exigencia acordada: 60 % de logro para la nota 4,0. */
    public const EXIGENCIA_PCT = 60;

    protected $fillable = ['modulo_id', 'titulo', 'instrucciones', 'exigencia_pct', 'estado', 'publicado_en', 'creado_por'];

    protected $casts = [
        'exigencia_pct' => 'decimal:2',
        'publicado_en'  => 'datetime',
    ];

    public function modulo(): BelongsTo
    {
        return $this->belongsTo(Modulo::class, 'modulo_id');
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(CuestionarioPregunta::class, 'cuestionario_id')->orderBy('orden')->orderBy('id');
    }

    public function intentos(): HasMany
    {
        return $this->hasMany(CuestionarioIntento::class, 'cuestionario_id');
    }

    public function publicado(): bool
    {
        return $this->estado === self::ESTADO_PUBLICADO;
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** Suma de los puntajes de las preguntas (usa la relación cargada si existe). */
    public function puntajeTotal(): int
    {
        return (int) $this->preguntas->sum('puntaje');
    }
}
