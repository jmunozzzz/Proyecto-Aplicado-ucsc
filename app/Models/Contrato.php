<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Oportunidad comercial / contrato con una empresa (tabla `contrato`).
 * Etapas permitidas por el CHECK de la tabla: propuesta, negociacion, ganada, perdida.
 * No se elimina (la referencia venta.contrato_id): se marca como perdida.
 */
class Contrato extends Model
{
    protected $table = 'contrato';
    public $timestamps = false;

    public const ETAPA_PROPUESTA = 'propuesta';
    public const ETAPA_NEGOCIACION = 'negociacion';
    public const ETAPA_GANADA = 'ganada';
    public const ETAPA_PERDIDA = 'perdida';

    public const ETAPAS = [
        self::ETAPA_PROPUESTA   => 'Propuesta',
        self::ETAPA_NEGOCIACION => 'Negociación',
        self::ETAPA_GANADA      => 'Ganada',
        self::ETAPA_PERDIDA     => 'Perdida',
    ];

    /** Etapas en curso (aún sin cierre). */
    public const ETAPAS_ABIERTAS = [self::ETAPA_PROPUESTA, self::ETAPA_NEGOCIACION];

    protected $fillable = [
        'empresa_id',
        'programa_id',
        'participantes',
        'valor',
        'moneda',
        'etapa',
        'motivo_perdida',
        'vendedor_id',
        'fecha_propuesta',
        'fecha_cierre',
    ];

    protected $casts = [
        'participantes'   => 'integer',
        'valor'           => 'decimal:2',
        'fecha_propuesta' => 'date',
        'fecha_cierre'    => 'date',
    ];

    public function etapaLabel(): string
    {
        return self::ETAPAS[$this->etapa] ?? (string) $this->etapa;
    }

    public function estaAbierta(): bool
    {
        return in_array($this->etapa, self::ETAPAS_ABIERTAS, true);
    }

    /** Nombre visible del responsable comercial (persona vinculada o cuenta local del panel). */
    public function vendedorNombre(): ?string
    {
        $usuario = $this->vendedor;
        if ($usuario === null) {
            return null;
        }
        if ($usuario->persona) {
            return trim($usuario->persona->nombres . ' ' . $usuario->persona->apellidos);
        }
        if ($usuario->proveedor_auth === Usuario::PROVEEDOR_LOCAL) {
            $sujeto = trim((string) $usuario->sujeto_auth);
            $cuenta = ctype_digit($sujeto)
                ? User::query()->find((int) $sujeto)
                : User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($sujeto)])->first();

            return $cuenta?->name;
        }

        return null;
    }

    // Relaciones
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'vendedor_id');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'contrato_id');
    }

    /** Cupo de licencias (se crea al ganar la oportunidad). */
    public function cupo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CupoContrato::class, 'contrato_id');
    }
}
