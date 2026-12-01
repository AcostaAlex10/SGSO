<?php

declare(strict_types=1);

namespace Sgso\Reglas;

/**
 * Reglas de un registro de obra que comparten el alta manual y la importacion
 * (E-02). Puro: no toca la base ni la red. Quedan fuera la geocodificacion y
 * "la fecha no puede ser anterior a hoy": el alta manual las suma por su cuenta
 * y la importacion no las aplica.
 *
 * Los largos son los de las columnas de `proyecto` en `back/sql/schema.sql`.
 */
final class ValidacionObra
{
    /** @var array<string,int> campo => largo maximo de la columna */
    public const LARGOS = [
        'nombre' => 150,
        'tipo' => 100,
        'ubicacion' => 255,
        'encargado' => 150,
    ];

    public const CAMPOS_OBLIGATORIOS = ['nombre', 'tipo', 'ubicacion', 'encargado', 'fechaInicio', 'presupuesto'];

    /**
     * @param array<string,mixed> $datos
     * @return array<string,string> mensaje por campo; vacio si todo esta bien
     */
    public static function errores(array $datos): array
    {
        $errores = [];

        foreach (self::CAMPOS_OBLIGATORIOS as $campo) {
            if (trim(self::texto($datos[$campo] ?? null)) === '') {
                $errores[$campo] = 'Obligatorio';
            }
        }

        // Sin trim: se valida el valor tal cual llega.
        if (!isset($errores['fechaInicio']) && !Fecha::esValida(self::texto($datos['fechaInicio']))) {
            $errores['fechaInicio'] = 'Formato esperado: YYYY-MM-DD';
        }

        if (!isset($errores['presupuesto'])) {
            $mensaje = self::errorDePresupuesto(trim(self::texto($datos['presupuesto'])));
            if ($mensaje !== null) {
                $errores['presupuesto'] = $mensaje;
            }
        }

        foreach (self::LARGOS as $campo => $maximo) {
            if (!isset($errores[$campo]) && mb_strlen(self::texto($datos[$campo])) > $maximo) {
                $errores[$campo] = 'Máximo ' . $maximo . ' caracteres';
            }
        }

        return $errores;
    }

    /**
     * Mismo criterio que el simulador del front: `-?\d+(\.\d+)?` y que entre en
     * DECIMAL(15,2) (hasta 13 enteros y 2 decimales).
     */
    private static function errorDePresupuesto(string $valor): ?string
    {
        if (preg_match('/^-?(\d+)(?:\.(\d+))?$/', $valor, $m) !== 1) {
            return 'Debe ser un número';
        }
        if (strlen(ltrim($m[1], '0')) > 13 || strlen($m[2] ?? '') > 2) {
            return 'Fuera de rango: hasta 13 dígitos enteros y 2 decimales';
        }

        return null;
    }

    /** Texto o numero se usan; cualquier otra cosa (null, bool, arreglo, objeto) cuenta como vacio. */
    private static function texto(mixed $valor): string
    {
        return Celda::comoTexto($valor);
    }
}
