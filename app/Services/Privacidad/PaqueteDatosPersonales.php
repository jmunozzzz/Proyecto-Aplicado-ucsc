<?php

namespace App\Services\Privacidad;

use App\Models\Persona;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paquete con los datos personales de una persona, para los derechos de acceso y portabilidad:
 * JSON estructurado, de uso común y legible por máquina. Incluye qué datos se tratan, con qué
 * base legal, de dónde vienen y a quién se comunican (Systeme.io).
 *
 * Solo lee: no modifica nada. Omite las tablas que no existan en el entorno.
 */
class PaqueteDatosPersonales
{
    public const FORMATO = 'neuromanagement.datos-personales/v1';

    /** @return array<string, mixed> */
    public function armar(Persona $persona): array
    {
        $id = $persona->id;

        return [
            'formato'     => self::FORMATO,
            'generado_en' => now()->toIso8601String(),
            'responsable' => array_intersect_key((array) config('privacidad.responsable', []), array_flip(['nombre', 'rut', 'correo_derechos'])),

            'titular' => [
                'id'                 => $id,
                'nombres'            => $persona->nombres,
                'apellidos'          => $persona->apellidos,
                'email'              => $persona->email,
                'telefono'           => $persona->telefono,
                'documento'          => array_filter([
                    'tipo'   => $persona->tipo_documento,
                    'numero' => $persona->numero_documento,
                    'pais'   => $persona->pais_documento,
                ]) ?: null,
                'pais'               => $persona->pais,
                'region'             => $persona->region,
                'ciudad'             => $persona->ciudad,
                'fecha_nacimiento'   => $persona->fecha_nacimiento?->format('Y-m-d'),
                'genero'             => $persona->genero,
                'nivel_educacional'  => $persona->nivel_educacional,
                'linkedin'           => $persona->linkedin,
                'origen'             => $persona->origen_lead,
                'estado'             => $persona->estado,
                'registrado_en'      => $this->fecha($persona->creado_en),
                'tratamiento_bloqueado_desde' => $this->fecha($persona->bloqueada_en),
            ],

            'bases_legales' => $this->filas('consentimiento', fn () => DB::table('consentimiento as c')
                ->leftJoin('empresa as e', 'e.id', '=', 'c.empresa_id')
                ->where('c.persona_id', $id)->orderBy('c.otorgado_en')
                ->get(['c.finalidad', 'c.base_legal', 'e.razon_social as empresa', 'c.version_texto', 'c.texto_aceptado', 'c.otorgado_en', 'c.revocado_en', 'c.medio'])),

            'historial_laboral' => $this->filas('historial_laboral', fn () => DB::table('historial_laboral as h')
                ->leftJoin('empresa as e', 'e.id', '=', 'h.empresa_id')
                ->where('h.persona_id', $id)->orderBy('h.fecha_inicio')
                ->get(['e.razon_social as empresa', 'h.cargo', 'h.area', 'h.nivel_jerarquico', 'h.fecha_inicio', 'h.fecha_fin'])),

            'inscripciones' => $this->filas('inscripcion', fn () => DB::table('inscripcion as i')
                ->join('cohorte as c', 'c.id', '=', 'i.cohorte_id')
                ->join('programa as p', 'p.id', '=', 'c.programa_id')
                ->where('i.persona_id', $id)->orderBy('i.fecha')
                ->get(['p.nombre as programa', 'c.nombre as cohorte', 'i.fecha', 'i.via', 'i.financiamiento', 'i.estado', 'i.avance_pct', 'i.nota_final', 'i.fecha_termino', 'i.ultimo_ingreso'])),

            'modulos_completados' => $this->filas('modulo_completado', fn () => DB::table('modulo_completado as mc')
                ->leftJoin('modulo as m', 'm.id', '=', 'mc.modulo_id')
                ->leftJoin('programa as p', 'p.id', '=', 'm.programa_id')
                ->where('mc.persona_id', $id)->orderBy('mc.completado_en')
                ->get(['p.nombre as programa', 'm.titulo as modulo', 'mc.completado_en'])),

            'matriculas_plataforma_cursos' => $this->filas('inscripcion_systeme', fn () => DB::table('inscripcion_systeme')
                ->where('persona_id', $id)->orderBy('fecha_matricula')
                ->get(['curso_nombre_systeme as curso', 'email_contacto as correo', 'fecha_matricula', 'systeme_activo as acceso_activo'])),

            'solicitudes_de_reunion' => $this->filas('solicitud_reunion', fn () => DB::table('solicitud_reunion')
                ->where('persona_id', $id)->orderBy('solicitado_en')
                ->get(['nombre_completo', 'email', 'empresa', 'cargo', 'tamano_organizacion', 'desafio', 'estado', 'notas_reunion', 'solicitado_en'])),

            'reuniones' => $this->filas('reunion', fn () => DB::table('reunion as r')
                ->join('solicitud_reunion as s', 's.id', '=', 'r.solicitud_reunion_id')
                ->where('s.persona_id', $id)->orderBy('r.inicio')
                ->get(['r.invitado_nombre', 'r.invitado_email', 'r.estado', 'r.inicio', 'r.fin', 'r.cancelada_en'])),

            'interacciones_de_marketing' => $this->filas('interaccion_marketing', fn () => DB::table('interaccion_marketing')
                ->where('persona_id', $id)->orderBy('fecha')
                ->get(['fuente', 'campana', 'utm_source', 'utm_medium', 'utm_campaign', 'evento', 'etapa_embudo', 'fecha'])),

            'compras' => $this->filas('venta', fn () => DB::table('venta')
                ->where('persona_pagadora_id', $id)->orderBy('fecha')
                ->get(['fecha', 'moneda', 'canal', 'campana', 'cupon'])),

            'solicitudes_de_derechos' => $this->filas('solicitud_datos', fn () => DB::table('solicitud_datos')
                ->where('persona_id', $id)->orderBy('fecha')
                ->get(['tipo', 'canal', 'fecha', 'estado', 'respondida_en'])),

            'comunicacion_a_terceros' => array_values(array_filter([
                $persona->id_systeme_contacto ? [
                    'destinatario' => 'Systeme.io',
                    'finalidad'    => 'Plataforma de cursos: acceso, matrícula y avance',
                    'datos'        => ['nombre', 'correo', 'teléfono', 'matrículas', 'módulos completados'],
                ] : null,
            ])),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function filas(string $tabla, callable $consulta): array
    {
        if (! Schema::hasTable($tabla)) {
            return [];
        }

        return collect($consulta())
            ->map(fn ($fila) => array_map(fn ($v) => $v instanceof \DateTimeInterface ? $this->fecha($v) : $v, (array) $fila))
            ->values()->all();
    }

    private function fecha(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return ($valor instanceof \DateTimeInterface ? Carbon::instance($valor) : Carbon::parse($valor))->toIso8601String();
    }
}
