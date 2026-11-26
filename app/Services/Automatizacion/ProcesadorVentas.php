<?php

namespace App\Services\Automatizacion;

use App\Models\Pago;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Services\Auditoria\RegistroAuditoria;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ventas de Systeme.io (SALE_NEW / SALE_CANCELED) → venta, venta_detalle y pago.
 *
 * Idempotente: la venta se identifica por order.id (venta.id_systeme_pedido, único) y el pago por
 * (proveedor «systeme.io», id_transaccion «order:{id}», único). Un reenvío no duplica nada.
 *
 * Monto: pricePlan.amount en la unidad mínima de la moneda (convención de Stripe, a validar con la
 * primera venta real; configurable en config/services.php): CLP y otras sin decimales tal cual,
 * el resto dividido por 100. Debe llamarse dentro de una transacción.
 */
class ProcesadorVentas
{
    public const PROVEEDOR = 'systeme.io';

    public function __construct(private RegistroAuditoria $auditoria) {}

    /** @return array{resultado: string, venta_id: int} */
    public function nueva(array $p): array
    {
        $venta = $this->ventaExistente($p);
        if ($venta !== null) {
            return ['resultado' => 'duplicado', 'venta_id' => $venta->id];
        }

        $venta = $this->crearVenta($p);
        $monto = $this->monto($p, $venta->moneda);
        if ($monto > 0) {
            Pago::query()->create($this->datosPago($p, $venta, $monto, 'aprobado'));
        }

        $this->auditoria->registrarSistema('creacion', 'venta.systeme', $venta->id);
        Log::info('Venta de Systeme.io registrada', ['venta_id' => $venta->id, 'monto' => $monto, 'moneda' => $venta->moneda]);

        return ['resultado' => 'procesado', 'venta_id' => $venta->id];
    }

    /** @return array{resultado: string, venta_id: int} */
    public function cancelada(array $p): array
    {
        $venta = $this->ventaExistente($p) ?? $this->crearVenta($p); // la anulación puede llegar antes que la venta
        $pago = Pago::query()->where('proveedor', self::PROVEEDOR)->where('id_transaccion', $this->transaccion($p))->lockForUpdate()->first();

        if ($pago === null) {
            $monto = $this->monto($p, $venta->moneda);
            if ($monto > 0) {
                Pago::query()->create($this->datosPago($p, $venta, $monto, 'anulado'));
            }
        } elseif ($pago->estado === 'anulado') {
            return ['resultado' => 'duplicado', 'venta_id' => $venta->id];
        } else {
            $pago->update(['estado' => 'anulado']);
        }

        $this->auditoria->registrarSistema('modificacion', 'venta.systeme.anulacion', $venta->id);
        Log::info('Venta de Systeme.io anulada', ['venta_id' => $venta->id]);

        return ['resultado' => 'procesado', 'venta_id' => $venta->id];
    }

    /** Monto en unidades de la moneda (no en centavos). */
    public function monto(array $p, string $moneda): float
    {
        $bruto = $this->valor($p, ['pricePlan.amount', 'orderItem.pricePlan.amount', 'orderItems.0.pricePlan.amount', 'order.pricePlan.amount']);
        if (! is_numeric($bruto)) {
            return 0.0;
        }
        $sinDecimales = in_array($moneda, (array) config('services.systeme.ventas_monedas_sin_decimales', ['CLP']), true);
        $divisor = $sinDecimales ? 1 : max(1, (int) config('services.systeme.ventas_divisor', 100));

        return round((float) $bruto / $divisor, 2);
    }

    // ── Internos ──

    private function ventaExistente(array $p): ?Venta
    {
        return Venta::query()->where('id_systeme_pedido', $this->pedido($p))->lockForUpdate()->first();
    }

    private function crearVenta(array $p): Venta
    {
        $moneda = strtoupper((string) ($this->valor($p, ['pricePlan.currency', 'orderItem.pricePlan.currency', 'orderItems.0.pricePlan.currency', 'order.currency', 'currency']) ?: 'CLP'));
        if (! preg_match('/^[A-Z]{3}$/', $moneda)) {
            throw new DomainException('Moneda no válida en la venta.');
        }

        $venta = Venta::query()->create([
            'persona_pagadora_id' => $this->persona($p)->id,
            'fecha'               => $this->fecha($this->valor($p, ['order.createdAt', 'createdAt'])) ?? now(),
            'moneda'              => $moneda,
            'canal'               => 'systeme.io',
            'campana'             => $this->texto($this->valor($p, ['funnelStep.funnel.name', 'order.funnelStep.funnel.name'])),
            'cupon'               => $this->texto($this->valor($p, ['coupon.code', 'order.coupon.code'])),
            'id_systeme_pedido'   => $this->pedido($p),
        ]);

        // Detalle: cada curso comprado que corresponda a un programa del catálogo
        // (orderItem con resources, o una lista orderItems; el curso como objeto {id} o como ID)
        $items = is_array($p['orderItems'] ?? null) && array_is_list($p['orderItems']) ? $p['orderItems'] : [$p['orderItem'] ?? []];
        $cursos = collect($items)->flatMap(fn ($item) => (array) data_get($item, 'resources', []))
            ->map(fn ($r) => data_get($r, 'course.id') ?? (is_scalar($r['course'] ?? null) ? $r['course'] : null))
            ->filter()->map(fn ($id) => (string) $id)->unique();
        $programas = $cursos->isEmpty() ? collect() : Programa::query()->whereIn('id_systeme_curso', $cursos->all())->get();
        $monto = $this->monto($p, $moneda);
        foreach ($programas->values() as $i => $programa) {
            VentaDetalle::query()->create([
                'venta_id'        => $venta->id,
                'programa_id'     => $programa->id,
                'descripcion'     => mb_substr((string) ($this->valor($p, ['pricePlan.name', 'orderItem.pricePlan.name', 'orderItems.0.pricePlan.name']) ?: $programa->nombre), 0, 1000),
                'cantidad'        => 1,
                'precio_unitario' => $i === 0 ? $monto : 0, // un plan con varios cursos: el precio va en el primero
                'descuento'       => 0,
            ]);
        }

        return $venta;
    }

    private function datosPago(array $p, Venta $venta, float $monto, string $estado): array
    {
        return [
            'venta_id'       => $venta->id,
            'monto'          => $monto,
            'moneda'         => $venta->moneda,
            'medio'          => match (mb_strtolower((string) $this->valor($p, ['customer.paymentProcessor', 'order.paymentProcessor', 'paymentProcessor']))) {
                'stripe'                    => 'stripe',
                'mercadopago', 'mercado_pago' => 'mercado_pago',
                default                     => 'otro',
            },
            'proveedor'      => self::PROVEEDOR,
            'id_transaccion' => $this->transaccion($p),
            'estado'         => $estado,
            'fecha'          => $this->fecha($this->valor($p, ['order.createdAt', 'createdAt'])) ?? now(),
            'comision'       => 0,
        ];
    }

    /** Pagador: por contacto de Systeme.io, luego por correo; si no existe, se registra como lead. */
    private function persona(array $p): Persona
    {
        $contactoId = $this->valor($p, ['customer.contactId', 'customer.contact.id', 'contact.id']);
        $email = mb_strtolower(trim((string) $this->valor($p, ['customer.email', 'customer.contact.email', 'contact.email'])));

        if ($contactoId !== null && ($persona = Persona::query()->where('id_systeme_contacto', (string) $contactoId)->first())) {
            return $persona;
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('La venta no trae el correo del cliente.');
        }
        $coincidencias = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->get();
        if ($coincidencias->count() > 1) {
            throw new DomainException('El correo del cliente pertenece a varias personas: revisar en Personas.');
        }
        if ($persona = $coincidencias->first()) {
            if ($contactoId !== null && blank($persona->id_systeme_contacto)) {
                $persona->update(['id_systeme_contacto' => (string) $contactoId]);
            }

            return $persona;
        }

        // Campos como objeto {slug: valor} o como lista [{slug, value}] (formato de los contactos)
        $campos = (array) ($this->valor($p, ['customer.fields', 'customer.contact.fields', 'contact.fields']) ?? []);
        if (array_is_list($campos)) {
            $campos = collect($campos)->filter(fn ($c) => is_array($c) && isset($c['slug']))->mapWithKeys(fn ($c) => [$c['slug'] => $c['value'] ?? null])->all();
        }

        return Persona::query()->create([
            'nombres'             => $this->texto($campos['first_name'] ?? null) ?? 'Cliente',
            'apellidos'           => $this->texto($campos['surname'] ?? $campos['last_name'] ?? null) ?? 'Systeme.io',
            'email'               => $email,
            'origen_lead'         => 'systeme.io',
            'estado'              => 'lead',
            'id_systeme_contacto' => $contactoId !== null ? (string) $contactoId : null,
        ]);
    }

    /** Primer valor no vacío entre varias rutas (tolera variaciones de la versión de esquema). */
    private function valor(array $p, array $rutas): mixed
    {
        foreach ($rutas as $ruta) {
            $v = data_get($p, $ruta);
            if ($v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    private function pedido(array $p): string
    {
        $id = $this->valor($p, ['order.id', 'orderId']);
        if (! is_scalar($id) || (string) $id === '') {
            throw new DomainException('La venta no trae order.id.');
        }

        return (string) $id;
    }

    private function transaccion(array $p): string
    {
        return 'order:' . $this->pedido($p);
    }

    private function texto(mixed $v): ?string
    {
        return is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, 255) : null;
    }

    private function fecha(mixed $v): ?Carbon
    {
        try {
            return is_string($v) && $v !== '' ? Carbon::parse($v)->setTimezone(config('app.timezone')) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
