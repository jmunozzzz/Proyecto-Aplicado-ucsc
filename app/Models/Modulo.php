<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Modulo extends Model
{
    protected $table = 'modulo';
    public $timestamps = false;

    protected $fillable = [
        'programa_id',
        'titulo',
        'orden',
        'id_systeme_modulo',
    ];

    protected $casts = [
        'orden'            => 'integer',
        'systeme_presente' => 'boolean',
    ];

    // Relaciones
    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function lecciones(): HasMany
    {
        return $this->hasMany(Leccion::class, 'modulo_id')->orderBy('orden');
    }

    public function cuestionario(): HasOne
    {
        return $this->hasOne(Cuestionario::class, 'modulo_id');
    }
}
