<?php

namespace App\Services\Pagos;

use App\Models\Contrato;
use App\Models\Pago;
use App\Models\PagoManual;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Services\Auditoria\RegistroAuditoria;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cobros de contratos con empresas: pagos registrados a mano (transferencia, depósito, cheque…),
 * saldo de cada contrato y anulación. Cada pago crea su venta (canal «contrato») y su pago
 * aprobado con proveedor «manual», así Ventas e ingresos lo cuenta sin cambios. Nunca se borra
 * un pago: se anula con motivo y deja de contar.
 */
class CobrosContrato
{
    public const CANAL = 'contrato';

    public function __construct(private RegistroAuditoria $auditoria) {}

    // ── Saldos ──

    /**
     * Valor, pagado y saldo de cada contrato (en la moneda del contrato).
     *
     * @param  iterable<Contrato>  $contratos
     * @return Collection<int, array{valor: string, pagado: string, saldo: string, porcentaje: int, pagos: int}>
     */
    public function saldos(iterable $contratos): Collection
    {
        $contratos = collect($contratos)->keyBy('id');
        if ($contratos->isEmpty()) {
            return collect();
        }

        $pagado = DB::table('pago')
            ->join('venta', 'venta.id', '=', 'pago.venta_id')
            ->whereIn('venta.contrato_id', $contratos->keys())
            ->where('pago.estado', 'aprobado')
            ->groupBy('venta.contrato_id', 'pago.moneda')
            ->selectRaw('venta.contrato_id as contrato_id, pago.moneda as moneda, SUM(pago.monto) as total, COUNT(*) as pagos')
            ->get()
            ->groupBy('contrato_id');

        return $contratos->map(function (Contrato $c) use ($pagado) {
            // Solo cuentan los pagos en la moneda del contrato (se registran siempre así)
            $fila = $pagado->get($c->id, collect())->firstWhere('moneda', $c->moneda);
            $valor = $this->dec($c->getRawOriginal('valor') ?? $c->valor);
            $total = $this->dec($fila->total ?? '0');
            $saldo = bcsub($valor, $total, 2);

            return [
                'valor'      => $valor,
                'pagado'     => $total,
                'saldo'      => bccomp($saldo, '0', 2) > 0 ? $saldo : '0.00',
                'exceso'     => bccomp($saldo, '0', 2) < 0 ? bcmul($saldo, '-1', 2) : '0.00',
                'porcentaje' => bccomp($valor, '0', 2) > 0 ? (int) min(100, floor((float) bcdiv(bcmul($total, '100', 4), $valor, 4))) : 0,
                'pagos'      => (int) ($fila->pagos ?? 0),
            ];
        });
    }

    public function saldo(Contrato $contrato): array
    {
        return $this->saldos([$contrato])->get($contrato->id);
    }

    /** Contratos ganados con valor y saldo pendiente, los cerrados hace más tiempo primero. */
    public function porCobrar(): Collection
    {
        $contratos = Contrato::query()
            ->with(['empresa', 'programa'])
            ->where('etapa', Contrato::ETAPA_GANADA)
            ->where('valor', '>', 0)
            ->orderByRaw('fecha_cierre is null')->orderBy('fecha_cierre')->orderBy('id')
            ->get();

        $saldos = $this->saldos($contratos);

        return $contratos
            ->map(fn (Contrato $c) => (object) array_merge(['contrato' => $c], $saldos->get($c->id)))
            ->filter(fn ($f) => bccomp($f->saldo, '0', 2) > 0)
            ->values();
    }

    // ── Registrar y anular ──

    /**
     * @param  array{monto: string|float, fecha: CarbonInterface, medio: string, comprobante: ?string, nota: ?string}  $datos
     *
     * @throws ExcedeSaldo si el monto supera el saldo y no se confirmó
     * @throws DomainException si el contrato no está ganado o el comprobante ya se usó
     */
    public function registrar(Contrato $contrato, array $datos, User $user, bool $confirmarExceso = false): Pago
    {
        if ($contrato->etapa !== Contrato::ETAPA_GANADA) {
            throw new DomainException('Solo se registran pagos de contratos ganados.');
        }
        if (! array_key_exists($datos['medio'], PagoManual::MEDIOS)) {
            throw new DomainException('Medio de pago no válido.');
        }

        $monto = $this->dec($datos['monto']);
        if (bccomp($monto, '0', 2) <= 0) {
            throw new DomainException('El monto debe ser mayor que cero.');
        }

        $comprobante = filled($datos['comprobante'] ?? null) ? trim((string) $datos['comprobante']) : null;
        $usuarioId = $user->usuarioDominio()?->id;

        return DB::transaction(function () use ($contrato, $datos, $monto, $comprobante, $usuarioId, $user, $confirmarExceso) {
            // Bloquea el contrato: dos registros a la vez no pueden pasar ambos por el saldo
            Contrato::query()->whereKey($contrato->id)->lockForUpdate()->first();

            if ($comprobante !== null && $this->comprobanteUsado($contrato->empresa_id, $comprobante)) {
                throw new DomainException('El comprobante «' . $comprobante . '» ya está registrado en otro pago de esta empresa.');
            }

            $saldo = $this->saldo($contrato)['saldo'];
            if (bccomp($monto, $saldo, 2) > 0 && ! $confirmarExceso) {
                throw new ExcedeSaldo($monto, $saldo, $contrato->moneda);
            }

            $venta = Venta::query()->create([
                'empresa_pagadora_id' => $contrato->empresa_id,
                'contrato_id'         => $contrato->id,
                'vendedor_id'         => $contrato->vendedor_id,
                'fecha'               => $datos['fecha'],
                'moneda'              => $contrato->moneda,
                'canal'               => self::CANAL,
            ]);

            VentaDetalle::query()->create([
                'venta_id'        => $venta->id,
                'programa_id'     => $contrato->programa_id,
                'descripcion'     => 'Pago del contrato #' . $contrato->id . ($contrato->programa ? ' · ' . $contrato->programa->nombre : ''),
                'cantidad'        => 1,
                'precio_unitario' => $monto,
                'descuento'       => 0,
            ]);

            $pago = Pago::query()->create([
                'venta_id'       => $venta->id,
                'monto'          => $monto,
                'moneda'         => $contrato->moneda,
                // El CHECK de pago.medio solo admite transferencia/otro para pagos fuera de pasarela
                'medio'          => in_array($datos['medio'], ['transferencia', 'deposito'], true) ? 'transferencia' : 'otro',
                'proveedor'      => Pago::PROVEEDOR_MANUAL,
                'id_transaccion' => 'manual-' . Str::uuid(),
                'estado'         => 'aprobado',
                'fecha'          => $datos['fecha'],
                'comision'       => 0,
            ]);

            PagoManual::query()->create([
                'pago_id'        => $pago->id,
                'contrato_id'    => $contrato->id,
                'medio'          => $datos['medio'],
                'comprobante'    => $comprobante,
                'nota'           => filled($datos['nota'] ?? null) ? trim((string) $datos['nota']) : null,
                'registrado_por' => $usuarioId,
                'registrado_en'  => now(),
            ]);

            $this->auditoria->registrar('creacion', 'pago.registro', $pago->id, $contrato->empresa_id, $user, [
                'contrato' => $contrato->id,
                'monto'    => $monto . ' ' . $contrato->moneda,
            ]);

            return $pago;
        });
    }

    public function anular(Pago $pago, string $motivo, User $user): void
    {
        if (! $pago->esManual()) {
            throw new DomainException('Los pagos de Systeme.io se anulan desde Systeme.io.');
        }
        if ($pago->estado !== 'aprobado') {
            throw new DomainException('Este pago ya no está aprobado.');
        }
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new DomainException('Indica el motivo de la anulación.');
        }

        DB::transaction(function () use ($pago, $motivo, $user) {
            $actual = Pago::query()->whereKey($pago->id)->lockForUpdate()->first();
            if ($actual->estado !== 'aprobado') {
                throw new DomainException('Este pago ya no está aprobado.');
            }

            $actual->update(['estado' => 'anulado']);
            PagoManual::query()->where('pago_id', $pago->id)->update([
                'anulado_por'      => $user->usuarioDominio()?->id,
                'anulado_en'       => now(),
                'motivo_anulacion' => mb_substr($motivo, 0, 500),
            ]);

            $this->auditoria->registrar('modificacion', 'pago.anulacion', $pago->id, $pago->venta?->empresa_pagadora_id, $user, [
                'antes' => 'Aprobado', 'despues' => 'Anulado',
            ]);
        });

        $pago->refresh();
    }

    // ── Ayudantes ──

    /** ¿Otro pago vigente (no anulado) de la misma empresa usa ese comprobante? Sin distinguir mayúsculas. */
    private function comprobanteUsado(int $empresaId, string $comprobante): bool
    {
        return DB::table('pago_manual')
            ->join('contrato', 'contrato.id', '=', 'pago_manual.contrato_id')
            ->join('pago', 'pago.id', '=', 'pago_manual.pago_id')
            ->where('contrato.empresa_id', $empresaId)
            ->where('pago.estado', '!=', 'anulado')
            ->whereRaw('LOWER(pago_manual.comprobante) = ?', [mb_strtolower($comprobante)])
            ->exists();
    }

    private function dec(string|float|int|null $valor): string
    {
        return bcadd((string) ($valor ?? '0'), '0', 2);
    }
}
