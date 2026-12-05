// Pruebas de integración contra Supabase real (se omiten si faltan variables en entorno/.env).
import { after, before, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { crearApp } from '../../src/api/app.js';
import { crearDatos } from '../../src/api/datos.js';
import { clientePublico, clienteServicio } from '../../src/supabase.js';

const tieneEnv = Boolean(
  process.env.SUPABASE_URL &&
  process.env.SUPABASE_ANON_KEY &&
  process.env.APP_EMAIL &&
  process.env.APP_PASSWORD,
);

describe('integración Supabase real', { skip: !tieneEnv }, () => {
  let servidor, base;

  before(async () => {
    servidor = crearApp({ datos: crearDatos() }).listen(0);
    await new Promise((r) => servidor.once('listening', r));
    base = `http://127.0.0.1:${servidor.address().port}`;
  });

  after(() => servidor?.close());

  test('GET /health, /dispositivos, /api/v1/telemetry/live y /api/v1/rules responden 200', async () => {
    for (const ruta of ['/health', '/dispositivos', '/api/v1/telemetry/live', '/api/v1/rules', '/api/v1/states']) {
      const res = await fetch(base + ruta);
      assert.equal(res.status, 200, `${ruta} devolvió ${res.status}`);
    }
  });

  test('PostgREST rechaza anon sin token (401/403) y violación de unicidad (409)', async () => {
    const anon = clientePublico();
    const sinToken = await anon.from('nodo').select('id');
    assert.ok(sinToken.error, 'anon no debería poder leer inv.nodo');

    if (process.env.SUPABASE_SERVICE_ROLE_KEY) {
      const srv = clienteServicio();
      const dup = await srv.from('cultivo').insert({ codigo: 'albahaca', nombre_comun: 'Dup' });
      assert.equal(dup.status, 409, 'cultivo duplicado debe devolver HTTP 409');
    }
  });
});
