<?php

declare(strict_types=1);

namespace Sgso\Reglas;

/**
 * Clave para decidir si dos textos son "el mismo" al importar: minusculas, sin
 * tildes ni dieresis y con la enie como n. Es lo que hace la collation
 * utf8mb4_unicode_ci de la base, para detectar dentro del archivo lo que el
 * UNIQUE rechazaria despues. Puro; usa un mapa explicito para no depender de intl.
 */
final class ClaveDeComparacion
{
    private const MAPA = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c', 'ã' => 'a', 'õ' => 'o', 'å' => 'a', 'ý' => 'y', 'ÿ' => 'y',
    ];

    public static function de(string $texto): string
    {
        return strtr(mb_strtolower($texto, 'UTF-8'), self::MAPA);
    }
}
