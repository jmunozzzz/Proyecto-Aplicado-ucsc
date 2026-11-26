<?php

namespace App\Services\Privacidad;

use App\Models\Empresa;
use InvalidArgumentException;

/**
 * Textos legales vigentes de config/privacidad.php (consentimiento individual y declaración de
 * encargo B2B), con los marcadores reemplazados. Lo que se registra en `consentimiento` es el
 * texto ya armado y su versión, para que un cambio posterior del archivo no altere lo aceptado.
 */
class TextosLegales
{
    public const CONSENTIMIENTO_INDIVIDUAL = 'consentimiento_individual';
    public const ENCARGO_EMPRESA = 'encargo_empresa';

    /**
     * @return array{clave: string, version: string, estado: string, es_borrador: bool, base_legal: string, finalidad: string, titulo: string, texto: string}
     */
    public function vigente(string $clave, ?Empresa $empresa = null): array
    {
        $config = config("privacidad.textos.{$clave}");
        if (! is_array($config)) {
            throw new InvalidArgumentException("No existe el texto legal «{$clave}» en config/privacidad.php.");
        }

        $responsable = (array) config('privacidad.responsable', []);
        $reemplazos = [
            '{responsable}'     => (string) ($responsable['nombre'] ?? ''),
            '{rut_responsable}' => (string) ($responsable['rut'] ?? ''),
            '{correo_derechos}' => (string) ($responsable['correo_derechos'] ?? ''),
            '{plazo_dias}'      => (string) config('privacidad.plazos.respuesta_dias', 30),
            '{empresa}'         => $empresa ? $empresa->razon_social . ' (RUT ' . $empresa->rutFormateado() . ')' : '[Empresa]',
        ];

        return [
            'clave'       => $clave,
            'version'     => (string) $config['version'],
            'estado'      => (string) ($config['estado'] ?? 'borrador'),
            'es_borrador' => ($config['estado'] ?? 'borrador') !== 'aprobado',
            'base_legal'  => (string) $config['base_legal'],
            'finalidad'   => (string) $config['finalidad'],
            'titulo'      => (string) $config['titulo'],
            'texto'       => $this->unirLineas(strtr(trim((string) $config['texto']), $reemplazos)),
        ];
    }

    /**
     * En config/privacidad.php los textos se escriben cortados a ~95 caracteres para leerlos en el
     * editor. Se unen esas líneas y se conservan los párrafos (línea en blanco) y los puntos
     * numerados («1. …»).
     */
    private function unirLineas(string $texto): string
    {
        $texto = preg_replace('/[ \t]*\n[ \t]+/', "\n", $texto) ?? $texto;

        return preg_replace('/(?<=\S)\n(?!\n|\d+\.\s|\[)/u', ' ', $texto) ?? $texto;
    }

    /** Hay algún texto legal todavía en borrador (se avisa en pantalla). */
    public function hayBorradores(): bool
    {
        foreach (array_keys((array) config('privacidad.textos', [])) as $clave) {
            if ($this->vigente($clave)['es_borrador']) {
                return true;
            }
        }

        return false;
    }
}
