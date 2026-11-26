<?php

namespace App\Support;

/**
 * Normaliza números escritos en formato chileno ("1.234.567,89") o internacional ("1234567.89")
 * a la forma que acepta la validación numérica y la base ("1234567.89").
 */
final class NumeroDecimal
{
    public static function normalizar(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $texto = str_replace([' ', "\u{00A0}", '$'], '', trim($valor));
        if ($texto === '') {
            return null;
        }

        if (str_contains($texto, ',')) {
            // Coma decimal: los puntos son separadores de miles
            $texto = str_replace(',', '.', str_replace('.', '', $texto));
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $texto)) {
            // Solo puntos agrupando de a tres ("1.500.000"): miles, no decimales
            $texto = str_replace('.', '', $texto);
        }

        return $texto;
    }
}
