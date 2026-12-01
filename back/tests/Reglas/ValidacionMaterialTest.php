<?php

declare(strict_types=1);

namespace Sgso\Tests\Reglas;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sgso\Reglas\ValidacionMaterial;

#[CoversClass(ValidacionMaterial::class)]
final class ValidacionMaterialTest extends TestCase
{
    public function testUnMaterialCorrectoNoTieneErrores(): void
    {
        self::assertSame([], ValidacionMaterial::errores(['nombre' => 'Cemento', 'unidad' => 'bolsa']));
    }

    public function testNombreYUnidadSonObligatorios(): void
    {
        self::assertSame(
            ['nombre' => 'Obligatorio', 'unidad' => 'Obligatorio'],
            ValidacionMaterial::errores(['nombre' => '  '])
        );
    }

    public function testLosLargosMaximos(): void
    {
        self::assertSame([], ValidacionMaterial::errores(['nombre' => str_repeat('a', 120), 'unidad' => str_repeat('a', 30)]));
        self::assertSame(
            ['nombre' => 'Máximo 120 caracteres', 'unidad' => 'Máximo 30 caracteres'],
            ValidacionMaterial::errores(['nombre' => str_repeat('a', 121), 'unidad' => str_repeat('a', 31)])
        );
    }
}
