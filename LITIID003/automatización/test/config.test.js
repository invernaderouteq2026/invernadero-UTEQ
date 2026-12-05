import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { cargarConfig, redactarUrl, resolverDatabaseUrl } from '../src/config.js';

describe('configuración local de automatización', () => {
  it('usa DATABASE_URL directamente cuando está definida', () => {
    const url = resolverDatabaseUrl({
      env: { DATABASE_URL: 'postgresql://user:secreto@localhost:5432/mi_bd' },
    });
    assert.equal(url, 'postgresql://user:secreto@localhost:5432/mi_bd');
  });

  it('reutiliza LOCAL_DB_URL de backend/.env cambiando a DB_NAME', () => {
    const dir = mkdtempSync(join(tmpdir(), 'auto-cfg-'));
    try {
      const envPath = join(dir, '.env');
      writeFileSync(envPath, 'LOCAL_DB_URL=postgresql://postgres:clave123@localhost:5432/postgres\n');
      const url = resolverDatabaseUrl({
        env: { DB_NAME: 'invernadero_test' },
        backendEnvPath: envPath,
      });
      assert.equal(url, 'postgresql://postgres:clave123@localhost:5432/invernadero_test');
    } finally {
      rmSync(dir, { recursive: true, force: true });
    }
  });

  it('redacta la contraseña de la URL para logs', () => {
    assert.equal(
      redactarUrl('postgresql://postgres:supersecreto@localhost:5432/invernadero_test'),
      'postgresql://postgres:***@localhost:5432/invernadero_test',
    );
  });

  it('aplica valores por defecto seguros en cargarConfig', () => {
    const cfg = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres:x@localhost:5432/invernadero_test' },
    });
    assert.equal(cfg.dbSsl, false);
    assert.equal(cfg.dbPoolMax, 2);
    assert.equal(cfg.puenteIngestarTelemetria, true);
    assert.equal(cfg.nodoCodigo, 'invernadero_albahaca_01');
    assert.equal(cfg.evalIntervalMs, 3000);
    assert.equal(cfg.cmdTimeoutMs, 15000);
    assert.equal(cfg.mqtt.url, 'mqtt://localhost:1883');
    assert.equal(cfg.mqtt.topics.comandos, 'invernadero/albahaca/invernadero_albahaca_01/comandos');
  });

  it('detecta dbSsl automáticamente según host local o remoto y respeta DB_SSL explícito', () => {
    const local1 = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres:x@127.0.0.1:5432/inv' },
    });
    const localIp6 = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres:x@[::1]:5432/inv' },
    });
    const remoto = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres.ref:x@aws-0-us-west-1.pooler.supabase.com:5432/postgres' },
    });
    const forzadoTrue = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres:x@localhost:5432/inv', DB_SSL: 'true' },
    });
    const forzadoFalse = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres.ref:x@aws-0-us-west-1.pooler.supabase.com:5432/postgres', DB_SSL: 'false' },
    });

    assert.equal(local1.dbSsl, false);
    assert.equal(localIp6.dbSsl, false);
    assert.equal(remoto.dbSsl, true);
    assert.equal(forzadoTrue.dbSsl, true);
    assert.equal(forzadoFalse.dbSsl, false);
  });

  it('parsea dbPoolMax y puenteIngestarTelemetria correctamente', () => {
    const defecto = cargarConfig({
      skipDotEnv: true,
      env: { DATABASE_URL: 'postgresql://postgres:x@localhost:5432/inv', DB_POOL_MAX: '0' },
    });
    const personalizado = cargarConfig({
      skipDotEnv: true,
      env: {
        DATABASE_URL: 'postgresql://postgres:x@localhost:5432/inv',
        DB_POOL_MAX: '4',
        PUENTE_INGESTAR_TELEMETRIA: 'false',
      },
    });
    const reactivado = cargarConfig({
      skipDotEnv: true,
      env: {
        DATABASE_URL: 'postgresql://postgres:x@localhost:5432/inv',
        PUENTE_INGESTAR_TELEMETRIA: 'true',
      },
    });

    assert.equal(defecto.dbPoolMax, 2);
    assert.equal(defecto.puenteIngestarTelemetria, true);
    assert.equal(personalizado.dbPoolMax, 4);
    assert.equal(personalizado.puenteIngestarTelemetria, false);
    assert.equal(reactivado.puenteIngestarTelemetria, true);
  });
});
