<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Datos de un pago registrado a mano para un contrato con una empresa (ver CobrosContrato). */
class PagoManual extends Model
{
    protected $table = 'pago_manual';
    public $timestamps = false;

    public const MEDIOS = [
        'transferencia' => 'Transferencia',
        'deposito'      => 'Depósito',
        'cheque'        => 'Cheque',
        'vale_vista'    => 'Vale vista',
        'otro'          => 'Otro',
    ];

    protected $fillable = [
        'pago_id', 'contrato_id', 'medio', 'comprobante', 'nota',
        'registrado_por', 'registrado_en', 'anulado_por', 'anulado_en', 'motivo_anulacion',
    ];

    protected $casts = [
        'registrado_en' => 'datetime',
        'anulado_en'    => 'datetime',
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulado_por');
    }

    public function medioLabel(): string
    {
        return self::MEDIOS[$this->medio] ?? (string) $this->medio;
    }
}
