<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Texto «Empresa» de la planilla de Evolución Consciente (normalizado) asociado a una empresa cliente. */
class EcEmpresaPlanilla extends Model
{
    protected $table = 'ec_empresa_planilla';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['clave', 'empresa_id'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
