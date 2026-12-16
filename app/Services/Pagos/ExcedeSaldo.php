<?php

namespace App\Services\Pagos;

use DomainException;

/** El monto de un pago supera el saldo del contrato: se puede registrar igual, confirmándolo. */
class ExcedeSaldo extends DomainException
{
    public function __construct(public readonly string $monto, public readonly string $saldo, public readonly string $moneda)
    {
        parent::__construct('El monto supera el saldo pendiente del contrato.');
    }
}
