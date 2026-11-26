<?php

namespace App\Services\Nominas;

use DomainException;

/**
 * Lee una planilla de nómina en CSV.
 *
 * - Codificación: UTF-8 (con o sin BOM). Si el archivo no es UTF-8 válido (Excel en Windows
 *   guarda en Windows-1252), se convierte y se avisa.
 * - Separador: «;» o «,», detectado en la línea de encabezados.
 * - Encabezados sin distinguir mayúsculas, tildes ni espacios, con sinónimos
 *   («Correo» → email, «Área» → area, «Fecha de ingreso» → fecha_inicio…).
 * - Omite líneas completamente vacías.
 */
class LectorCsvNomina
{
    /** Columnas de la plantilla, en orden. */
    public const COLUMNAS = ['rut', 'nombres', 'apellidos', 'email', 'telefono', 'cargo', 'area', 'nivel_jerarquico', 'centro_costo', 'fecha_inicio'];

    public const OBLIGATORIAS = ['nombres', 'apellidos', 'email', 'cargo', 'area', 'nivel_jerarquico'];

    public const MAX_FILAS = 2000;

    private const SINONIMOS = [
        'run' => 'rut', 'rut_colaborador' => 'rut',
        'nombre' => 'nombres', 'primer_nombre' => 'nombres',
        'apellido' => 'apellidos', 'apellido_paterno' => 'apellidos',
        'correo' => 'email', 'correo_electronico' => 'email', 'e_mail' => 'email', 'mail' => 'email', 'email_corporativo' => 'email',
        'fono' => 'telefono', 'celular' => 'telefono', 'movil' => 'telefono', 'telefono_movil' => 'telefono',
        'puesto' => 'cargo',
        'departamento' => 'area', 'gerencia_area' => 'area',
        'nivel' => 'nivel_jerarquico', 'nivel_jerarquico_cargo' => 'nivel_jerarquico',
        'centro_de_costo' => 'centro_costo', 'cc' => 'centro_costo', 'centro_costos' => 'centro_costo',
        'fecha_de_inicio' => 'fecha_inicio', 'fecha_ingreso' => 'fecha_inicio', 'fecha_de_ingreso' => 'fecha_inicio', 'inicio' => 'fecha_inicio',
    ];

    /**
     * @return array{separador: string, avisos: list<string>, filas: list<array{numero: int, datos: array<string, string>, crudos: array<string, string>}>}
     *
     * @throws DomainException si el archivo no se puede leer como nómina
     */
    public function leer(string $contenido): array
    {
        $avisos = [];

        if (str_starts_with($contenido, "\xEF\xBB\xBF")) {
            $contenido = substr($contenido, 3);
        } elseif (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
            $avisos[] = 'El archivo no estaba en UTF-8: se leyó como Windows-1252 (Excel). Revisa que las tildes se vean bien.';
        }

        $contenido = str_replace(["\r\n", "\r"], "\n", $contenido);
        if (trim($contenido) === '') {
            throw new DomainException('El archivo está vacío.');
        }

        $primeraLinea = strtok($contenido, "\n");
        $separador = substr_count($primeraLinea, ';') >= substr_count($primeraLinea, ',') ? ';' : ',';

        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, $contenido);
        rewind($flujo);

        $encabezados = fgetcsv($flujo, 0, $separador, '"', '');
        $mapa = [];
        $originales = [];
        foreach ((array) $encabezados as $i => $titulo) {
            $clave = $this->normalizarEncabezado((string) $titulo);
            $originales[$i] = trim((string) $titulo);
            if (in_array($clave, self::COLUMNAS, true) && ! in_array($clave, $mapa, true)) {
                $mapa[$i] = $clave;
            }
        }

        $faltan = array_diff(self::OBLIGATORIAS, $mapa);
        if ($faltan !== []) {
            fclose($flujo);
            throw new DomainException('Faltan columnas obligatorias: ' . implode(', ', $faltan)
                . '. Descarga la plantilla para ver el formato (separador «;» o «,»).');
        }

        $ignoradas = array_diff_key($originales, $mapa);
        if (array_filter($ignoradas) !== []) {
            $avisos[] = 'Se ignoraron columnas desconocidas: ' . implode(', ', array_filter($ignoradas)) . '.';
        }

        $filas = [];
        $numero = 1;
        while (($valores = fgetcsv($flujo, 0, $separador, '"', '')) !== false) {
            $numero++;
            if ($valores === [null] || trim(implode('', array_map('strval', $valores))) === '') {
                continue;
            }
            if (count($filas) >= self::MAX_FILAS) {
                fclose($flujo);
                throw new DomainException('La planilla supera el máximo de ' . self::MAX_FILAS . ' filas por carga: divídela en varios archivos.');
            }

            $datos = array_fill_keys(self::COLUMNAS, '');
            $crudos = [];
            foreach ($valores as $i => $valor) {
                $valor = trim((string) $valor);
                $crudos[$originales[$i] ?? 'columna_' . ($i + 1)] = $valor;
                if (isset($mapa[$i])) {
                    $datos[$mapa[$i]] = $valor;
                }
            }
            $filas[] = ['numero' => $numero, 'datos' => $datos, 'crudos' => $crudos];
        }
        fclose($flujo);

        if ($filas === []) {
            throw new DomainException('La planilla no tiene filas de colaboradores bajo los encabezados.');
        }

        return ['separador' => $separador, 'avisos' => $avisos, 'filas' => $filas];
    }

    /** «Correo Electrónico» → correo_electronico → email */
    public function normalizarEncabezado(string $titulo): string
    {
        $t = mb_strtolower(trim($titulo));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $t = trim(preg_replace('/[^a-z0-9]+/', '_', $t) ?? '', '_');

        return self::SINONIMOS[$t] ?? $t;
    }

    /** Plantilla de ejemplo (UTF-8 con BOM, separador «;») con datos ficticios. */
    public static function plantilla(): string
    {
        $lineas = [
            self::COLUMNAS,
            ['12.345.678-5', 'Camila Andrea', 'Rojas Pérez', 'camila.rojas@empresa.cl', '+56 9 1234 5678', 'Jefa de Ventas', 'Comercial', 'jefatura', 'CC-100', '2024-03-01'],
            ['', 'Diego', 'Muñoz Soto', 'diego.munoz@empresa.cl', '', 'Ejecutivo de Ventas', 'Comercial', 'operativo', '', '15-07-2025'],
        ];

        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, "\xEF\xBB\xBF");
        foreach ($lineas as $linea) {
            fputcsv($flujo, $linea, ';', '"', '');
        }
        rewind($flujo);
        $csv = stream_get_contents($flujo);
        fclose($flujo);

        return $csv;
    }
}
