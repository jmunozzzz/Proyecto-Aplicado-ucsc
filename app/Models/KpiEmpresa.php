<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiEmpresa extends Model
{
    protected $table = 'kpi_empresa';
    public $timestamps = false;

    protected $fillable = [
        'empresa_id',
        'cohorte_id',
        'indicador',
        'unidad',
        'valor_antes',
        'fecha_antes',
        'valor_despues',
        'fecha_despues',
        'beneficio_monetario',
        'costo_intervencion',
        'moneda',
        'metodologia',
    ];

    protected $casts = [
        'fecha_antes'         => 'date',
        'fecha_despues'       => 'date',
        'valor_antes'         => 'decimal:4',
        'valor_despues'       => 'decimal:4',
        'beneficio_monetario' => 'decimal:2',
        'costo_intervencion'  => 'decimal:2',
    ];

    /** Tiene medición posterior (valor y fecha van juntos por el CHECK de la tabla). */
    public function tieneMedicionFinal(): bool
    {
        return $this->valor_despues !== null && $this->fecha_despues !== null;
    }

    /** Variación porcentual entre la medición inicial y la final; null si no aplica. */
    public function variacionPorcentual(): ?float
    {
        if (! $this->tieneMedicionFinal() || (float) $this->valor_antes == 0.0) {
            return null;
        }

        return ((float) $this->valor_despues - (float) $this->valor_antes) / abs((float) $this->valor_antes) * 100;
    }

    /** Retorno sobre la inversión: (beneficio − costo) / costo × 100; null si faltan datos. */
    public function roiPorcentual(): ?float
    {
        if ($this->beneficio_monetario === null || $this->costo_intervencion === null || (float) $this->costo_intervencion <= 0) {
            return null;
        }

        return ((float) $this->beneficio_monetario - (float) $this->costo_intervencion) / (float) $this->costo_intervencion * 100;
    }

    // Relaciones
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cohorte(): BelongsTo
    {
        return $this->belongsTo(Cohorte::class, 'cohorte_id');
    }
}
