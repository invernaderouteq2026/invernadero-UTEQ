# Reporte Integral de Cambios, Conexión y Despliegue — `LITIID003` (Invernadero de Albahaca)

**Fecha:** 4 de diciembre de 2026  
**Repositorio:** `invernaderouteq2026/invernadero-UTEQ` (carpeta `LITIID003/`)  
**Instancia Supabase:** `https://puiexsjnyjjualsocciz.supabase.co` (esquema `inv`)  
**Broker MQTT:** `mqtts://b19ca3e7.ala.us-east-1.emqxsl.com:8883`

---

## 1. Resumen Ejecutivo por Módulo

### 1.1 Unificación Git (`LITIID003/`)
- Se clonó `ferjimenezzz/Invernadero-Proyectos-de-IA`, se fusionó la rama pendiente `backend-bd` (`882ca26`, `e7a171f`) sobre `main` (`9e79e2f`) y se sincronizó todo el código vigente dentro de `LITIID003/` del repositorio `invernaderouteq2026/invernadero-UTEQ`.
- Se incorporaron `LITIID003/automatización/` (eliminando el archivo placeholder `hola`) y `LITIID003/sensores/Codigo Esp32/` (manteniendo `src/main.cpp` bidireccional y guardando en `docs/main_autonomo_referencia.cpp` la versión autónoma en instalación sin credenciales).
- Las carpetas `LITIID001/`, `LITIID002/` y `LITIID004/` permanecieron completamente intactas. Ningún archivo `.env` fue agregado al control de versiones.

### 1.2 Base de Datos y Supabase (`LITIID003/backend/bd/`)
- Se creó la migración idempotente [`2026-12-04_produccion_esp32_actual.sql`](backend/bd/migraciones/2026-12-04_produccion_esp32_actual.sql) y se ejecutó **en vivo** contra el proyecto Supabase `puiexsjnyjjualsocciz` (sin borrar datos previos). Se actualizaron también `invernadero_bd.sql`, `supabase.sql`, `pruebas_ingesta.sql` y `pruebas_rls.sql`.
- **Cambios aplicados en `inv`:**
  - `inv.nodo` (`invernadero_albahaca_01`): `intervalo_ms = 15000`, `topic_telemetria = 'invernadero/albahaca/invernadero_albahaca_01/telemetria'`, `topic_comandos = 'invernadero/albahaca/invernadero_albahaca_01/comandos'`.
  - Pines reales del hardware actual: `DS18B20` en `GPIO 5`, `HC-SR04` en `GPIO 19 (TRIG), GPIO 18 (ECHO)`, `bomba_riego` en `GPIO 27` (`calefactor_01` conservado como `GPIO 26 (opcional)`).
  - Umbrales del aire (`temperatura_aire`: óptimo 18–25 °C / crítico 10–30 °C; `humedad_aire`: óptimo 50–70 % / crítico > 85 %) → **6 umbrales totales**.
  - Estados climáticos y reglas priorizadas P1–P4 sobre `bomba_riego` → **7 reglas activas**.
  - **`inv.fn_ingestar_paquete()`**: ahora lee también el bloque `"actuadores"` del JSON entrante (`ENCENDIDO` / `APAGADO`) y sincroniza `inv.actuador.encendido` y `actualizado_en`, permitiendo reflejar en Web y Móvil el estado real de la bomba incluso con el firmware autónomo actual.
  - **RLS:** se habilitó a `OPERADOR` (`eq-app`) crear y actualizar reglas en `inv.regla_automatizacion` desde la app web.

### 1.3 Backend (`LITIID003/backend/`)
- `src/mqtt_estado.js` y `src/suscriptor.js`: estado MQTT en memoria (`obtenerEstadoMqtt()`), suscripción dual a `MQTT_TOPIC_TELEMETRIA` y `MQTT_TOPIC_ESTADO` (ONLINE/OFFLINE del ESP32), y arranque seguro sin tumbar Express si falta configuración.
- `src/api/app.js`: `trust proxy` para Railway HTTPS, `CORS_ORIGIN` configurable y endpoint **`GET /health`** (uptime, estado MQTT, búfer y latencia de Supabase).
- `src/api/datos.js` y `src/api/web.js`: nuevos endpoints **`GET /api/v1/rules`**, **`POST /api/v1/rules`**, **`GET /api/v1/ai/latest`** y **`GET /api/v1/states`**.
- `src/api/movil.js`: `GET /red/estado` usa `PUBLIC_API_URL` (o host público de Railway) e incluye telemetría del estado MQTT.
- `test/integracion/api_supabase.test.js`: suite real contra Supabase (incluyendo validación HTTP `409` y rechazo `anon`).
- Empaquetado Railway: `Dockerfile` (`node:22-alpine`) y `railway.json` (`healthcheckPath: "/health"`).

### 1.4 Automatización e IA (`LITIID003/automatización/`)
- `src/config.js` y `src/db.js`: soporte automático para `DB_SSL` (`rejectUnauthorized: false`), `DB_POOL_MAX` (default `2`) y **`PUENTE_INGESTAR_TELEMETRIA`** (en producción `false` para **evitar doble ingesta** con `backend/src/suscriptor.js`).
- `src/index.js`: un único `Pool` compartido entre puente, motor de reglas y asesor IA para cuidar el límite de conexiones del plan Free de Supabase.
- `src/puente.js` y `src/motor.js`: `listenClient` con SSL y manejo seguro de errores/desconexiones manteniendo el polling de respaldo activo; con `PUENTE_INGESTAR_TELEMETRIA=false` el puente solo escucha `estado`/`confirmacion`, despacha comandos `PENDIENTE` → `TOPIC_COMANDOS` y expira comandos atorados.
- Empaquetado Railway: `Dockerfile` y `railway.json` (worker sin endpoint HTTP).

### 1.5 App Web PHP (`LITIID003/app web/`)
- `includes/header.php` + `assets/js/api-client.js`: inyección de `API_BASE_URL` desde entorno, cliente HTTP centralizado con JWT (`Authorization: Bearer`), sanitización `escapeHtml()` contra XSS y formateo `null` → `'--'`.
- `index.php` + `includes/topbar.php` + `includes/sidebar.php` + `includes/footer.php`: login conectado a `POST /auth/login`, registro público marcado como cerrado, usuario/rol visible, estado de enlace desde `/health` y cierre de sesión.
- `dashboard.php` + `assets/js/app.js`: modo `'real'` por defecto, polling 5 s a `/api/v1/telemetry/live`, `/mediciones/historico`, `/alertas`, `/actuadores` y `/api/v1/ai/latest`; control rápido de `bomba_riego`; EC y CO₂ muestran `'--'` ("Sin sensor físico").
- `actuadores.php`: conectado a `GET /actuadores`, `POST /api/v1/actuators/command`, `POST /actuadores/detener-todo`, `GET /api/v1/rules`, `GET /api/v1/states` y `POST /api/v1/rules`; tarjetas sin hardware marcadas como "No instalado en hardware".
- `sensores.php`: inventario real `SENS-*` desde `GET /dispositivos`, calibración como propuesta vía `PUT /api/v1/sensors/calibration` y edición de umbrales vía `PUT /umbrales/:sensorId`.
- `historico.php`: filtros reales, paginación y exportación CSV contra `GET /api/v1/audit/logs`.
- `conectividad.php`: diagnóstico real contra `GET /` y `GET /health`, estado de nodos desde `GET /red/estado` y consola de eventos reales desde `/api/v1/audit/logs`.
- Empaquetado Railway: `Dockerfile` (`php:8.3-apache`), `docker-entrypoint.sh` (LF, escucha en `$PORT`) y `railway.json`.

### 1.6 App Móvil (`LITIID003/app móvil/`)
- `src/services/api.ts`, `src/context/AuthContext.tsx` y `src/types/profile.ts`: propagación del token JWT (`Authorization: Bearer <token>`) en todas las peticiones tras iniciar sesión.
- `src/services/homeService.ts`: consulta paralela real (`/mediciones/actual`, `/dispositivos`, `/actuadores`, `/alertas`, `/red/estado`, `/invernaderos/actual`), muestra `'--'` ante valores `null` (sin fallback numérico del mock), sincroniza estado real de `bomba_riego` y valida `res.ok` al activar riego.
- `src/screens/home/HomeScreen.tsx` y `src/screens/control/ActuatorsScreen.tsx`: alertas visibles de error (`Alert.alert`) y resincronización tras comandos.
- `src/screens/activities/NewActivityScreen.tsx`: `buildDays()` corregido para usar fecha local en lugar de UTC (`toISOString()`).
- `src/data/mockHome.ts` y `src/data/mockModules.ts`: textos alineados a **Albahaca** y **Zonas 1–3**; agregado `.env.example`.

---

## 2. Evidencia de Verificaciones Ejecutadas

| Módulo | Comando | Resultado observado |
|---|---|---|
| **Migración Supabase vivo** | `node apply_migration.mjs` | `MIGRATION APPLIED OK` (`intervalo_ms=15000`, `bomba_riego=GPIO 27`, `6` umbrales, `7` reglas P1–P4) |
| **Backend (unitarias)** | `npm test` en `LITIID003/backend` | **39/39 passing** (`3 suites, 0 fail`) |
| **Backend (integración real)** | `npm run test:integracion` en `LITIID003/backend` | **2/2 passing** contra `puiexsjnyjjualsocciz.supabase.co` (`/health`, `/dispositivos`, `/api/v1/telemetry/live`, `/api/v1/rules`, `/api/v1/states`, rechazo `anon`, `409`) |
| **Automatización (sin PG local)** | `node --test test/config.test.js test/evaluador.test.js test/puente_sin_ingesta.test.js` | **15/15 passing** (`3 suites, 0 fail`). *(En `npm test` completo: 18 pass y 6 canceladas por requerir PostgreSQL local)* |
| **App Web PHP** | `node --check` en `api-client.js` y `app.js` + validación `vm.Script` + `docker-entrypoint.sh` | Sintaxis JS OK (`exit 0`), scripts inline OK, `docker-entrypoint.sh` con finales LF sin CRLF |
| **App Móvil** | `npx tsc --noEmit` en `LITIID003/app móvil` | **exit code 0** (sin errores de TypeScript) |

---

## 3. Guía de Despliegue en Railway (3 Servicios desde `invernaderouteq2026/invernadero-UTEQ`)

Crea un proyecto en Railway (ej. `invernadero-litiid003`) conectado al repositorio **`invernaderouteq2026/invernadero-UTEQ`** (rama `main`) y agrega estos 3 servicios:

### Servicio 1: `litiid003-backend` (API REST + Suscriptor MQTT)
- **Root Directory:** `LITIID003/backend`
- **Watch Paths:** `LITIID003/backend/**`
- **Networking:** Generar dominio público HTTPS (ej. `https://litiid003-backend-production.up.railway.app`)
- **Variables de entorno** *(tomar valores reales de tu archivo privado `env invernadero.txt`)*:
  - `PORT=3000`
  - `SUPABASE_URL=<tu SUPABASE_URL>`
  - `SUPABASE_ANON_KEY=<tu SUPABASE_ANON_KEY>`
  - `SUPABASE_SERVICE_ROLE_KEY=<tu SUPABASE_SERVICE_ROLE_KEY>`
  - `MQTT_URL=mqtts://b19ca3e7.ala.us-east-1.emqxsl.com:8883`
  - `MQTT_USERNAME=backend_invernadero`
  - `MQTT_PASSWORD=<tu contraseña EMQX>`
  - `MQTT_TOPIC_TELEMETRIA=invernadero/albahaca/invernadero_albahaca_01/telemetria`
  - `MQTT_TOPIC_ESTADO=invernadero/albahaca/invernadero_albahaca_01/estado`
  - `BUFFER_PATH=./buffer/pendientes.jsonl`
  - `APP_EMAIL=eq-app@invernadero.test`
  - `APP_PASSWORD=<tu APP_PASSWORD>`
  - `CORS_ORIGIN=*` *(o la URL HTTPS de `litiid003-web`)*
  - `PUBLIC_API_URL=https://<tu-dominio-backend>.up.railway.app`

### Servicio 2: `litiid003-web` (Frontend PHP 8.3 + Apache)
- **Root Directory:** `LITIID003/app web`
- **Watch Paths:** `LITIID003/app web/**`
- **Networking:** Generar dominio público HTTPS
- **Variables de entorno:**
  - `API_BASE_URL=https://<tu-dominio-backend>.up.railway.app`

### Servicio 3: `litiid003-automatizacion` (Worker: Motor de Reglas + Despachador + Asesor IA)
- **Root Directory:** `LITIID003/automatización`
- **Watch Paths:** `LITIID003/automatización/**`
- **Networking:** Sin dominio público (worker interno)
- **Variables de entorno:**
  - `DATABASE_URL=<tu SUPABASE_DB_URL (Session pooler puerto 5432)>`
  - `DB_SSL=true`
  - `DB_POOL_MAX=2`
  - `PUENTE_INGESTAR_TELEMETRIA=false` *(CRÍTICO: evita duplicar telemetría con `litiid003-backend`)*
  - `MQTT_URL=mqtts://b19ca3e7.ala.us-east-1.emqxsl.com:8883`
  - `MQTT_USERNAME=backend_invernadero`
  - `MQTT_PASSWORD=<tu contraseña EMQX>`
  - `MQTT_TOPIC_TELEMETRIA=invernadero/albahaca/invernadero_albahaca_01/telemetria`
  - `MQTT_TOPIC_ESTADO=invernadero/albahaca/invernadero_albahaca_01/estado`
  - `MQTT_TOPIC_COMANDOS=invernadero/albahaca/invernadero_albahaca_01/comandos`
  - `MQTT_TOPIC_CONFIRMACION=invernadero/albahaca/invernadero_albahaca_01/confirmacion`
  - `NODO_CODIGO=invernadero_albahaca_01`
  - `EVAL_INTERVAL_MS=3000`
  - `CMD_TIMEOUT_MS=15000`
  - `IA_INTERVAL_MS=300000`

### App Móvil (`LITIID003/app móvil`)
- Configurar `.env` local de Expo con:
  `EXPO_PUBLIC_API_URL=https://<tu-dominio-backend>.up.railway.app`
- Iniciar sesión con `eq-app@invernadero.test` y su contraseña para enviar JWT en todas las acciones.
