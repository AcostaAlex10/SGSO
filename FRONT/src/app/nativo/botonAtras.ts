// Boton "atras" de Android. Solo se carga dentro de la aplicacion movil
// (ver main.tsx): en la web el navegador ya tiene su propio boton.
import { App } from "@capacitor/app";

/** Evento con el que se avisa a la interfaz que se pulso "atras". Si alguien
 *  lo atiende (cierra el menu lateral), llama a `preventDefault()`. */
const EVENTO_ATRAS = "sgso:atras";

// Pantallas sin sesion donde no hay un "atras" util: se sale directo. Sin esto,
// tras cerrar sesion hay que pulsar varias veces por las pantallas ya recorridas.
// `/olvide` no esta: se llega desde `/login` y "atras" vuelve ahi.
const PANTALLAS_DE_SALIDA = ["/login", "/restablecer"];

// Capas de Radix que se cierran con Escape (dialogos y listas desplegables).
const CAPA_ABIERTA =
  '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"], [role="listbox"]';

/**
 * Sin esto, el boton atras del telefono cierra la aplicacion desde cualquier
 * pantalla. Orden de prioridad: cerrar una capa abierta, cerrar el menu
 * lateral, volver una pantalla del historial de react-router y, si no queda a
 * donde volver (o esta en `/login` o `/restablecer`), minimizar la aplicacion.
 */
export function conectarBotonAtras(): void {
  void App.addListener("backButton", ({ canGoBack }) => {
    // 1. Dialogo o lista abierta: se cierra con Escape (DismissableLayer lo
    //    escucha en `document`, fase de captura) y no se navega.
    if (document.querySelector(CAPA_ABIERTA)) {
      document.dispatchEvent(
        new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }),
      );
      return;
    }

    // 2. Menu lateral abierto: Root lo cierra y marca el evento como atendido.
    const noAtendido = document.dispatchEvent(new CustomEvent(EVENTO_ATRAS, { cancelable: true }));
    if (!noAtendido) return;

    // 3. En `/login` o `/restablecer`: salir directo. 4. Con historial: volver. 5. Si no, salir.
    if (PANTALLAS_DE_SALIDA.includes(window.location.pathname) || !canGoBack) {
      // minimizeApp (no exitApp): desde Android 12 es lo habitual y conserva el estado.
      void App.minimizeApp();
    } else {
      window.history.back();
    }
  });
}
