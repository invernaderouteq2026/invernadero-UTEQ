// Monitor web auxiliar en tiempo real sobre PostgreSQL (local o nube).
// Usa PORT / TABLERO_PORT configurables y expone /health para plataformas como Railway.
// En producción la interfaz principal es WEB_APP_URL conectada a API_BASE_URL.
import http from 'node:http';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import mqtt from 'mqtt';
import { ejecutarAsesorIa } from './asesor_ia.js';
import { cargarConfig, redactarUrl } from './config.js';
import { crearPool } from './db.js';
import { hora } from './puente.js';

const PUERTO = Number(process.env.PORT || process.env.TABLERO_PORT) || 3030;

const HTML = `<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Monitor en Vivo · Invernadero Albahaca</title>
  <style>
    :root {
      --bg: #0b1410; --card: #12211b; --border: #1f3a2f; --text: #e6f4ee;
      --muted: #8fb3a3; --ok: #10b981; --warn: #f59e0b; --crit: #ef4444; --accent: #34d399;
    }
    * { box-sizing: border-box; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; }
    body { margin: 0; background: var(--bg); color: var(--text); padding: 20px; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 18px; border-bottom: 1px solid var(--border); padding-bottom: 14px; }
    h1 { margin: 0; font-size: 1.35rem; }
    .sub { color: var(--muted); font-size: 0.85rem; margin-top: 4px; }
    .badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
    .b-ok { background: rgba(16,185,129,.18); color: #6ee7b7; border: 1px solid rgba(16,185,129,.4); }
    .b-warn { background: rgba(245,158,11,.18); color: #fcd34d; border: 1px solid rgba(245,158,11,.4); }
    .b-crit { background: rgba(239,68,68,.18); color: #fca5a5; border: 1px solid rgba(239,68,68,.4); }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 14px; }
    .card h3 { margin: 0 0 6px; font-size: 0.82rem; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
    .val { font-size: 1.75rem; font-weight: 800; margin: 4px 0; }
    .meta { font-size: 0.78rem; color: var(--muted); display: flex; justify-content: space-between; align-items: center; margin-top: 8px; }
    .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 18px; }
    @media (max-width: 900px) { .row2 { grid-template-columns: 1fr; } }
    button { cursor: pointer; border: 1px solid var(--border); background: #1a3329; color: var(--text); padding: 8px 13px; border-radius: 8px; font-weight: 600; font-size: 0.83rem; }
    button:hover { background: #234739; }
    button.primary { background: #059669; border-color: #10b981; color: white; }
    button.danger { background: #991b1b; border-color: #ef4444; color: white; }
    .btns { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
    th, td { text-align: left; padding: 7px 8px; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-weight: 600; }
    pre { margin: 0; background: #070d0a; padding: 10px; border-radius: 8px; overflow-x: auto; font-size: 0.76rem; color: #a7f3d0; max-height: 200px; }
  </style>
</head>
<body>
  <header>
    <div>
      <h1>Invernadero Inteligente de Albahaca · Monitor en Tiempo Real (BD Local)</h1>
      <div class="sub" id="hdr-sub">Conectando con PostgreSQL 18 local...</div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;">
      <span id="nodo-badge" class="badge b-warn">SIN DATOS</span>
      <span id="bomba-badge" class="badge b-ok">BOMBA: --</span>
    </div>
  </header>

  <div class="grid" id="sensores-grid"></div>

  <div class="row2">
    <div class="card">
      <h3>Control de Bomba (GPIO 27) y Modo</h3>
      <div id="actuador-info" style="font-size:0.92rem;margin-bottom:8px;">Cargando...</div>
      <div class="btns">
        <button class="primary" onclick="accion('/api/regar')">Encender Riego (5 min)</button>
        <button style="background:#7c2d12;border-color:#f97316;color:white;" onclick="accion('/api/probar-bomba')">Probar Bomba Física (5 s · Ignorar Sensores)</button>
        <button class="danger" onclick="accion('/api/apagar')">Apagar Bomba</button>
        <button onclick="accion('/api/modo?modo=AUTOMATICO')">Modo AUTOMATICO</button>
        <button onclick="accion('/api/modo?modo=MANUAL')">Modo MANUAL</button>
        <button onclick="accion('/api/ia')">Ejecutar Asesor IA</button>
        <button style="background:#1e3a8a;border-color:#3b82f6;color:white;" onclick="accion('/api/diag-hcsr04')">Diagnosticar HC-SR04 y Pines</button>
      </div>
      <div id="ia-box" style="margin-top:12px;padding:10px;border-radius:8px;background:#0c1813;border:1px solid var(--border);font-size:0.84rem;"></div>
      <pre id="diag-box" style="margin-top:10px;display:none;"></pre>
    </div>

    <div class="card">
      <h3>Alertas Activas (<span id="alertas-count">0</span>)</h3>
      <div style="max-height:190px;overflow-y:auto;">
        <table>
          <thead><tr><th>Código</th><th>Estado</th><th>Cat.</th><th>Ocurr.</th></tr></thead>
          <tbody id="alertas-tb"></tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="row2">
    <div class="card">
      <h3>Últimos Comandos (inv.comando_actuador)</h3>
      <div style="max-height:200px;overflow-y:auto;">
        <table>
          <thead><tr><th>#</th><th>Acción</th><th>Origen</th><th>Estado</th><th>Motivo</th></tr></thead>
          <tbody id="cmd-tb"></tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <h3>Último Paquete MQTT Recibido (inv.paquete)</h3>
      <pre id="raw-pkt">Esperando primer paquete del ESP32...</pre>
    </div>
  </div>

  <script>
    const fmtHora = (iso) => iso ? new Date(iso).toLocaleTimeString('es-MX') : 'Sin lectura';
    const claseEval = (ev, cat) => {
      if (cat === 'CRITICO' || cat === 'ERROR_HW' || ev === 'CRITICO' || ev === 'SIN_DATO_VALIDO') return 'b-crit';
      if (cat === 'ALERTA' || ev === 'FUERA_DE_OPTIMO' || ev === 'SIN_LECTURA') return 'b-warn';
      return 'b-ok';
    };

    async function accion(url) {
      try {
        await fetch(url, { method: 'POST' });
        await cargar();
      } catch (e) {
        alert('Error: ' + e.message);
      }
    }

    async function cargar() {
      try {
        const r = await fetch('/api/estado');
        const d = await r.json();
        const n = d.nodo;
        document.getElementById('hdr-sub').textContent =
          'Nodo: ' + (n?.codigo ?? 'N/D') + ' · Paquetes en BD: ' + d.totalPaquetes +
          ' · Última recepción: ' + fmtHora(n?.ultima_conexion) + ' · Actualizado: ' + new Date().toLocaleTimeString('es-MX');

        const nb = document.getElementById('nodo-badge');
        nb.textContent = n?.en_linea ? 'ESP32 EN LÍNEA' : 'ESP32 SIN SEÑAL RECIENTE';
        nb.className = 'badge ' + (n?.en_linea ? 'b-ok' : 'b-warn');

        const a = d.actuador;
        const bb = document.getElementById('bomba-badge');
        bb.textContent = 'BOMBA: ' + (a?.encendido ? 'ENCENDIDA' : 'APAGADA') + ' (' + (a?.modo ?? '--') + ')';
        bb.className = 'badge ' + (a?.encendido ? 'b-warn' : 'b-ok');

        document.getElementById('actuador-info').textContent =
          (a?.nombre ?? 'Bomba') + ' · Pin: ' + (a?.pin ?? 'N/D') + ' · Modo: ' + (a?.modo ?? 'N/D') +
          ' · Último cambio: ' + fmtHora(a?.actualizado_en);

        document.getElementById('ia-box').innerHTML = d.ia
          ? '<strong>Recomendación IA (' + fmtHora(d.ia.generado_en) + '):</strong> ' + (d.ia.detalle?.texto ?? JSON.stringify(d.ia.detalle))
          : '<em>Asesor IA: aún sin recomendaciones (pulsa "Ejecutar Asesor IA" cuando lleguen lecturas).</em>';

        document.getElementById('sensores-grid').innerHTML = d.sensores.map((s) => \`
          <div class="card">
            <h3>\${s.codigo} · \${s.zona || ''}</h3>
            <div style="font-size:0.86rem;">\${s.variable_nombre}</div>
            <div class="val">\${s.valido && s.valor !== null ? s.valor + ' ' + (s.unidad || '') : '--'}</div>
            <div class="meta">
              <span class="badge \${claseEval(s.evaluacion, s.categoria)}">\${s.estado || s.evaluacion}</span>
              <span>\${fmtHora(s.tomado_en)}</span>
            </div>
          </div>
        \`).join('');

        document.getElementById('alertas-count').textContent = d.alertas.length;
        document.getElementById('alertas-tb').innerHTML = d.alertas.length
          ? d.alertas.map((x) => \`<tr><td>\${x.codigo}</td><td>\${x.estado}</td><td>\${x.categoria}</td><td>\${x.ocurrencias}</td></tr>\`).join('')
          : '<tr><td colspan="4" style="color:var(--muted)">Sin alertas activas</td></tr>';

        document.getElementById('cmd-tb').innerHTML = d.comandos.length
          ? d.comandos.map((c) => \`<tr><td>#\${c.id}</td><td>\${c.accion}\${c.duracion_s ? ' ('+c.duracion_s+'s)' : ''}</td><td>\${c.origen}</td><td><span class="badge \${c.estado==='CONFIRMADO'?'b-ok':c.estado==='FALLIDO'?'b-crit':'b-warn'}">\${c.estado}</span></td><td>\${c.motivo || ''}</td></tr>\`).join('')
          : '<tr><td colspan="5" style="color:var(--muted)">Sin comandos todavía</td></tr>';

        document.getElementById('raw-pkt').textContent = d.ultimoPaquete
          ? JSON.stringify(d.ultimoPaquete.payload, null, 2)
          : 'Esperando primer paquete del ESP32...';

        const diagEl = document.getElementById('diag-box');
        if (d.ultimoDiagnostico) {
          diagEl.style.display = 'block';
          diagEl.textContent = 'Diagnóstico HC-SR04 / Bus:\\n' + JSON.stringify(d.ultimoDiagnostico, null, 2);
        }
      } catch (e) {
        document.getElementById('hdr-sub').textContent = 'Error consultando servidor local: ' + e.message;
      }
    }

    cargar();
    setInterval(cargar, 2000);
  </script>
</body>
</html>`;

export async function crearTableroLocal(config, { puerto = PUERTO, log = console.log, pool: poolExterno } = {}) {
  const pool = poolExterno ?? crearPool(config.databaseUrl, { ssl: config.dbSsl, max: config.dbPoolMax });
  const aviso = (t) => log(`[${hora()}][tablero] ${t}`);
  let ultimoDiagnostico = null;

  const mq = mqtt.connect(config.mqtt.url, {
    clientId: `tablero_${process.pid}_${Math.random().toString(16).slice(2, 8)}`,
    clean: true,
    username: config.mqtt.username,
    password: config.mqtt.password,
  });
  mq.on('connect', () => {
    mq.subscribe(`${config.mqtt.topics.confirmacion}/diag`, { qos: 1 });
  });
  mq.on('message', (topic, msg) => {
    if (topic === `${config.mqtt.topics.confirmacion}/diag`) {
      try {
        ultimoDiagnostico = JSON.parse(msg.toString('utf8'));
      } catch {
        ultimoDiagnostico = { raw: msg.toString('utf8') };
      }
    }
  });

  const servidor = http.createServer(async (req, res) => {
    try {
      const url = new URL(req.url, `http://${req.headers.host || 'localhost'}`);

      if (req.method === 'GET' && url.pathname === '/health') {
        res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8' });
        res.end(
          JSON.stringify({
            ok: true,
            service: 'invernadero-automatizacion',
            apiBaseUrl: config.apiBaseUrl,
            webAppUrl: config.webAppUrl,
          }),
        );
        return;
      }

      if (req.method === 'GET' && url.pathname === '/') {
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        res.end(HTML);
        return;
      }

      if (req.method === 'GET' && url.pathname === '/api/estado') {
        const [nodoR, sensR, actR, alertR, cmdR, iaR, pktR, cntR] = await Promise.all([
          pool.query('SELECT * FROM inv.v_estado_nodo WHERE codigo = $1', [config.nodoCodigo]),
          pool.query('SELECT * FROM inv.v_ultima_medicion WHERE nodo = $1 ORDER BY codigo', [config.nodoCodigo]),
          pool.query(
            `SELECT a.* FROM inv.actuador a JOIN inv.nodo n ON n.id = a.nodo_id
              WHERE n.codigo = $1 AND a.codigo = 'bomba_riego' LIMIT 1`,
            [config.nodoCodigo],
          ),
          pool.query('SELECT * FROM inv.v_alertas_activas WHERE nodo = $1 LIMIT 20', [config.nodoCodigo]),
          pool.query('SELECT id, accion, duracion_s, origen, estado, motivo, creado_en FROM inv.comando_actuador ORDER BY id DESC LIMIT 12'),
          pool.query("SELECT tipo, valor, confianza, detalle, generado_en FROM inv.prediccion_ia WHERE tipo = 'RECOMENDACION' ORDER BY generado_en DESC LIMIT 1"),
          pool.query('SELECT id, recibido_en, procesado, error_procesamiento, payload FROM inv.paquete ORDER BY id DESC LIMIT 1'),
          pool.query('SELECT count(*)::int AS n FROM inv.paquete'),
        ]);

        res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8' });
        res.end(
          JSON.stringify({
            nodo: nodoR.rows[0] ?? null,
            sensores: sensR.rows,
            actuador: actR.rows[0] ?? null,
            alertas: alertR.rows,
            comandos: cmdR.rows,
            ia: iaR.rows[0] ?? null,
            ultimoPaquete: pktR.rows[0] ?? null,
            totalPaquetes: cntR.rows[0]?.n ?? 0,
            ultimoDiagnostico,
          }),
        );
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/diag-hcsr04') {
        mq.publish(config.mqtt.topics.comandos, JSON.stringify({ actuador: 'bomba_riego', accion: 'DIAG_HCSR04' }), { qos: 1 });
        res.writeHead(204);
        res.end();
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/probar-bomba') {
        await pool.query(`
          INSERT INTO inv.comando_actuador (actuador_id, accion, duracion_s, origen, regla_id, motivo)
          SELECT a.id, 'ENCENDER', 5, 'REGLA',
                 (SELECT id FROM inv.regla_automatizacion WHERE estado_disparador = 'RIEGO_NECESARIO' LIMIT 1),
                 '[PRUEBA_HW] Prueba directa de relé GPIO 27 y bomba (5 s sin bloqueo de sensores)'
            FROM inv.actuador a JOIN inv.nodo n ON n.id = a.nodo_id
           WHERE n.codigo = $1 AND a.codigo = 'bomba_riego'
        `, [config.nodoCodigo]);
        res.writeHead(204);
        res.end();
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/regar') {
        await pool.query(`
          INSERT INTO inv.comando_actuador (actuador_id, accion, duracion_s, origen, regla_id, motivo)
          SELECT a.id, 'ENCENDER', 300, 'REGLA',
                 (SELECT id FROM inv.regla_automatizacion WHERE estado_disparador = 'RIEGO_NECESARIO' LIMIT 1),
                 'Activación manual (5 min) desde Tablero Local'
            FROM inv.actuador a JOIN inv.nodo n ON n.id = a.nodo_id
           WHERE n.codigo = $1 AND a.codigo = 'bomba_riego'
        `, [config.nodoCodigo]);
        res.writeHead(204);
        res.end();
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/apagar') {
        await pool.query(`
          INSERT INTO inv.comando_actuador (actuador_id, accion, origen, regla_id, motivo)
          SELECT a.id, 'APAGAR', 'REGLA',
                 (SELECT id FROM inv.regla_automatizacion WHERE accion = 'APAGAR' ORDER BY prioridad LIMIT 1),
                 'Paro desde Tablero Local'
            FROM inv.actuador a JOIN inv.nodo n ON n.id = a.nodo_id
           WHERE n.codigo = $1 AND a.codigo = 'bomba_riego'
        `, [config.nodoCodigo]);
        res.writeHead(204);
        res.end();
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/modo') {
        const modo = url.searchParams.get('modo') === 'MANUAL' ? 'MANUAL' : 'AUTOMATICO';
        await pool.query(
          `UPDATE inv.actuador a SET modo = $2, actualizado_en = now()
             FROM inv.nodo n WHERE a.nodo_id = n.id AND n.codigo = $1 AND a.codigo = 'bomba_riego'`,
          [config.nodoCodigo, modo],
        );
        res.writeHead(204);
        res.end();
        return;
      }

      if (req.method === 'POST' && url.pathname === '/api/ia') {
        const r = await ejecutarAsesorIa(pool, config);
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ insertadas: r.insertadas }));
        return;
      }

      res.writeHead(404, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: 'No encontrado' }));
    } catch (err) {
      res.writeHead(500, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: err.message }));
    }
  });

  await new Promise((res, rej) => {
    servidor.once('error', rej);
    servidor.listen(puerto, '0.0.0.0', res);
  });

  aviso(`Monitor auxiliar activo en puerto ${puerto} (API=${config.apiBaseUrl}, Web=${config.webAppUrl}, BD=${redactarUrl(config.databaseUrl)})`);

  return {
    puerto,
    async cerrar() {
      await mq.endAsync().catch(() => {});
      await new Promise((r) => servidor.close(r));
      if (!poolExterno) await pool.end().catch(() => {});
    },
  };
}

const esPrincipal = process.argv[1] && resolve(fileURLToPath(import.meta.url)).toLowerCase() === resolve(process.argv[1]).toLowerCase();
if (esPrincipal) {
  const cfg = cargarConfig();
  const t = await crearTableroLocal(cfg);
  const apagar = () => t.cerrar().then(() => process.exit(0));
  process.on('SIGINT', apagar);
  process.on('SIGTERM', apagar);
}
