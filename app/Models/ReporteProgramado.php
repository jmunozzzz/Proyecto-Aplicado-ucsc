<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Reporte periódico para una empresa cliente y sus destinatarios (contactos de la misma empresa,
 * tabla `reporte_destinatario`). El envío automático se implementa en la fase 6: por ahora se
 * configuran el contenido, la frecuencia y quién lo recibe.
 */
class ReporteProgramado extends Model
{
    protected $table = 'reporte_programado';
    public $timestamps = false;

    /** Contenido del reporte (texto libre en la tabla; estos son los que generará el panel). */
    public const TIPOS = [
        'avance_formacion' => 'Avance de la formación',
        'asistencia'       => 'Asistencia a sesiones',
        'impacto'          => 'Indicadores de impacto',
        'resumen_general'  => 'Resumen general',
    ];

    /** Valores del CHECK de la tabla. */
    public const FRECUENCIAS = [
        'diaria'     => 'Diaria',
        'semanal'    => 'Semanal',
        'mensual'    => 'Mensual',
        'trimestral' => 'Trimestral',
    ];

    protected $fillable = [
        'empresa_id',
        'nombre',
        'tipo',
        'frecuencia',
        'zona_horaria',
        'proxima_ejecucion',
        'activo',
    ];

    protected $casts = [
        'proxima_ejecucion' => 'datetime',
        'activo'            => 'boolean',
    ];

    protected $attributes = [
        'zona_horaria' => 'America/Santiago',
        'activo'       => false,
    ];

    // Relaciones
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function destinatarios(): BelongsToMany
    {
        return $this->belongsToMany(ContactoEmpresa::class, 'reporte_destinatario', 'reporte_id', 'contacto_id')
            ->withPivot('empresa_id');
    }

    public function envios(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReporteEnvio::class, 'reporte_id')->orderByDesc('programado_para');
    }

    public function tipoLabel(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function frecuenciaLabel(): string
    {
        return self::FRECUENCIAS[$this->frecuencia] ?? $this->frecuencia;
    }
}
