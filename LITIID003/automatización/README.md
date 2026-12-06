# Módulo de Automatización e IA · Invernadero de Albahaca (`LITIID003`)

Servicio Node.js (`>= 22`, ESM) encargado de la lógica agronómica priorizada, el despacho bidireccional de comandos MQTT hacia el ESP32, el latido (*Heartbeat*) del Watchdog y el módulo asesor de IA sobre el esquema PostgreSQL `inv`.

---

## Arquitectura

```text
ESP32 (sensores) ──MQTT (EMQX Cloud)──▶ LITIID003/backend (ingesta a Supabase inv.*)
      ▲                                        │
      │ comandos + HEARTBEAT                   │ PostgreSQL (LISTEN + polling)
      │                                        ▼
      └─────────────────── LITIID003/automatización (Worker Railway)
                           ├── src/puente.js      (despacho PENDIENTE -> MQTT, ACKs, Heartbeat)
                           ├── src/motor.js       (evaluación P1–P4 y sincronización de alertas)
                           ├── src/evaluador.js   (reglas puras e histéresis de inundación)
                           ├── src/asesor_ia.js   (VPD, pronóstico +1h de suelo y anomalías)
                           ├── src/api_cliente.js (cliente autenticado contra API Backend)
                           └── src/tablero_local.js / src/puente_usb.js (auxiliares locales opcionales)
```

### Servicios de Producción (Railway)
- **API Backend:** `https://invernadero-uteq-production.up.railway.app` (`API_BASE_URL`)
- **App Web:** `https://litiid003-web-production.up.railway.app` (`WEB_APP_URL`)
- **Worker de Automatización:** empaquetado con [`Dockerfile`](Dockerfile) y [`railway.json`](railway.json) (`Root Directory: LITIID003/automatización`, sin puerto público).

---

## Reglas Agronómicas (Jerarquía P1 → P4 sobre `bomba_riego` · `GPIO 27`)

Cargadas de forma idempotente desde [`sql/01_carga_agronomica.sql`](sql/01_carga_agronomica.sql):

| Prioridad | Disparador | Acción | Condición / Comportamiento |
| :--- | :--- | :--- | :--- |
| **P1** | `ALERTA_BOMBA_EN_SECO`, `ERROR_ULTRASONICO`, `FALLA_SENSOR` | `APAGAR` | Corte inmediato incluso en `MANUAL`; cancela `ENCENDER` activos (excepto pruebas `[PRUEBA_HW]`). |
| **P2** | `PELIGRO_INUNDACION` | `APAGAR` | Corta si algún sensor de suelo supera `> 75 %` y mantiene bloqueo hasta bajar de `< 70 %` (histéresis). |
| **P3** | `ALERTA_FRIO_CRITICO`, `ALERTA_HUMEDAD_ALTA_HONGOS` | `APAGAR` | Inhibe riego automático por frío extremo (`< 10 °C` aire o `< 15 °C` raíz) o humedad relativa `> 85 %`. |
| **P4** | `RIEGO_NECESARIO` | `ENCENDER` | En modo `AUTOMATICO`, si algún sensor válido baja de `< 35 %`, activa riego por **300 s (5 min)** con enfriamiento `espera_s = 310 s`. |

---

## Tópicos MQTT

Alineados con `LITIID003/backend` y `LITIID003/sensores`:

- **Telemetría:** `invernadero/albahaca/invernadero_albahaca_01/telemetria`
- **Estado (LWT):** `invernadero/albahaca/invernadero_albahaca_01/estado`
- **Comandos:** `invernadero/albahaca/invernadero_albahaca_01/comandos`
- **Confirmación (ACK):** `invernadero/albahaca/invernadero_albahaca_01/confirmacion`

> **Importante en Railway:** configurar `PUENTE_INGESTAR_TELEMETRIA=false` porque `LITIID003/backend/src/suscriptor.js` ya ingesta el tópico de telemetría en Supabase.

---

## Estructura del Proyecto

```text
LITIID003/automatización/
├── sql/
│   ├── 01_carga_agronomica.sql   # Catálogo de umbrales, estados y reglas P1–P4
│   └── README.md
├── src/
│   ├── index.js                  # Arranque unificado con Pool compartido (npm start)
│   ├── config.js                 # Carga de variables de entorno y defaults Railway
│   ├── db.js                     # Pool PostgreSQL con soporte automático DB_SSL
│   ├── evaluador.js              # Evaluador puro de clima y jerarquía P1–P4
│   ├── motor.js                  # Servicio de evaluación continua y alertas
│   ├── puente.js                 # Despacho MQTT, confirmaciones y Heartbeat Watchdog
│   ├── asesor_ia.js              # VPD, regresión lineal +1h y anomalías (solo asesoría)
│   ├── api_cliente.js            # Verificación HTTP autenticada contra API_BASE_URL
│   ├── check.js / seed.js        # Diagnóstico de catálogos y carga SQL idempotente
│   ├── simulador_esp32.js        # Gemelo virtual para pruebas E2E
│   ├── tablero_local.js          # Monitor web auxiliar (solo si TABLERO_PORT > 0)
│   └── puente_usb.js             # Puente serie opcional para pruebas en laboratorio
├── test/                         # Pruebas unitarias, de puente sin ingesta y E2E
├── .env.example                  # Plantilla de variables de entorno (sin secretos)
├── .gitignore
├── Dockerfile
├── railway.json
└── package.json
```

---

## Instalación y Comandos

```bash
# 1. Instalar dependencias
npm ci

# 2. Copiar plantilla de variables de entorno y completar valores
cp .env.example .env

# 3. Verificar catálogos en PostgreSQL / Supabase
npm run check

# 4. Aplicar carga agronómica (reglas P1–P4 y umbrales)
npm run seed:agronomia

# 5. Verificar conectividad y login contra API Backend en Railway
npm run check:api

# 6. Iniciar servicio completo (puente + motor + asesor IA)
npm start

# 7. Ejecutar pruebas
npm test
```

### Comandos individuales
- `npm run puente` — Solo puente MQTT ↔ PostgreSQL.
- `npm run motor` — Solo motor de reglas agronómicas.
- `npm run ia` — Ejecución única bajo demanda del Asesor IA.
- `npm run tablero` — Monitor web auxiliar (usa `PORT` o `TABLERO_PORT`).
- `npm run simulador` — Gemelo virtual del ESP32 para pruebas locales.
