<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Empresa;
use App\Models\Licencia;
use Illuminate\Database\Eloquent\Model;

/**
 * Rutas anidadas bajo /empresas/{empresa}/...: el registro hijo debe pertenecer a la empresa
 * de la URL. Si no pertenece se responde 404 (no 403), para no revelar que el registro existe
 * en otra empresa al cambiar el número en la dirección.
 */
trait VerificaPertenenciaEmpresa
{
    /**
     * Registros con la empresa en una columna propia (por defecto `empresa_id`):
     * contactos, KPI, oportunidades, historial laboral, reportes, cargas de nómina, cupos…
     */
    protected function asegurarDeEmpresa(Empresa $empresa, Model $registro, string $columna = 'empresa_id'): void
    {
        abort_unless((int) $registro->getAttribute($columna) === (int) $empresa->id, 404);
    }

    /** Las licencias no guardan la empresa: pertenecen a ella a través de su cupo de contrato. */
    protected function asegurarLicenciaDeEmpresa(Empresa $empresa, Licencia $licencia): void
    {
        abort_unless((int) $licencia->cupo()->value('empresa_id') === (int) $empresa->id, 404);
    }
}
