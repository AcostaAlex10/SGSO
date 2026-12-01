<?php

declare(strict_types=1);

namespace Sgso\Reglas;

/**
 * Valor de una celda recibida por JSON, como texto. Un string se usa tal cual,
 * un entero o decimal se pasa a texto, y cualquier otra cosa (null, bool,
 * arreglo, objeto) cuenta como vacia. Los decimales se escriben con
 * json_encode para no depender de `precision`: (string) 9999999999999.99 da
 * "10000000000000" y el simulador del front ve "9999999999999.99".
 */
final class Celda
{
    public static function comoTexto(mixed $valor): string
    {
        if (is_string($valor)) {
            return $valor;
        }
        if (is_int($valor)) {
            return (string) $valor;
        }
        if (is_float($valor)) {
            $texto = json_encode($valor);
            return $texto === false ? '' : $texto;
        }
        return '';
    }
}
