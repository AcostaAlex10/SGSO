# Cambios de stack: resumen para el equipo

Qué cambió en las tecnologías de SGSO, por qué, y qué tiene que hacer cada uno.
Está al 2026-12-21. Las versiones que se usan hoy están en [STACK.md](STACK.md).

## Lo que tenés que hacer si trabajás en el proyecto

1. **Actualizar tu copia:** `git switch main` y `git pull`.
2. **Usar Node 24** y volver a instalar el front: `cd FRONT` y `npm ci`.
3. **Reinstalar el back:** `cd back` y `composer install`.
4. **No conectarte más a Aiven.** Si tu `back/.env` apunta ahí, ya no funciona.
   Para desarrollar, usá una base local. Las claves de producción no se piden ni
   se pasan por chat.
5. **Verificar antes de abrir un PR:** `npm run typecheck` en `FRONT/`, y
   `composer test` y `composer phpstan` en `back/`.

## Qué cambió

| Fecha | Antes | Ahora | Por qué |
|---|---|---|---|
| 2026-12-21 | Base en Aiven | Base en **TiDB Cloud Starter** | Aiven apagó la base gratuita varias veces y avisó que la borraba |
| 2026-12-13 | Sin análisis de seguridad automático | **Semgrep** en el CI (#128) | Detecta patrones de inyección SQL, XSS y secretos que las otras pruebas no miran |
| 2026-12-02 | React 18.3 | **React 19.3** (#124) | Destraba React Router 8, que va aparte: por ahora sigue en la 7 |
| 2026-11-06 | Migraciones de la base sueltas, a mano | **`migrar.php`**, que anota cuáles se aplicaron (#99) | Saber qué cambios tiene cada base. Se corre a mano, no en el despliegue |
| 2026-11-04 | Conexión a la base sin verificar el certificado | Conexión cifrada y con certificado **verificado** (#95) | Asegurar que del otro lado está la base real. Con `DB_SSL=true` y sin `DB_SSL_CA`, la API no conecta; una base local no lo necesita |
| 2026-11-04 | lucide-react 0.487 | **lucide-react 1** (#60) | Mantener los íconos al día |
| 2026-10-21 | Cualquier PHP 8.3 | **PHP 8.3.36 como mínimo** (#73) | Corrige dos fallas críticas. Con una versión anterior, la imagen no se construye |
| 2026-10-17 | Vite 6 | **Vite 8** (#61) | Mantenerlo al día, junto con su plugin de React |
| 2026-09-26 | 52 dependencias en el front | **16**, todas en uso (#36) | Menos código para mantener y vigilar |
| 2026-09-23 | TypeScript 5.9 y recharts 2 | **TypeScript 7 y recharts 3** (#27, #29) | Mantenerlos al día |
| 2026-09-16 | Sin CI | **GitHub Actions**, con PHPUnit y PHPStan (#7) | Que ningún cambio llegue a `main` sin pruebas |
| 2026-09-11 | Un backend en PHP y otro en Node | **Solo PHP** ([ADR-001](adr/ADR-001-stack.md)) | El de Node estaba desactualizado y no se desplegaba |

No cambió dónde se publica: el front sigue en Vercel y la API en Render.

## La base nueva: TiDB Cloud Starter

- **Se usa igual que MySQL.** El código no cambió: solo la configuración de la
  API en Render.
- **Empezó vacía.** Tiene las 19 tablas, los materiales y máquinas de ejemplo y
  un administrador. No se pasaron los usuarios ni las obras de Aiven: las cuentas
  de los demás hay que crearlas de nuevo desde la pantalla de Usuarios.
- **Es gratis con un tope mensual:** 5 GiB de datos y 50 millones de unidades de
  uso. Si se agota, no cobra: rechaza conexiones nuevas hasta el mes siguiente o
  hasta subir el límite.
- **Las pruebas del CI corren sobre MariaDB, no sobre TiDB.** Un cambio que use
  algo poco común de SQL hay que probarlo también en TiDB.

Estado al 2026-12-21: probado en producción sobre TiDB, sin errores del servidor.
Se comprobó `/api/health`, la recuperación de contraseña, el ingreso, el alta de
un usuario, el alta de una obra, la asignación de un material y un consumo.

## En evaluación: la aplicación Android

Todavía **no es parte del stack**. Está en el
[PR #114](https://github.com/AcostaAlex10/SGSO/pull/114), en borrador.

- **Cómo está hecha:** con **Capacitor 8**, que mete la misma web dentro de una
  aplicación Android. No hay un segundo front: un cambio en `FRONT/` sirve para
  los dos, pero en el teléfono se ve recién al generar e instalar un APK nuevo.
- **Qué suma:** ícono, pantalla de inicio, botón atrás y márgenes para que las
  barras del teléfono no tapen nada.
- **Requisitos:** Android 7 o posterior para usarla; Android SDK 36 y JDK 21 o
  posterior para compilarla.
- **No funciona sin internet** ni usa cámara, GPS o notificaciones propias.
- **Probado:** en un emulador, con datos simulados y antes de los últimos
  cambios. Falta un teléfono real y la API real.
- **Falta decidir:** si reemplaza o acompaña a la web instalable prevista en RF41,
  el identificador definitivo, las cuatro dependencias nuevas y el permiso de
  acceso a la API (CORS).
