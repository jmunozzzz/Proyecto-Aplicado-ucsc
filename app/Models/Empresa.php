<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Empresa cliente o prospecto. Campos alineados con la tabla `empresa`:
 * rut único (formato 12345678-K), rubro, tamaño, región y ciudad obligatorios;
 * estado prospecto / cliente_activo / ex_cliente; etiquetas como arreglo JSON.
 */
class Empresa extends Model
{
    protected $table = 'empresa';
    public $timestamps = false;

    public const ESTADO_PROSPECTO = 'prospecto';
    public const ESTADO_CLIENTE_ACTIVO = 'cliente_activo';
    public const ESTADO_EX_CLIENTE = 'ex_cliente';

    /** Valores permitidos por el CHECK de la tabla, con su etiqueta visible. */
    public const ESTADOS = [
        self::ESTADO_PROSPECTO      => 'Prospecto',
        self::ESTADO_CLIENTE_ACTIVO => 'Cliente activo',
        self::ESTADO_EX_CLIENTE     => 'Ex cliente',
    ];

    /** Tramos de colaboradores permitidos por el CHECK de la tabla. */
    public const TAMANOS = [
        '1-49'     => '1 a 49 colaboradores',
        '50-199'   => '50 a 199 colaboradores',
        '200-999'  => '200 a 999 colaboradores',
        '1000+'    => '1.000 o más colaboradores',
    ];

    /** Sugerencias para el campo región (texto libre: admite empresas fuera de Chile). */
    public const REGIONES_CHILE = [
        'Arica y Parinacota', 'Tarapacá', 'Antofagasta', 'Atacama', 'Coquimbo', 'Valparaíso',
        'Metropolitana de Santiago', "Libertador General Bernardo O'Higgins", 'Maule', 'Ñuble', 'Biobío',
        'La Araucanía', 'Los Ríos', 'Los Lagos', 'Aysén del General Carlos Ibáñez del Campo',
        'Magallanes y de la Antártica Chilena',
    ];

    /** Sugerencias para el campo origen (texto libre). */
    public const ORIGENES_SUGERIDOS = ['Landing', 'Referido', 'Evento', 'LinkedIn', 'Systeme.io', 'Prospección directa'];

    protected $fillable = [
        'rut',
        'razon_social',
        'nombre_fantasia',
        'rubro_id',
        'tamano',
        'region',
        'ciudad',
        'estado',
        'origen',
        'usa_franquicia_sence',
        'objetivos_y_dolores',
        'etiquetas',
        'id_systeme_subcuenta',
    ];

    protected $casts = [
        'usa_franquicia_sence' => 'boolean',
        'etiquetas'            => 'array',
        'fecha_alta'           => 'datetime',
        'systeme_vinculada_en' => 'datetime',
    ];

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    public function tamanoLabel(): string
    {
        return self::TAMANOS[$this->tamano] ?? (string) $this->tamano;
    }

    public function rutFormateado(): string
    {
        return Rut::formatear($this->rut);
    }

    /** Nombre para mostrar: fantasía si existe, si no la razón social. */
    public function nombreVisible(): string
    {
        return $this->nombre_fantasia ?: $this->razon_social;
    }

    /**
     * Tablas que referencian a la empresa (todas con ON DELETE RESTRICT) y la etiqueta
     * (singular y plural) con que se informan cuando impiden eliminarla.
     */
    public const DEPENDENCIAS = [
        'contacto_empresa'   => ['columna' => 'empresa_id',          'etiqueta' => ['contacto', 'contactos']],
        'contrato'           => ['columna' => 'empresa_id',          'etiqueta' => ['oportunidad comercial', 'oportunidades comerciales']],
        'kpi_empresa'        => ['columna' => 'empresa_id',          'etiqueta' => ['indicador de impacto', 'indicadores de impacto']],
        'historial_laboral'  => ['columna' => 'empresa_id',          'etiqueta' => ['vínculo laboral', 'vínculos laborales']],
        'inscripcion'        => ['columna' => 'empresa_id',          'etiqueta' => ['inscripción', 'inscripciones']],
        'cohorte'            => ['columna' => 'empresa_id',          'etiqueta' => ['cohorte', 'cohortes']],
        'venta'              => ['columna' => 'empresa_pagadora_id', 'etiqueta' => ['venta', 'ventas']],
        'objetivo_pdi'       => ['columna' => 'empresa_id',          'etiqueta' => ['objetivo de PDI', 'objetivos de PDI']],
        'regla_automatica'   => ['columna' => 'empresa_id',          'etiqueta' => ['regla automática', 'reglas automáticas']],
        'reporte_programado' => ['columna' => 'empresa_id',          'etiqueta' => ['reporte programado', 'reportes programados']],
        'usuario_rol'        => ['columna' => 'empresa_id',          'etiqueta' => ['rol de usuario', 'roles de usuario']],
        'auditoria_acceso'   => ['columna' => 'empresa_id',          'etiqueta' => ['registro de auditoría', 'registros de auditoría']],
        'operacion_systeme'  => ['columna' => 'empresa_id',          'etiqueta' => ['operación en Systeme.io', 'operaciones en Systeme.io']],
        'consentimiento'     => ['columna' => 'empresa_id',          'etiqueta' => ['declaración de encargo de datos', 'declaraciones de encargo de datos']],
        'cupo_contrato'      => ['columna' => 'empresa_id',          'etiqueta' => ['cupo de licencias', 'cupos de licencias']],
        'carga_nomina'       => ['columna' => 'empresa_id',          'etiqueta' => ['carga de nómina', 'cargas de nómina']],
    ];

    /** Nombre de la etiqueta corporativa en Systeme.io (p. ej. «empresa-76086428-5»). */
    public function etiquetaSystemeSugerida(): string
    {
        return 'empresa-' . strtolower((string) $this->rut);
    }

    public function vinculadaConSysteme(): bool
    {
        return $this->systeme_tag_id !== null && $this->systeme_tag_id !== '';
    }

    /**
     * Registros que impiden eliminar la empresa, como textos «2 contactos», «1 cohorte»…
     * (solo las tablas con filas). Omite tablas que no existen en el entorno.
     *
     * @return list<string>
     */
    public function dependencias(): array
    {
        $resultado = [];
        foreach (self::DEPENDENCIAS as $tabla => $dep) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($tabla)) {
                continue;
            }
            $cantidad = \Illuminate\Support\Facades\DB::table($tabla)->where($dep['columna'], $this->getKey())->count();
            if ($cantidad > 0) {
                $resultado[] = $cantidad . ' ' . $dep['etiqueta'][$cantidad === 1 ? 0 : 1];
            }
        }

        return $resultado;
    }

    // Relaciones
    public function contactos(): HasMany
    {
        return $this->hasMany(ContactoEmpresa::class, 'empresa_id');
    }

    public function rubro(): BelongsTo
    {
        return $this->belongsTo(Rubro::class, 'rubro_id');
    }

    public function historialLaboral(): HasMany
    {
        return $this->hasMany(HistorialLaboral::class, 'empresa_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'empresa_id');
    }

    public function contratos(): HasMany
    {
        return $this->hasMany(Contrato::class, 'empresa_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(KpiEmpresa::class, 'empresa_id');
    }

    public function reglasAutomaticas(): HasMany
    {
        return $this->hasMany(ReglaAutomatica::class, 'empresa_id');
    }

    public function reportesProgramados(): HasMany
    {
        return $this->hasMany(ReporteProgramado::class, 'empresa_id');
    }

    public function cupos(): HasMany
    {
        return $this->hasMany(CupoContrato::class, 'empresa_id');
    }

    public function operacionesSysteme(): HasMany
    {
        return $this->hasMany(OperacionSysteme::class, 'empresa_id');
    }

    public function usuarioRoles(): HasMany
    {
        return $this->hasMany(UsuarioRol::class, 'empresa_id');
    }
}
