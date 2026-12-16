<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Listado de pagos (Systeme.io y manuales) con filtros: estado, origen, medio, moneda, empresa,
 * texto (pagador, empresa, comprobante o id de transacción) y rango de fechas.
 */
class ConsultaPagos
{
    public const ORIGENES = [
        'systeme' => 'Systeme.io',
        'manual'  => 'Contrato (manual)',
    ];

    public const FILTROS = ['q', 'estado', 'origen', 'medio', 'moneda', 'empresa', 'desde', 'hasta'];

    public function consulta(array $f): Builder
    {
        $q = Pago::query()
            ->with(['venta.personaPagadora', 'venta.empresaPagadora', 'venta.detalles', 'manual.contrato.programa'])
            ->select('pago.*')
            ->join('venta', 'venta.id', '=', 'pago.venta_id')
            ->leftJoin('pago_manual', 'pago_manual.pago_id', '=', 'pago.id');

        if (filled($f['estado'] ?? null) && array_key_exists($f['estado'], Pago::ESTADOS)) {
            $q->where('pago.estado', $f['estado']);
        }
        if (($f['origen'] ?? null) === 'manual') {
            $q->where('pago.proveedor', Pago::PROVEEDOR_MANUAL);
        } elseif (($f['origen'] ?? null) === 'systeme') {
            $q->where('pago.proveedor', '!=', Pago::PROVEEDOR_MANUAL);
        }
        if (filled($f['medio'] ?? null)) {
            // Medio visible: el detalle del pago manual o el del proveedor
            $q->where(fn ($w) => $w->where('pago_manual.medio', $f['medio'])
                ->orWhere(fn ($x) => $x->whereNull('pago_manual.id')->where('pago.medio', $f['medio'])));
        }
        if (filled($f['moneda'] ?? null)) {
            $q->where('pago.moneda', strtoupper((string) $f['moneda']));
        }
        if (filled($f['empresa'] ?? null) && ctype_digit((string) $f['empresa'])) {
            $q->where('venta.empresa_pagadora_id', (int) $f['empresa']);
        }
        // Días en hora de Chile, comparados en UTC
        if ($desde = \App\Support\Fecha::inicioDia($f['desde'] ?? null)) {
            $q->where('pago.fecha', '>=', $desde);
        }
        if ($hasta = \App\Support\Fecha::finDia($f['hasta'] ?? null)) {
            $q->where('pago.fecha', '<', $hasta);
        }
        if (filled($f['q'] ?? null)) {
            $texto = '%' . mb_strtolower(trim((string) $f['q'])) . '%';
            $concat = DB::connection()->getDriverName() === 'sqlite' ? "persona.nombres || ' ' || persona.apellidos" : "CONCAT(persona.nombres, ' ', persona.apellidos)";
            $q->leftJoin('persona', 'persona.id', '=', 'venta.persona_pagadora_id')
                ->leftJoin('empresa', 'empresa.id', '=', 'venta.empresa_pagadora_id')
                ->where(fn ($w) => $w
                    ->whereRaw("LOWER($concat) like ?", [$texto])
                    ->orWhereRaw('LOWER(persona.email) like ?', [$texto])
                    ->orWhereRaw('LOWER(empresa.razon_social) like ?', [$texto])
                    ->orWhereRaw('LOWER(pago_manual.comprobante) like ?', [$texto])
                    ->orWhereRaw('LOWER(pago.id_transaccion) like ?', [$texto]));
        }

        return $q->orderByDesc('pago.fecha')->orderByDesc('pago.id');
    }

    /** Importe aprobado por moneda del filtro (nunca se suman monedas distintas). */
    public function totales(array $f): Collection
    {
        $f['estado'] = 'aprobado';

        return $this->consulta($f)->reorder()
            // select() reemplaza el «pago.*» del listado: MySQL exige columnas agrupadas
            ->toBase()->select(DB::raw('pago.moneda as moneda, COUNT(*) as pagos, SUM(pago.monto) as importe'))
            ->groupBy('pago.moneda')->orderBy('pago.moneda')->get();
    }

    public function monedas(): Collection
    {
        return DB::table('pago')->distinct()->orderBy('moneda')->pluck('moneda');
    }

    public function empresas(): Collection
    {
        return DB::table('empresa')->whereIn('id', DB::table('venta')->whereNotNull('empresa_pagadora_id')->select('empresa_pagadora_id'))
            ->orderBy('razon_social')->get(['id', 'razon_social']);
    }

}
