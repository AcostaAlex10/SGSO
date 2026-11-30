import { useRef, useState } from "react";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "./ui/dialog";
import { Button } from "./ui/button";
import { Input } from "./ui/input";
import { Label } from "./ui/label";
import { Download } from "lucide-react";
import { toast } from "sonner";
import {
  importarObras, importarMateriales, ErrorDeImportacion,
} from "../api/proyectos";
import {
  leerArchivoCsv, parsearCsvConPosiciones, mapearObras, mapearMateriales, descargarPlantilla, nombreDeColumna,
  type ErrorImportacion,
} from "../importar";

type Tipo = "obras" | "materiales";

const TEXTOS: Record<Tipo, { titulo: string; descripcion: string; plural: string }> = {
  obras: {
    titulo: "Importar obras desde CSV",
    descripcion: "Columnas: nombre, tipo, ubicacion, encargado, fecha_inicio (AAAA-MM-DD) y presupuesto. Las obras arrancan creadas y en 0 %. Se importa todo o nada.",
    plural: "obras",
  },
  materiales: {
    titulo: "Importar materiales desde CSV",
    descripcion: "Columnas: nombre y unidad. Se importa todo o nada.",
    plural: "materiales",
  },
};

/** "Fila N · columna: mensaje", o el mensaje solo si el error es del archivo entero. */
function etiqueta(e: ErrorImportacion): string {
  if (e.fila === null) return e.mensaje;
  return `Fila ${e.fila}${e.columna ? ` · ${nombreDeColumna(e.columna)}` : ""}: ${e.mensaje}`;
}

interface Props {
  tipo: Tipo;
  abierto: boolean;
  onCerrar: () => void;
  /** Se llama al importar bien, antes de cerrar: recarga la lista. */
  onImportado: () => void;
}

export default function ImportarCsvDialog({ tipo, abierto, onCerrar, onImportado }: Props) {
  const [errores, setErrores] = useState<ErrorImportacion[]>([]);
  const [enviando, setEnviando] = useState(false);
  const [claveInput, setClaveInput] = useState(0);
  const numerosRef = useRef<number[]>([]);
  const t = TEXTOS[tipo];

  function cerrar() {
    setErrores([]);
    setClaveInput((k) => k + 1);
    onCerrar();
  }

  async function alElegir(e: React.ChangeEvent<HTMLInputElement>) {
    const archivo = e.target.files?.[0];
    if (!archivo) return;
    setErrores([]);
    setEnviando(true);
    try {
      const { tabla, posiciones } = parsearCsvConPosiciones(await leerArchivoCsv(archivo));
      let respuesta: { creadas: number };
      // La API numera las filas que recibe; se muestra el número de la planilla.
      if (tipo === "obras") {
        const { filas, numeros: n, errores: locales } = mapearObras(tabla, posiciones);
        if (locales.length) { setErrores(locales); return; }
        numerosRef.current = n;
        respuesta = await importarObras(filas);
      } else {
        const { filas, numeros: n, errores: locales } = mapearMateriales(tabla, posiciones);
        if (locales.length) { setErrores(locales); return; }
        numerosRef.current = n;
        respuesta = await importarMateriales(filas);
      }
      
      toast.success(`Se importaron ${respuesta.creadas} ${t.plural}`);
      onImportado();
      cerrar();
    } catch (err) {
      if (err instanceof ErrorDeImportacion) {
        const numeros = numerosRef.current;
        setErrores(
          err.errores.length
            ? err.errores.map((x) => (x.fila === null ? x : { ...x, fila: numeros[x.fila - 1] ?? x.fila }))
            : [{ fila: null, columna: null, mensaje: err.message }],
        );
      } else {
        setErrores([{ fila: null, columna: null, mensaje: err instanceof Error ? err.message : "No se pudo importar el archivo" }]);
      }
    } finally {
      setEnviando(false);
      // Permite volver a elegir el mismo archivo ya corregido.
      setClaveInput((k) => k + 1);
    }
  }

  return (
    <Dialog open={abierto} onOpenChange={(a) => !a && cerrar()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t.titulo}</DialogTitle>
          <DialogDescription>{t.descripcion}</DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          <Button type="button" variant="outline" className="gap-2" onClick={() => descargarPlantilla(tipo)}>
            <Download className="w-4 h-4" /> Descargar plantilla
          </Button>
          <div className="space-y-2">
            <Label htmlFor={`archivo-${tipo}`}>Archivo CSV (hasta 500 filas y 1 MB)</Label>
            <Input
              key={claveInput}
              id={`archivo-${tipo}`}
              type="file"
              accept=".csv,text/csv"
              disabled={enviando}
              onChange={alElegir}
            />
          </div>
          {errores.length > 0 && (
            <div role="alert" className="space-y-2">
              <p className="text-sm font-medium text-destructive">
                No se importó nada: {errores.length === 1 ? "hay 1 error" : `hay ${errores.length} errores`}
              </p>
              <ul className="max-h-60 overflow-y-auto space-y-1 text-sm text-destructive list-disc pl-5">
                {errores.map((e, i) => <li key={i}>{etiqueta(e)}</li>)}
              </ul>
            </div>
          )}
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={cerrar}>Cerrar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
