<?php

declare(strict_types=1);

namespace Sgso\Tests\Integracion;

use PHPUnit\Framework\Attributes\CoversClass;
use Sgso\ImportacionController;

/** Importacion inicial desde CSV (E-02): todo o nada, con todos los errores a la vista. */
#[CoversClass(ImportacionController::class)]
final class ImportacionTest extends CasoConBase
{
    /** @return array<string,string> */
    private static function obra(string $nombre = 'Edificio Demo', string $ubicacion = 'Rosario, Santa Fe'): array
    {
        return [
            'nombre' => $nombre, 'tipo' => 'Edificio', 'ubicacion' => $ubicacion,
            'encargado' => 'Ana Prueba', 'fechaInicio' => '2026-03-01', 'presupuesto' => '1500000.50',
        ];
    }

    private function cantidad(string $tabla): int
    {
        return (int) $this->base()->query('SELECT COUNT(*) FROM ' . $tabla)->fetchColumn();
    }

    public function testImportaObrasCreadasConAvanceCero(): void
    {
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [
            self::obra('  Obra A  '), self::obra('Obra B'),
        ]]));

        self::assertSame(201, $r['codigo']);
        self::assertSame(['creadas' => 2], $r['cuerpo']);
        $filas = $this->base()->query('SELECT nombre, estado, avance, presupuesto FROM proyecto ORDER BY id_proyecto')->fetchAll();
        self::assertSame('Obra A', $filas[0]['nombre']);
        self::assertSame('creada', $filas[0]['estado']);
        self::assertEquals(0, $filas[0]['avance']);
        self::assertEquals(1500000.5, $filas[0]['presupuesto']);
    }

    public function testUnaFechaPasadaSeAcepta(): void
    {
        $fila = ['fechaInicio' => '2020-01-15'] + self::obra();
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [$fila]]));

        self::assertSame(201, $r['codigo']);
    }

    public function testUnaFilaMalaNoInsertaNinguna(): void
    {
        $mala = ['presupuesto' => 'mucho', 'fechaInicio' => '2026-13-01'] + self::obra('Obra B');
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [self::obra('Obra A'), $mala, ['nombre' => 'x']]]));

        self::assertSame(422, $r['codigo']);
        self::assertSame(0, $this->cantidad('proyecto'));
        // Se informan todos los errores, no solo el primero.
        self::assertContains(
            ['fila' => 2, 'columna' => 'fechaInicio', 'mensaje' => 'Formato esperado: YYYY-MM-DD'],
            $r['cuerpo']['errores']
        );
        self::assertContains(
            ['fila' => 2, 'columna' => 'presupuesto', 'mensaje' => 'Debe ser un número'],
            $r['cuerpo']['errores']
        );
        self::assertContains(['fila' => 3, 'columna' => 'tipo', 'mensaje' => 'Obligatorio'], $r['cuerpo']['errores']);
        self::assertSame('No se importó nada: hay ' . count($r['cuerpo']['errores']) . ' errores', $r['cuerpo']['error']);
    }

    public function testObraDuplicadaContraLaBase(): void
    {
        $this->crearProyecto('en_ejecucion', 'Edificio Demo');
        $this->base()->exec("UPDATE proyecto SET ubicacion = 'rosario, santa fe'");

        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [self::obra('EDIFICIO demo')]]));

        self::assertSame(422, $r['codigo']);
        self::assertSame(
            [['fila' => 1, 'columna' => 'nombre', 'mensaje' => 'Obra ya existente']],
            $r['cuerpo']['errores']
        );
        self::assertSame(1, $this->cantidad('proyecto'));
    }

    public function testObraRepetidaEnElArchivoCitaLaPrimeraFila(): void
    {
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [
            self::obra('Obra A'), self::obra('Obra B'), self::obra(' obra a '),
        ]]));

        self::assertSame(422, $r['codigo']);
        self::assertSame(
            [['fila' => 3, 'columna' => 'nombre', 'mensaje' => 'Repetido: es igual a la fila 1']],
            $r['cuerpo']['errores']
        );
        self::assertSame(0, $this->cantidad('proyecto'));
    }

    public function testSinFilasOConMasDeQuinientas(): void
    {
        foreach ([[], ['filas' => []], ['filas' => 'x']] as $cuerpo) {
            $r = $this->capturar(fn () => $this->importador()->obras($cuerpo));
            self::assertSame(422, $r['codigo']);
            self::assertSame(
                [['fila' => null, 'columna' => null, 'mensaje' => 'El archivo no tiene filas para importar']],
                $r['cuerpo']['errores']
            );
        }

        $filas = array_fill(0, 501, self::obra());
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => $filas]));
        self::assertSame(422, $r['codigo']);
        self::assertSame(
            [['fila' => null, 'columna' => null, 'mensaje' => 'El archivo tiene más de 500 filas. Partilo en varios']],
            $r['cuerpo']['errores']
        );
        self::assertSame(0, $this->cantidad('proyecto'));
    }

    public function testImportaMateriales(): void
    {
        $r = $this->capturar(fn () => $this->importador()->materiales(['filas' => [
            ['nombre' => ' Arena ', 'unidad' => 'm3'], ['nombre' => 'Cal', 'unidad' => 'bolsa'],
        ]]));

        self::assertSame(201, $r['codigo']);
        self::assertSame(['creadas' => 2], $r['cuerpo']);
        self::assertSame('Arena', $this->base()->query('SELECT nombre FROM material ORDER BY id_material')->fetchColumn());
    }

    public function testMaterialDuplicadoYMalosNoInsertanNinguno(): void
    {
        $this->crearMaterial('Cemento', 'bolsa');

        $r = $this->capturar(fn () => $this->importador()->materiales(['filas' => [
            ['nombre' => 'Arena', 'unidad' => 'm3'],
            ['nombre' => 'cemento', 'unidad' => 'kg'],
            ['nombre' => 'ARENA', 'unidad' => 'm3'],
            ['nombre' => 'Ripio', 'unidad' => str_repeat('u', 31)],
        ]]));

        self::assertSame(422, $r['codigo']);
        self::assertSame([
            ['fila' => 2, 'columna' => 'nombre', 'mensaje' => 'Ya existe un material con ese nombre'],
            ['fila' => 3, 'columna' => 'nombre', 'mensaje' => 'Repetido: es igual a la fila 1'],
            ['fila' => 4, 'columna' => 'unidad', 'mensaje' => 'Máximo 30 caracteres'],
        ], $r['cuerpo']['errores']);
        self::assertSame(1, $this->cantidad('material'));
    }

    public function testRepetidoSinDistinguirTildesDaRepetidoYNoErrorDeBase(): void
    {
        $r = $this->capturar(fn () => $this->importador()->materiales(['filas' => [
            ['nombre' => 'Hormigón', 'unidad' => 'm3'], ['nombre' => 'Hormigon', 'unidad' => 'm3'],
        ]]));

        self::assertSame(422, $r['codigo']);
        self::assertSame(
            [['fila' => 2, 'columna' => 'nombre', 'mensaje' => 'Repetido: es igual a la fila 1']],
            $r['cuerpo']['errores']
        );
        self::assertSame('No se importó nada: hay 1 error', $r['cuerpo']['error']);

        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [
            self::obra('Hormigón', 'Córdoba'), self::obra('Hormigon', 'Cordoba'),
        ]]));
        self::assertSame(
            [['fila' => 2, 'columna' => 'nombre', 'mensaje' => 'Repetido: es igual a la fila 1']],
            $r['cuerpo']['errores']
        );
    }

    public function testNombreQueLaBaseConsideraIgualDa422YNoInsertaNada(): void
    {
        // "o" y "ő" son distintos para ClaveDeComparacion pero iguales para
        // utf8mb4_unicode_ci: el UNIQUE de material.nombre corta el segundo INSERT.
        $antes = (int) $this->base()->query('SELECT COUNT(*) FROM material')->fetchColumn();
        $r = $this->capturar(fn () => $this->importador()->materiales(['filas' => [
            ['nombre' => 'Ladrillo o', 'unidad' => 'u'], ['nombre' => 'Ladrillo ő', 'unidad' => 'u'],
        ]]));

        self::assertSame(422, $r['codigo']);
        self::assertNull($r['cuerpo']['errores'][0]['fila']);
        self::assertSame('nombre', $r['cuerpo']['errores'][0]['columna']);
        self::assertSame($antes, (int) $this->base()->query('SELECT COUNT(*) FROM material')->fetchColumn());
    }

    public function testPresupuestoFueraDeRangoYFilasQueNoSonLista(): void
    {
        $fila = ['presupuesto' => '10000000000000'] + self::obra();
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [$fila]]));
        self::assertSame(
            [['fila' => 1, 'columna' => 'presupuesto', 'mensaje' => 'Fuera de rango: hasta 13 dígitos enteros y 2 decimales']],
            $r['cuerpo']['errores']
        );

        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => ['a' => self::obra()]]));
        self::assertSame(422, $r['codigo']);
        self::assertSame('El archivo no tiene filas para importar', $r['cuerpo']['errores'][0]['mensaje']);
    }

    public function testLasCeldasNumericasSeConviertenYLasDemasSonVacias(): void
    {
        $fila = ['tipo' => true, 'encargado' => ['x'], 'presupuesto' => 1500] + self::obra();
        $r = $this->capturar(fn () => $this->importador()->obras(['filas' => [$fila]]));

        self::assertSame([
            ['fila' => 1, 'columna' => 'tipo', 'mensaje' => 'Obligatorio'],
            ['fila' => 1, 'columna' => 'encargado', 'mensaje' => 'Obligatorio'],
        ], $r['cuerpo']['errores']);
    }

    private function importador(): ImportacionController
    {
        return new ImportacionController($this->base());
    }
}
