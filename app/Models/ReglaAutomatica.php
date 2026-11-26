<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Regla automática: cuando Systeme.io informa que a un contacto se le agregó o quitó una
 * etiqueta (`evento`) y se cumple la `condicion`, se ejecuta la `accion`.
 *
 * condicion: {"tag_id": "123"} o {"tag_nombre": "pago-liderazgo"}
 * accion:    {"tipo": "habilitar_licencia", "cupo_contrato_id": 5}
 *            {"tipo": "suspender_licencia", "cupo_contrato_id": 5, "motivo": "…"}
 *            {"tipo": "matricular", "course_id": "674252"}
 *            {"tipo": "asignar_etiqueta" | "quitar_etiqueta", "tag_id": "456"}
 *            {"tipo": "registrar_interaccion", "evento": "compra_confirmada", "campana": "…"}
 * empresa_id (opcional): la regla solo aplica a personas con vínculo laboral vigente en esa empresa.
 */
class ReglaAutomatica extends Model
{
    protected $table = 'regla_automatica';

    public const CREATED_AT = 'creada_en';
    public const UPDATED_AT = 'actualizada_en';

    public const EVENTOS = [
        'CONTACT_TAG_ADDED'   => 'Se agrega una etiqueta',
        'CONTACT_TAG_REMOVED' => 'Se quita una etiqueta',
    ];

    public const ACCIONES = [
        'habilitar_licencia'    => 'Habilitar licencia de un cupo',
        'suspender_licencia'    => 'Suspender licencia de un cupo',
        'matricular'            => 'Matricular en un curso de Systeme.io',
        'asignar_etiqueta'      => 'Asignar otra etiqueta',
        'quitar_etiqueta'       => 'Quitar una etiqueta',
        'registrar_interaccion' => 'Registrar interacción de marketing',
    ];

    protected $fillable = [
        'empresa_id',
        'nombre',
        'evento',
        'condicion',
        'accion',
        'activa',
        'version',
        'creada_por',
    ];

    protected $casts = [
        'condicion' => 'array',
        'accion'    => 'array',
        'activa'    => 'boolean',
        'version'   => 'integer',
    ];

    protected $attributes = [
        'activa'  => false,
        'version' => 1,
        'evento'  => 'CONTACT_TAG_ADDED',
    ];

    // Relaciones
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function ejecuciones(): HasMany
    {
        return $this->hasMany(ReglaEjecucion::class, 'regla_id')->orderByDesc('ejecutada_en')->orderByDesc('id');
    }

    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creada_por');
    }

    public function eventoLabel(): string
    {
        return self::EVENTOS[$this->evento] ?? $this->evento;
    }

    public function accionLabel(): string
    {
        return self::ACCIONES[$this->accion['tipo'] ?? ''] ?? (string) ($this->accion['tipo'] ?? '—');
    }

    /** «la etiqueta «pago-liderazgo»» o «la etiqueta #123» */
    public function condicionTexto(): string
    {
        $c = (array) $this->condicion;

        return filled($c['tag_nombre'] ?? null) ? 'la etiqueta «' . $c['tag_nombre'] . '»' : 'la etiqueta #' . ($c['tag_id'] ?? '?');
    }
}
