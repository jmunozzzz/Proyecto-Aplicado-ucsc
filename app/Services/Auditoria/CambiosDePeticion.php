<?php

namespace App\Services\Auditoria;

use Illuminate\Database\Eloquent\Model;

/**
 * Anota, durante una petición que se audita por ruta, qué registros se crearon, modificaron o
 * eliminaron con Eloquent y qué columnas cambiaron (solo los nombres, nunca los valores).
 * Lo alimentan los eventos de Eloquent (AppServiceProvider) y lo lee el middleware RegistrarActividad.
 */
class CambiosDePeticion
{
    private const MAXIMO = 10;

    private bool $activo = false;

    /** @var list<array{tabla: string, id: int|string|null, tipo: string, campos: list<string>}> */
    private array $cambios = [];

    private ?Model $primerCreado = null;

    public function iniciar(): void
    {
        $this->activo = true;
        $this->cambios = [];
        $this->primerCreado = null;
    }

    public function detener(): void
    {
        $this->activo = false;
    }

    public function activo(): bool
    {
        return $this->activo;
    }

    public function anotar(string $tipo, Model $modelo): void
    {
        if (! $this->activo) {
            return;
        }

        if ($tipo === 'creacion') {
            $this->primerCreado ??= $modelo;
        }

        $campos = [];
        if ($tipo === 'modificacion') {
            $ignorados = array_merge((array) config('actividad.campos_ignorados', []), $modelo->getHidden());
            $campos = array_values(array_diff(array_keys($modelo->getChanges()), $ignorados));
            if ($campos === []) {
                return;
            }
        }

        if (count($this->cambios) >= self::MAXIMO) {
            return;
        }

        $this->cambios[] = ['tabla' => $modelo->getTable(), 'id' => $modelo->getKey(), 'tipo' => $tipo, 'campos' => $campos];
    }

    /** @return list<array{tabla: string, id: int|string|null, tipo: string, campos: list<string>}> */
    public function cambios(): array
    {
        return $this->cambios;
    }

    public function primerCreado(): ?Model
    {
        return $this->primerCreado;
    }
}
