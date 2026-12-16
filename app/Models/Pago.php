<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pago extends Model
{
    /** Proveedor de los pagos registrados a mano en el panel (contratos con empresas). */
    public const PROVEEDOR_MANUAL = 'manual';

    public const ESTADOS = [
        'aprobado'    => 'Aprobado',
        'pendiente'   => 'Pendiente',
        'rechazado'   => 'Rechazado',
        'anulado'     => 'Anulado',
        'reembolsado' => 'Reembolsado',
    ];

    public const MEDIOS = [
        'transferencia' => 'Transferencia',
        'mercado_pago'  => 'Mercado Pago',
        'stripe'        => 'Stripe',
        'otro'          => 'Otro',
    ];

    protected $table = 'pago';
    public $timestamps = false;

    protected $fillable = [
        'venta_id',
        'monto',
        'moneda',
        'medio',
        'proveedor',
        'id_transaccion',
        'estado',
        'fecha',
        'comision',
    ];

    protected $casts = [
        'monto'    => 'decimal:2',
        'comision' => 'decimal:2',
        'fecha'    => 'datetime',
    ];

    // Relaciones
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    public function manual(): HasOne
    {
        return $this->hasOne(PagoManual::class, 'pago_id');
    }

    public function esManual(): bool
    {
        return $this->proveedor === self::PROVEEDOR_MANUAL;
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    /** Medio visible: el detalle del pago manual (depósito, cheque…) o el del proveedor. */
    public function medioLabel(): string
    {
        return $this->esManual() && $this->manual ? $this->manual->medioLabel() : (self::MEDIOS[$this->medio] ?? (string) $this->medio);
    }
}
