<?php

declare(strict_types=1);

namespace Sgso\Reglas;

/**
 * Reglas de un material del catalogo, compartidas por el alta manual y la
 * importacion (E-02). Largos de `material` en `back/sql/schema.sql`.
 */
final class ValidacionMaterial
{
    /** @var array<string,int> campo => largo maximo de la columna */
    public const LARGOS = ['nombre' => 120, 'unidad' => 30];

    /**
     * @param array<string,mixed> $datos
     * @return array<string,string> mensaje por campo; vacio si todo esta bien
     */
    public static function errores(array $datos): array
    {
        $errores = [];

        foreach (self::LARGOS as $campo => $maximo) {
            $bruto = $datos[$campo] ?? null;
            $valor = Celda::comoTexto($bruto);
            if (trim($valor) === '') {
                $errores[$campo] = 'Obligatorio';
            } elseif (mb_strlen($valor) > $maximo) {
                $errores[$campo] = 'Máximo ' . $maximo . ' caracteres';
            }
        }

        return $errores;
    }
}
