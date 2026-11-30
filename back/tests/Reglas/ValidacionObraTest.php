<?php

declare(strict_types=1);

namespace Sgso\Tests\Reglas;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sgso\Reglas\ValidacionObra;

#[CoversClass(ValidacionObra::class)]
final class ValidacionObraTest extends TestCase
{
    /** @return array<string,mixed> */
    private static function valida(): array
    {
        return [
            'nombre' => 'Edificio Demo',
            'tipo' => 'Edificio',
            'ubicacion' => 'Rosario, Santa Fe',
            'encargado' => 'Ana Prueba',
            'fechaInicio' => '2026-03-01',
            'presupuesto' => '1500000.50',
        ];
    }

    public function testUnaObraCorrectaNoTieneErrores(): void
    {
        self::assertSame([], ValidacionObra::errores(self::valida()));
    }

    public function testLosCamposVaciosOFaltantesSonObligatorios(): void
    {
        $errores = ValidacionObra::errores(['nombre' => '   ', 'tipo' => null]);

        self::assertSame(
            ['nombre', 'tipo', 'ubicacion', 'encargado', 'fechaInicio', 'presupuesto'],
            array_keys($errores)
        );
        self::assertSame(['Obligatorio'], array_values(array_unique($errores)));
    }

    public function testLaFechaDebeExistir(): void
    {
        $datos = ['fechaInicio' => '2026-02-31'] + self::valida();
        self::assertSame(['fechaInicio' => 'Formato esperado: YYYY-MM-DD'], ValidacionObra::errores($datos));
    }

    public function testUnaFechaPasadaEsValidaParaLaRegla(): void
    {
        $datos = ['fechaInicio' => '2001-01-01'] + self::valida();
        self::assertSame([], ValidacionObra::errores($datos));
    }

    public function testElPresupuestoDebeSerNumerico(): void
    {
        $datos = ['presupuesto' => 'mucho'] + self::valida();
        self::assertSame(['presupuesto' => 'Debe ser un número'], ValidacionObra::errores($datos));

        self::assertSame([], ValidacionObra::errores(['presupuesto' => 1000] + self::valida()));
    }

    public function testLosLargosMaximosSonLosDeLasColumnas(): void
    {
        $justo = [
            'nombre' => str_repeat('a', 150), 'tipo' => str_repeat('a', 100),
            'ubicacion' => str_repeat('a', 255), 'encargado' => str_repeat('a', 150),
        ] + self::valida();
        self::assertSame([], ValidacionObra::errores($justo));

        $pasado = [
            'nombre' => str_repeat('a', 151), 'tipo' => str_repeat('a', 101),
            'ubicacion' => str_repeat('a', 256), 'encargado' => str_repeat('a', 151),
        ] + self::valida();
        self::assertSame([
            'nombre' => 'Máximo 150 caracteres',
            'tipo' => 'Máximo 100 caracteres',
            'ubicacion' => 'Máximo 255 caracteres',
            'encargado' => 'Máximo 150 caracteres',
        ], ValidacionObra::errores($pasado));
    }

    public function testElLargoSeCuentaEnCaracteresNoEnBytes(): void
    {
        $datos = ['nombre' => str_repeat('ñ', 150)] + self::valida();
        self::assertSame([], ValidacionObra::errores($datos));
    }

    public function testElPresupuestoUsaElMismoFormatoQueElFront(): void
    {
        foreach (['1e5', '1,5', ' ', '.5', '5.', '--1', '0x1A'] as $malo) {
            $esperado = trim($malo) === '' ? 'Obligatorio' : 'Debe ser un número';
            self::assertSame(['presupuesto' => $esperado], ValidacionObra::errores(['presupuesto' => $malo] + self::valida()), $malo);
        }
        foreach (['0', '-10', ' 12.5 ', '9999999999999.99'] as $bueno) {
            self::assertSame([], ValidacionObra::errores(['presupuesto' => $bueno] + self::valida()), $bueno);
        }
    }

    public function testElPresupuestoDebeEntrarEnDecimal15Con2(): void
    {
        $fuera = ['presupuesto' => 'Fuera de rango: hasta 13 dígitos enteros y 2 decimales'];
        foreach (['10000000000000', '-10000000000000', '1.234', '0.001'] as $malo) {
            self::assertSame($fuera, ValidacionObra::errores(['presupuesto' => $malo] + self::valida()), $malo);
        }
    }
}
