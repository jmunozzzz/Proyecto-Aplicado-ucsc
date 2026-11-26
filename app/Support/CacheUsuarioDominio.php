<?php

namespace App\Support;

use App\Models\Usuario;
use Closure;

/**
 * Memoria de User::usuarioDominio() durante una sola petición (o un solo job de la cola).
 *
 * Resolver la cuenta de dominio cuesta entre 2 y 5 consultas, y en una misma petición se pide
 * varias veces: cada Gate, cada sección de AdminNavigation y cada servicio que firma «quién lo hizo».
 * Se registra como scoped en AppServiceProvider, así que Laravel la descarta al terminar cada
 * petición y antes de cada job; además se vacía cuando cambia un User, Usuario, UsuarioRol o Persona,
 * para que nunca responda con datos de vinculación o roles anteriores a un cambio.
 */
class CacheUsuarioDominio
{
    /** @var array<string, Usuario|null> */
    private array $resueltos = [];

    /**
     * @param  Closure(): ?Usuario  $resolver
     */
    public function recordar(string $clave, Closure $resolver): ?Usuario
    {
        if (! array_key_exists($clave, $this->resueltos)) {
            $this->resueltos[$clave] = $resolver();
        }

        return $this->resueltos[$clave];
    }

    public function olvidar(): void
    {
        $this->resueltos = [];
    }
}
