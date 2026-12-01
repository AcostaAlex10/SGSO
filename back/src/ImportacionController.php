<?php

declare(strict_types=1);

namespace Sgso;

use PDO;
use PDOException;
use Sgso\Reglas\Celda;
use Sgso\Reglas\CicloDeVida;
use Sgso\Reglas\ClaveDeComparacion;
use Sgso\Reglas\ValidacionMaterial;
use Sgso\Reglas\ValidacionObra;
use Throwable;

/**
 * Importacion inicial desde CSV (E-02, RF38): obras y catalogo de materiales.
 *
 * El front parsea el archivo y manda las filas en JSON. Aca se valida todo, se
 * juntan TODOS los errores y, solo si no hay ninguno, se inserta todo en una
 * transaccion: todo o nada. Las reglas de cada fila son las del alta manual
 * (Sgso\Reglas\ValidacionObra / ValidacionMaterial), con dos diferencias
 * pedidas: la fecha de inicio pasada se acepta y la ubicacion no se geocodifica.
 */
final class ImportacionController
{
    public const MAXIMO_FILAS = 500;

    private const CAMPOS_OBRA = ['nombre', 'tipo', 'ubicacion', 'encargado', 'fechaInicio', 'presupuesto'];
    private const CAMPOS_MATERIAL = ['nombre', 'unidad'];

    public function __construct(private PDO $db)
    {
    }

    /** @param array<string,mixed> $cuerpo POST /api/importaciones/obras */
    public function obras(array $cuerpo): void
    {
        $errores = [];
        $filas = $this->filasDelCuerpo($cuerpo, self::CAMPOS_OBRA, $errores);
        if ($filas === null) {
            $this->rechazar($errores);
            return;
        }

        $vistas = [];
        $existe = $this->db->prepare(
            'SELECT COUNT(*) FROM proyecto WHERE LOWER(nombre) = LOWER(?) AND LOWER(ubicacion) = LOWER(?)'
        );

        foreach ($filas as $i => $fila) {
            $numero = $i + 1;
            $malos = ValidacionObra::errores($fila);
            foreach (self::CAMPOS_OBRA as $campo) {
                if (isset($malos[$campo])) {
                    $errores[] = self::error($numero, $campo, $malos[$campo]);
                }
            }

            if (isset($malos['nombre']) || isset($malos['ubicacion'])) {
                continue;
            }

            $clave = ClaveDeComparacion::de($fila['nombre']) . "\0" . ClaveDeComparacion::de($fila['ubicacion']);
            if (isset($vistas[$clave])) {
                $errores[] = self::error($numero, 'nombre', 'Repetido: es igual a la fila ' . $vistas[$clave]);
                continue;
            }
            $vistas[$clave] = $numero;

            $existe->execute([$fila['nombre'], $fila['ubicacion']]);
            if ((int) $existe->fetchColumn() > 0) {
                $errores[] = self::error($numero, 'nombre', 'Obra ya existente');
            }
        }

        if ($errores !== []) {
            $this->rechazar($errores);
            return;
        }

        $this->insertarTodo(
            'INSERT INTO proyecto (nombre, tipo, ubicacion, encargado, fecha_inicio, estado, avance, presupuesto)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            array_map(
                static fn (array $f): array => [
                    $f['nombre'], $f['tipo'], $f['ubicacion'], $f['encargado'], $f['fechaInicio'],
                    CicloDeVida::INICIAL, 0, $f['presupuesto'],
                ],
                $filas
            )
        );
    }

    /** @param array<string,mixed> $cuerpo POST /api/importaciones/materiales */
    public function materiales(array $cuerpo): void
    {
        $errores = [];
        $filas = $this->filasDelCuerpo($cuerpo, self::CAMPOS_MATERIAL, $errores);
        if ($filas === null) {
            $this->rechazar($errores);
            return;
        }

        $vistas = [];
        $existe = $this->db->prepare('SELECT COUNT(*) FROM material WHERE LOWER(nombre) = LOWER(?)');

        foreach ($filas as $i => $fila) {
            $numero = $i + 1;
            $malos = ValidacionMaterial::errores($fila);
            foreach (self::CAMPOS_MATERIAL as $campo) {
                if (isset($malos[$campo])) {
                    $errores[] = self::error($numero, $campo, $malos[$campo]);
                }
            }

            if (isset($malos['nombre'])) {
                continue;
            }

            $clave = ClaveDeComparacion::de($fila['nombre']);
            if (isset($vistas[$clave])) {
                $errores[] = self::error($numero, 'nombre', 'Repetido: es igual a la fila ' . $vistas[$clave]);
                continue;
            }
            $vistas[$clave] = $numero;

            $existe->execute([$fila['nombre']]);
            if ((int) $existe->fetchColumn() > 0) {
                $errores[] = self::error($numero, 'nombre', 'Ya existe un material con ese nombre');
            }
        }

        if ($errores !== []) {
            $this->rechazar($errores);
            return;
        }

        $this->insertarTodo(
            'INSERT INTO material (nombre, unidad) VALUES (?, ?)',
            array_map(static fn (array $f): array => [$f['nombre'], $f['unidad']], $filas)
        );
    }

    /**
     * Las filas del cuerpo, ya recortadas, o null si el archivo entero no sirve
     * (sin filas, o demasiadas); en ese caso `$errores` trae el motivo.
     *
     * A diferencia del alta manual de obra, que guarda el valor tal cual, la
     * importacion recorta (trim) cada celda: un CSV de planilla suele traer
     * espacios de sobra.
     *
     * @param array<string,mixed> $cuerpo
     * @param list<string> $campos
     * @param list<array{fila: ?int, columna: ?string, mensaje: string}> $errores
     * @return list<array<string,string>>|null
     */
    private function filasDelCuerpo(array $cuerpo, array $campos, array &$errores): ?array
    {
        $errores = [];
        $filas = $cuerpo['filas'] ?? null;
        if (!is_array($filas) || $filas === [] || !array_is_list($filas)) {
            $errores[] = self::error(null, null, 'El archivo no tiene filas para importar');
            return null;
        }
        if (count($filas) > self::MAXIMO_FILAS) {
            $errores[] = self::error(null, null, 'El archivo tiene más de ' . self::MAXIMO_FILAS . ' filas. Partilo en varios');
            return null;
        }

        $limpias = [];
        foreach ($filas as $fila) {
            $fila = is_array($fila) ? $fila : [];
            $limpia = [];
            foreach ($campos as $campo) {
                $valor = $fila[$campo] ?? null;
                $limpia[$campo] = trim(Celda::comoTexto($valor));
            }
            $limpias[] = $limpia;
        }

        return $limpias;
    }

    /** @param list<list<mixed>> $filas parametros de cada INSERT */
    private function insertarTodo(string $sql, array $filas): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare($sql);
            foreach ($filas as $parametros) {
                $stmt->execute($parametros);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // 23000: la base rechazo un valor repetido. Pasa si dos nombres son
            // iguales para la collation (utf8mb4_unicode_ci) pero no para
            // ClaveDeComparacion (p. ej. "o" y "ő"), o si otro usuario cargo el
            // mismo material entre la verificacion y el INSERT. No es un error
            // del servidor: no se importo nada y se avisa como cualquier otro.
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                $this->rechazar([self::error(null, 'nombre', 'La base ya tiene, o el archivo repite, un nombre que considera igual a otro (por ejemplo, con otra tilde). Revisá los nombres y volvé a importar')]);
                return;
            }
            throw $e;
        }

        $this->json(201, ['creadas' => count($filas)]);
    }

    /** @param list<array{fila: ?int, columna: ?string, mensaje: string}> $errores */
    private function rechazar(array $errores): void
    {
        $this->json(422, [
            'error' => 'No se importó nada: hay ' . count($errores) . (count($errores) === 1 ? ' error' : ' errores'),
            'errores' => $errores,
        ]);
    }

    /** @return array{fila: ?int, columna: ?string, mensaje: string} */
    private static function error(?int $fila, ?string $columna, string $mensaje): array
    {
        return ['fila' => $fila, 'columna' => $columna, 'mensaje' => $mensaje];
    }

    private function json(int $codigo, mixed $cuerpo): void
    {
        http_response_code($codigo);
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    }
}
