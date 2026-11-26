<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fila de una carga de nómina: datos crudos, normalizados, validación y resultado. */
class CargaNominaFila extends Model
{
    protected $table = 'carga_nomina_fila';
    public $timestamps = false;

    public const VALIDA = 'valida';
    public const CON_ERROR = 'con_error';

    protected $fillable = [
        'carga_nomina_id', 'numero_fila', 'datos_crudos',
        'rut', 'nombres', 'apellidos', 'email', 'telefono', 'cargo', 'area', 'nivel_jerarquico', 'centro_costo', 'fecha_inicio',
        'estado_validacion', 'errores', 'avisos', 'persona_existente_id', 'accion_persona',
        'estado_proceso', 'error_proceso', 'persona_id', 'historial_laboral_id', 'licencia_id', 'operacion_systeme_id', 'procesada_en',
    ];

    protected $casts = [
        'datos_crudos' => 'array',
        'errores'      => 'array',
        'avisos'       => 'array',
        'fecha_inicio' => 'date',
        'procesada_en' => 'datetime',
    ];

    public function carga(): BelongsTo
    {
        return $this->belongsTo(CargaNomina::class, 'carga_nomina_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function personaExistente(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_existente_id');
    }

    public function licencia(): BelongsTo
    {
        return $this->belongsTo(Licencia::class, 'licencia_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionSysteme::class, 'operacion_systeme_id');
    }

    public function esValida(): bool
    {
        return $this->estado_validacion === self::VALIDA;
    }

    /** Errores como texto: «correo: no es válido; rut: dígito verificador incorrecto». */
    public function erroresTexto(): string
    {
        return collect($this->errores ?? [])->map(fn ($e) => ($e['campo'] ?? '') !== '' ? "{$e['campo']}: {$e['mensaje']}" : $e['mensaje'])->implode('; ');
    }
}
