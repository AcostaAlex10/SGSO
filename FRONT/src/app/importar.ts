// Importación inicial desde CSV (RF38). Módulo puro, sin React: lee el archivo,
// lo parsea y lo deja listo para mandarlo a la API como filas en JSON. Las
// celdas viajan siempre como texto y nunca se evalúan.
import { generarCsv, descargarCsv } from "./exportar";

export const MAX_FILAS = 500;
export const MAX_BYTES = 1024 * 1024;
const MSJ_SIN_FILAS = "El archivo no tiene filas para importar";
const MSJ_DEMASIADAS = `El archivo tiene más de ${MAX_FILAS} filas. Partilo en varios`;

export interface ErrorImportacion {
  /** Número de fila de datos (la primera después del encabezado es la 1). `null`: error del archivo entero. */
  fila: number | null;
  /** Clave del contrato (`nombre`, `fechaInicio`...) o `null`. */
  columna: string | null;
  mensaje: string;
}

export interface FilaObra {
  nombre: string; tipo: string; ubicacion: string; encargado: string; fechaInicio: string; presupuesto: string;
}
export interface FilaMaterial { nombre: string; unidad: string }

/**
 * `numeros[i]` es el número de fila de la planilla (la primera después del
 * encabezado es la 1, contando las filas vacías) de `filas[i]`: la API numera
 * las filas que recibe, y acá se traduce para mostrar el número que ve la persona.
 */
export interface Mapeo<T> { filas: T[]; numeros: number[]; errores: ErrorImportacion[] }

/** Nombre de la columna en la plantilla (lo que ve la persona) para cada clave del contrato. */
const NOMBRE_EN_PLANTILLA: Record<string, string> = { fechaInicio: "fecha_inicio" };
export function nombreDeColumna(clave: string): string {
  return NOMBRE_EN_PLANTILLA[clave] ?? clave;
}

/** Lee el archivo como texto: UTF-8 y, si no es válido, windows-1252. Sin BOM. */
export async function leerArchivoCsv(file: File): Promise<string> {
  if (file.size > MAX_BYTES) throw new Error("El archivo pesa más de 1 MB");
  const bytes = await file.arrayBuffer();
  let texto: string;
  try {
    texto = new TextDecoder("utf-8", { fatal: true }).decode(bytes);
  } catch {
    texto = new TextDecoder("windows-1252").decode(bytes);
  }
  return texto.replace(/^\uFEFF/, "");
}

/** Separador de la primera línea: el que más aparece fuera de comillas; empate, `;`. */
function detectarSeparador(texto: string): string {
  let comillas = false, inicioDeCelda = true, puntoYComa = 0, coma = 0;
  for (const c of texto) {
    // Una comilla solo abre modo comillas al principio de la celda; en el medio es literal.
    if (c === '"' && (comillas || inicioDeCelda)) { comillas = !comillas; inicioDeCelda = false; continue; }
    if (comillas) continue;
    if (c === "\n" || c === "\r") break;
    if (c === ";") { puntoYComa++; inicioDeCelda = true; }
    else if (c === ",") { coma++; inicioDeCelda = true; }
    else inicioDeCelda = false;
  }
  return coma > puntoYComa ? "," : ";";
}

/**
 * Parsea CSV (comillas dobles, `""`, saltos dentro de comillas, CRLF/LF). Descarta
 * las filas vacías, pero `posiciones[i]` guarda el lugar original (contando las
 * vacías) de `tabla[i]`, para numerar las filas como la planilla.
 */
export function parsearCsvConPosiciones(texto: string): { tabla: string[][]; posiciones: number[] } {
  const sep = detectarSeparador(texto);
  const filas: string[][] = [];
  const posiciones: number[] = [];
  let fila: string[] = [];
  let celda = "";
  let comillas = false;
  let registro = 0;
  const cerrarFila = () => {
    fila.push(celda);
    celda = "";
    if (fila.some((c) => c.trim() !== "")) { filas.push(fila); posiciones.push(registro); }
    registro++;
    fila = [];
  };
  for (let i = 0; i < texto.length; i++) {
    const c = texto[i];
    if (comillas) {
      if (c === '"') {
        if (texto[i + 1] === '"') { celda += '"'; i++; } else comillas = false;
      } else celda += c;
    } else if (c === '"' && celda === "") comillas = true; // en el medio de una celda es un carácter más
    else if (c === sep) { fila.push(celda); celda = ""; }
    else if (c === "\r") { if (texto[i + 1] === "\n") i++; cerrarFila(); }
    else if (c === "\n") cerrarFila();
    else celda += c;
  }
  if (celda !== "" || fila.length > 0) cerrarFila();
  return { tabla: filas, posiciones };
}

export function parsearCsv(texto: string): string[][] {
  return parsearCsvConPosiciones(texto).tabla;
}

/** "Fecha de inicio" (se ignora el "de"), `fecha_inicio` y `fechaInicio` valen lo mismo; `ubicación` = `ubicacion`. */
function normalizarEncabezado(s: string): string {
  return s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/(^|[\s_-])de(?=[\s_-]|$)/g, " ").replace(/[\s_-]+/g, "");
}

/**
 * Número a punto decimal, es-AR primero. Con `.` y `,` el último es el decimal
 * y el otro se quita ("1.234,50" y "1,234.50" dan "1234.50"); solo `,` es
 * decimal; solo `.` con grupos de tres ("150.000", "1.500") son miles; el resto
 * queda igual (sin espacios).
 */
export function normalizarDecimal(s: string): string {
  const t = s.replace(/\s+/g, "");
  const coma = t.lastIndexOf(","), punto = t.lastIndexOf(".");
  if (coma >= 0 && punto >= 0) {
    const [decimal, miles] = coma > punto ? [",", "."] : [".", ","];
    return t.split(miles).join("").replace(decimal, ".");
  }
  if (coma >= 0) return t.replace(",", ".");
  // Solo puntos en grupos de tres: son miles ("150.000", "-1.000"); "0.500" no, es decimal.
  if (/^-?[1-9]\d{0,2}(\.\d{3})+$/.test(t)) return t.replace(/\./g, "");
  return t;
}

type Clave<T> = Extract<keyof T, string>;

function mapear<T extends object>(
  tabla: string[][], claves: Clave<T>[], opciones: {
    transformar?: Partial<Record<Clave<T>, (v: string) => string>>;
    /** Solo las obras: traen estado y avance propios. */
    rechazarEstado?: boolean;
    /** Lugar original de cada fila de `tabla` (ver `parsearCsvConPosiciones`). */
    posiciones?: number[];
  } = {},
): Mapeo<T> {
  const { rechazarEstado = false, posiciones } = opciones;
  const transformar: Partial<Record<Clave<T>, (v: string) => string>> = opciones.transformar ?? {};
  const sinFilas: Mapeo<T> = { filas: [], numeros: [], errores: [{ fila: null, columna: null, mensaje: MSJ_SIN_FILAS }] };
  if (tabla.length === 0) return sinFilas;
  const encabezados = tabla[0].map(normalizarEncabezado);
  const errores: ErrorImportacion[] = [];
  if (rechazarEstado && (encabezados.includes("estado") || encabezados.includes("avance"))) {
    errores.push({
      fila: null, columna: null,
      mensaje: "El archivo no puede traer la columna estado/avance: las obras importadas arrancan creadas y en 0 %",
    });
  }
  const indice = new Map<Clave<T>, number>();
  const faltan: string[] = [];
  for (const clave of claves) {
    const i = encabezados.indexOf(normalizarEncabezado(clave));
    if (i < 0) faltan.push(nombreDeColumna(clave)); else indice.set(clave, i);
  }
  if (faltan.length) errores.push({ fila: null, columna: null, mensaje: `Faltan columnas: ${faltan.join(", ")}` });
  if (errores.length) return { filas: [], numeros: [], errores };
  const datos = tabla.slice(1);
  if (datos.length === 0) return sinFilas;
  if (datos.length > MAX_FILAS) {
    return { filas: [], numeros: [], errores: [{ fila: null, columna: null, mensaje: MSJ_DEMASIADAS }] };
  }
  const numeros = datos.map((_, i) => (posiciones ? posiciones[i + 1] - posiciones[0] : i + 1));
  const filas = datos.map((celdas) => {
    const f: Record<string, string> = {};
    for (const clave of claves) {
      // NFC: una tilde escrita como letra + acento combinante (copiada de un PDF o de macOS)
      // queda como una sola letra, igual que la compara la API.
      const bruto = (celdas[indice.get(clave)!] ?? "").normalize("NFC").trim();
      const t = transformar[clave];
      f[clave] = t ? t(bruto) : bruto;
    }
    return f as T;
  });
  return { filas, numeros, errores: [] };
}

export function mapearObras(tabla: string[][], posiciones?: number[]): Mapeo<FilaObra> {
  return mapear<FilaObra>(tabla, ["nombre", "tipo", "ubicacion", "encargado", "fechaInicio", "presupuesto"], {
    transformar: { presupuesto: normalizarDecimal },
    rechazarEstado: true,
    posiciones,
  });
}

export function mapearMateriales(tabla: string[][], posiciones?: number[]): Mapeo<FilaMaterial> {
  return mapear<FilaMaterial>(tabla, ["nombre", "unidad"], { posiciones });
}

// Plantillas: datos inventados.
export function plantillaObras(): string {
  return generarCsv(
    ["nombre", "tipo", "ubicacion", "encargado", "fecha_inicio", "presupuesto"],
    [["Edificio de ejemplo", "Vivienda multifamiliar", "Rosario, Santa Fe", "Ana Pérez", "2026-03-15", "1500000.50"]],
  );
}
export function plantillaMateriales(): string {
  return generarCsv(["nombre", "unidad"], [["Cemento portland", "bolsa"]]);
}

export function descargarPlantilla(tipo: "obras" | "materiales"): void {
  if (tipo === "obras") descargarCsv("plantilla-obras.csv", plantillaObras());
  else descargarCsv("plantilla-materiales.csv", plantillaMateriales());
}
