<?php

declare(strict_types=1);

namespace Sgso\Tests\Reglas;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sgso\Reglas\ClaveDeComparacion;

#[CoversClass(ClaveDeComparacion::class)]
final class ClaveDeComparacionTest extends TestCase
{
    public function testIgnoraMayusculasYTildes(): void
    {
        self::assertSame('hormigon', ClaveDeComparacion::de('Hormigón'));
        self::assertSame(ClaveDeComparacion::de('Hormigon'), ClaveDeComparacion::de('HORMIGÓN'));
    }

    public function testLaEnieCuentaComoN(): void
    {
        self::assertSame('cano', ClaveDeComparacion::de('Caño'));
        self::assertSame('pinguino', ClaveDeComparacion::de('PINGÜINO'));
    }

    public function testOtrasLetrasConTildeTambienSeIgualan(): void
    {
        // Mismo resultado que el simulador del front (NFD sin marcas).
        $casos = ['ç' => 'c', 'ã' => 'a', 'õ' => 'o', 'å' => 'a', 'ý' => 'y', 'ÿ' => 'y',
            'Ç' => 'c', 'Ã' => 'a', 'Õ' => 'o', 'Å' => 'a', 'Ý' => 'y', 'Ÿ' => 'y'];
        foreach ($casos as $letra => $esperada) {
            self::assertSame($esperada, ClaveDeComparacion::de($letra), $letra);
        }
    }

    public function testRespetaLoDemas(): void
    {
        self::assertSame('cano 1/2', ClaveDeComparacion::de('Caño 1/2'));
        self::assertNotSame(ClaveDeComparacion::de('Arena fina'), ClaveDeComparacion::de('Arena'));
        self::assertSame('', ClaveDeComparacion::de(''));
    }
}
