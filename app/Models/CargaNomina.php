<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Carga masiva de una nómina (CSV) de una empresa: vista previa → cola → procesada.
 */
class CargaNomina extends Model
{
    protected $table = 'carga_nomina';

    public const CREATED_AT = 'creada_en';
    public const UPDATED_AT = 'actualizada_en';

    public const ESTADO_PREVISUALIZADA = 'previsualizada';
    public const ESTADO_EN_COLA = 'en_cola';
    public const ESTADO_PROCESANDO = 'procesando';
    public const ESTADO_COMPLETADA = 'completada';
    public const ESTADO_COMPLETADA_CON_ERRORES = 'completada_con_errores';
    public const ESTADO_FALLIDA = 'fallida';
    public const ESTADO_DESCARTADA = 'descartada';

    public const ESTADOS = [
        self::ESTADO_PREVISUALIZADA         => 'Vista previa',
        self::ESTADO_EN_COLA                => 'En cola',
        self::ESTADO_PROCESANDO             => 'Procesando',
        self::ESTADO_COMPLETADA             => 'Completada',
        self::ESTADO_COMPLETADA_CON_ERRORES => 'Completada con errores',
        self::ESTADO_FALLIDA                => 'Fallida',
        self::ESTADO_DESCARTADA             => 'Descartada',
    ];

    protected $fillable = [
        'empresa_id', 'cupo_contrato_id', 'archivo_ruta', 'nombre_original', 'archivo_hash', 'tamano_bytes', 'separador',
        'declaracion_version', 'declaracion_texto', 'declaracion_aceptada_en', 'estado',
        'total_filas', 'filas_validas', 'filas_con_error', 'filas_procesadas', 'filas_fallidas', 'error_general',
        'subida_por', 'confirmada_por', 'confirmada_en', 'procesada_en',
    ];

    protected $casts = [
        'declaracion_aceptada_en' => 'datetime',
        'confirmada_en'           => 'datetime',
        'procesada_en'            => 'datetime',
        'total_filas'             => 'integer',
        'filas_validas'           => 'integer',
        'filas_con_error'         => 'integer',
        'filas_procesadas'        => 'integer',
        'filas_fallidas'          => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cupo(): BelongsTo
    {
        return $this->belongsTo(CupoContrato::class, 'cupo_contrato_id');
    }

    public function filas(): HasMany
    {
        return $this->hasMany(CargaNominaFila::class, 'carga_nomina_id')->orderBy('numero_fila');
    }

    public function subidaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subida_por');
    }

    public function confirmadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'confirmada_por');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function enVistaPrevia(): bool
    {
        return $this->estado === self::ESTADO_PREVISUALIZADA;
    }

    public function terminada(): bool
    {
        return in_array($this->estado, [self::ESTADO_COMPLETADA, self::ESTADO_COMPLETADA_CON_ERRORES, self::ESTADO_FALLIDA, self::ESTADO_DESCARTADA], true);
    }

    /** Tiene filas para corregir (con error de validación o que fallaron al procesar). */
    public function tieneErrores(): bool
    {
        return $this->filas_con_error > 0 || $this->filas_fallidas > 0;
    }
}
