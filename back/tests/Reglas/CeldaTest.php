<?php

declare(strict_types=1);

namespace Sgso\Tests\Reglas;

use PHPUnit\Framework\TestCase;
use Sgso\Reglas\Celda;

final class CeldaTest extends TestCase
{
    public function testTextoQuedaIgual(): void
    {
        self::assertSame(' Galpón ', Celda::comoTexto(' Galpón '));
    }

    public function testEnteroPasaATexto(): void
    {
        self::assertSame('1500', Celda::comoTexto(1500));
    }

    public function testDecimalConservaTodosLosDigitos(): void
    {
        // Con (string) daria "10000000000000" por precision=14 y caeria fuera de rango.
        self::assertSame('9999999999999.99', Celda::comoTexto(9999999999999.99));
        self::assertSame('1234567890123.45', Celda::comoTexto(1234567890123.45));
    }

    public function testOtrosTiposSonVacio(): void
    {
        self::assertSame('', Celda::comoTexto(null));
        self::assertSame('', Celda::comoTexto(true));
        self::assertSame('', Celda::comoTexto(['a']));
    }
}
