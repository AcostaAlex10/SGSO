import { readFileSync } from 'node:fs'
import { defineConfig, loadEnv } from 'vite'
import path from 'path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'


function figmaAssetResolver() {
  return {
    name: 'figma-asset-resolver',
    resolveId(id) {
      if (id.startsWith('figma:asset/')) {
        const filename = id.replace('figma:asset/', '')
        return path.resolve(import.meta.dirname, 'src/assets', filename)
      }
    },
  }
}

// Ruta base del sitio. En Vercel la app vive en la raiz del dominio, pero en
// GitHub Pages queda bajo /<repo>/. El workflow de Pages define BASE_PATH; si no
// existe, se compila para la raiz y el deploy de Vercel no se ve afectado.
const BASE_PATH = process.env.BASE_PATH ?? '/'

// CSP para la aplicacion Android (solo `--mode android`). En Vercel la politica
// llega como header (vercel.json), pero la WebView de Capacitor no recibe
// headers: se inyecta como <meta>. Se lee de vercel.json para no duplicarla.
// Una <meta> ignora frame-ancestors, report-uri y sandbox, asi que se quitan.
//
// Capacitor carga su puente con addDocumentStartJavaScript (Bridge.java) y, si la
// WebView no lo soporta, como <script> en linea justo despues de <head>
// (JSInjector.getInjectedStream). Esta <meta> va al final de <head>, y una
// politica por <meta> solo rige sobre lo que se procesa despues de ella: por los
// dos caminos el puente corre antes. No pasar a `head-prepend`: en el segundo
// caso pondria la <meta> antes del puente y lo bloquearia.
function cspAndroid(mode: string) {
  return {
    name: 'csp-android',
    transformIndexHtml() {
      if (mode !== 'android') return undefined
      const vercel = JSON.parse(readFileSync(path.resolve(import.meta.dirname, 'vercel.json'), 'utf-8'))
      const politica: string = vercel.headers
        .flatMap((h: { headers: { key: string; value: string }[] }) => h.headers)
        .find((h: { key: string }) => h.key === 'Content-Security-Policy').value
      const ignoradas = ['frame-ancestors', 'report-uri', 'sandbox']
      const directivas = politica
        .split(';')
        .map((d) => d.trim())
        .filter((d) => d && !ignoradas.includes(d.split(/\s+/)[0]))
      // La API del modo android es la de VITE_API_URL (api.ts); si no esta en
      // connect-src, se suma su origen. Sin ella el APK saldria apuntando a
      // localhost y no podria iniciar sesion: se corta el build, salvo en la demo.
      const env = loadEnv(mode, import.meta.dirname, 'VITE_')
      if (!env.VITE_API_URL && env.VITE_MOCK !== '1') {
        throw new Error('Falta VITE_API_URL para el build de Android (ver FRONT/README.md)')
      }
      if (env.VITE_API_URL) {
        const origen = new URL(env.VITE_API_URL).origin
        const conectar = directivas.findIndex((d) => d.startsWith('connect-src '))
        if (conectar >= 0 && !directivas[conectar].split(/\s+/).includes(origen)) {
          directivas[conectar] += ' ' + origen
        }
      }
      return [
        {
          tag: 'meta',
          attrs: { 'http-equiv': 'Content-Security-Policy', content: directivas.join('; ') },
          injectTo: 'head' as const,
        },
      ]
    },
  }
}

export default defineConfig(({ mode }) => ({
  base: BASE_PATH,
  plugins: [
    cspAndroid(mode),
    figmaAssetResolver(),
    // The React and Tailwind plugins are both required for Make, even if
    // Tailwind is not being actively used – do not remove them
    react(),
    tailwindcss(),
  ],
  resolve: {
    alias: {
      // Alias @ to the src directory
      '@': path.resolve(import.meta.dirname, './src'),
    },
  },

  // File types to support raw imports. Never add .css, .tsx, or .ts files to this.
  assetsInclude: ['**/*.svg', '**/*.csv'],

  build: {
    rolldownOptions: {
      output: {
        // Con ARCHIVO_UNICO=1 se desactiva la division en chunks y todo el JS
        // sale en un bundle, para poder incrustarlo en un unico .html (ver
        // scripts/demo-un-archivo.mjs). El resto de los builds no se altera.
        ...(process.env.ARCHIVO_UNICO === '1' ? { codeSplitting: false } : {}),
      },
    },
  },
}))
