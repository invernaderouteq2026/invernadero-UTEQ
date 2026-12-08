// Todas las consultas a Supabase del adaptador. Cada método recibe `ctx` ({ token }):
// con Bearer actúa como ese usuario (RLS por usuario); sin él, con la cuenta de equipo (APP_EMAIL).
import { clienteCuenta, clientePublico, env } from '../supabase.js';
import { ErrorApi } from './formato.js';

let cuenta; // promesa del cliente de equipo, creada al primer uso y reutilizada

const cliente = async ({ token } = {}) => {
  if (token) return clientePublico(token);
  cuenta ??= clienteCuenta(env('APP_EMAIL'), env('APP_PASSWORD')).catch((e) => {
    cuenta = undefined; // no cachear el fallo: se reintenta en la siguiente petición
    throw e;
  });
  return cuenta;
};

/** Errores de supabase-js / PostgREST -> ErrorApi (nunca se filtran detalles internos). */
export function aError(e, status) {
  if (e instanceof ErrorApi) return e;
  const code = String(e?.code ?? '');
  const msg = String(e?.message ?? '');
  if (/^Falta /.test(msg) || /No se pudo iniciar sesión como/.test(msg)) return new ErrorApi(503, 'Backend sin configurar o cuenta de equipo no disponible');
  if (status === 401 || code === 'PGRST301' || code === 'PGRST303' || /jwt/i.test(msg)) return new ErrorApi(401, 'Token inválido o vencido');
  if (code === '42501') return new ErrorApi(403, 'Sin permiso para esta operación');
  if (code === 'P0002' || code === 'PGRST116') return new ErrorApi(404, 'Recurso no encontrado');
  // Solo errores de parámetros son del cliente; el resto de PGRST1xx (p. ej. PGRST106 esquema no expuesto) es configuración -> 500 con log.
  if (/^(22|23)/.test(code) || ['PGRST100', 'PGRST102', 'PGRST103'].includes(code)) return new ErrorApi(400, 'Datos inválidos para la base de datos');
  if (/fetch failed|network|ECONN|ENOTFOUND|ETIMEDOUT|timed? ?out|EAI_AGAIN/i.test(msg)) return new ErrorApi(503, 'Supabase no disponible');
  const err = new ErrorApi(500, 'Error interno');
  err.causa = `${code} ${msg}`.trim(); // solo para el log del servidor
  return err;
}

async function q(ctx, f, conCuenta = false) {
  try {
    const r = await f(await cliente(ctx));
    if (r.error) throw aError(r.error, r.status);
    return conCuenta ? r : r.data;
  } catch (e) {
    const err = aError(e);
    if (err.estado === 401 && !ctx?.token) cuenta = undefined; // sesión de equipo vencida: volver a entrar en la siguiente petición
    throw err;
  }
}

const iso = (d) => new Date(d).toISOString();

/** Filtros y página de /api/v1/audit/logs sobre un query builder de supabase-js (exportada para probarla sin red). */
export function filtrosBitacora(s, { device, tipos, desde, hasta, pagina, porPagina }) {
  if (device) s = s.eq('dispositivo', device);
  if (tipos) s = s.in('tipo', tipos);
  if (desde) s = s.gte('ocurrido_en', iso(desde));
  if (hasta) s = s.lt('ocurrido_en', iso(hasta));
  const inicio = (pagina - 1) * porPagina;
  return s.order('ocurrido_en', { ascending: false }).range(inicio, inicio + porPagina - 1);
}

/**
 * Aplica filtros sobre inv.medicion aprovechando los índices
 * ix_medicion_sensor_var_t (sensor_id, variable_id, tomado_en DESC) y
 * ix_medicion_t_brin (tomado_en) para consultas históricas por sensor.
 *
 * @param {object} s Query builder de supabase-js sobre inv.medicion.
 * @param {object} opts Parámetros de filtrado y paginación.
 * @returns {object} Query builder configurado.
 */
export function filtrosMedicion(s, { sensorId, variableId, excludeSensorId, desde, hasta, pagina, porPagina }) {
  if (sensorId != null) s = s.eq('sensor_id', sensorId);
  if (variableId != null) s = s.eq('variable_id', variableId);
  if (sensorId == null && excludeSensorId != null) s = s.neq('sensor_id', excludeSensorId);
  if (desde !== undefined) s = s.gte('tomado_en', iso(desde));
  if (hasta !== undefined) s = s.lt('tomado_en', iso(hasta));
  const inicio = (pagina - 1) * porPagina;
  return s.order('tomado_en', { ascending: false }).order('id', { ascending: false }).range(inicio, inicio + porPagina - 1);
}

/**
 * Formatea una fila de inv.medicion al esquema de v_bitacora para mostrar
 * lecturas reales de cada sensor (SENS-*) en Histórico & Reportes.
 *
 * @param {object} m Fila de inv.medicion.
 * @param {object|undefined} meta Metadatos del sensor/variable desde v_ultima_medicion.
 * @returns {object} Fila compatible con filaBitacora().
 */
export function medicionABitacora(m, meta) {
  const codigo = meta?.codigo ?? `SENSOR-${m.sensor_id}`;
  const nombre = meta?.variable_nombre ?? meta?.variable ?? 'Medición';
  const zona = meta?.zona ? ` (${meta.zona})` : '';
  const unidad = meta?.unidad ? ` ${meta.unidad}` : '';
  const valorTxt = m.valor != null ? `${Number(m.valor)}${unidad}` : 'Sin lectura';
  return {
    ocurrido_en: m.tomado_en,
    tipo: 'telemetry',
    dispositivo: codigo,
    detalle: `${nombre}${zona}: ${valorTxt}`,
    disparador: 'ESP32',
    estado: m.estado || (m.valido ? 'OK' : 'ERROR_HW'),
  };
}

export function crearDatos() {
  return {
    async login(email, password) {
      try {
        const pub = clientePublico();
        const { data, error } = await pub.auth.signInWithPassword({ email, password });
        if (error) {
          if (error.status === 400 || error.status === 401 || error.status === 422) throw new ErrorApi(401, 'Credenciales inválidas');
          throw aError(error);
        }
        const token = data.session.access_token;
        const usuario = await q({ token }, (c) => c.from('usuario').select('id,nombre,rol').eq('auth_id', data.user.id).maybeSingle());
        return { token, usuario };
      } catch (e) {
        throw aError(e);
      }
    },

    ultimas: (ctx) => q(ctx, (c) => c.from('v_ultima_medicion').select('*').order('codigo')),

    historico: (ctx, { nodo, variable, desde, hasta, intervalo }) =>
      q(ctx, (c) => c.rpc('fn_historico', { p_nodo: nodo, p_variable: variable, p_desde: iso(desde), p_hasta: iso(hasta), p_intervalo: intervalo })),

    async estadistica(ctx, codigo, desde, hasta) {
      const r = await q(ctx, (c) => c.rpc('fn_estadistica', { p_codigo: codigo, p_desde: iso(desde), p_hasta: iso(hasta) }));
      return (Array.isArray(r) ? r[0] : r) ?? null;
    },

    /** { invernadero, cultivo } del (único) invernadero. */
    async invernadero(ctx) {
      const invernadero = await q(ctx, (c) => c.from('invernadero').select('*').order('id').limit(1).maybeSingle());
      if (!invernadero) throw new ErrorApi(404, 'Invernadero no encontrado');
      const cultivo = await q(ctx, (c) => c.from('cultivo').select('*').eq('id', invernadero.cultivo_id).maybeSingle());
      return { invernadero, cultivo };
    },

    estadoNodos: (ctx) => q(ctx, (c) => c.from('v_estado_nodo').select('*').order('codigo')),

    upsertUmbral: (ctx, fila) => q(ctx, (c) => c.from('umbral').upsert(fila, { onConflict: 'cultivo_id,variable_id' })),

    /** Reglas activas con el nombre y código de su actuador (dos consultas simples, sin depender de FKs embebidas). */
    async reglas(ctx) {
      const [reglas, acts] = await Promise.all([
        q(ctx, (c) => c.from('regla_automatizacion').select('id,nombre,estado_disparador,actuador_id,accion,duracion_s,espera_s,prioridad,activa').eq('activa', true).order('prioridad')),
        q(ctx, (c) => c.from('actuador').select('id,codigo,nombre')),
      ]);
      const mapa = new Map(acts.map((a) => [a.id, a]));
      return reglas.map((r) => ({
        ...r,
        actuador: mapa.get(r.actuador_id)?.nombre ?? null,
        actuador_codigo: mapa.get(r.actuador_id)?.codigo ?? null,
      }));
    },

    crearRegla: (ctx, fila) =>
      q(ctx, (c) => c.from('regla_automatizacion').insert(fila).select('*').single()),

    actuadores: (ctx) => q(ctx, (c) => c.from('actuador').select('*').order('id')),

    comandos: (ctx) =>
      q(ctx, (c) => c.from('comando_actuador').select('id,actuador_id,accion,duracion_s,valor,estado,creado_en').order('creado_en', { ascending: false }).limit(100)),

    prediccion: async (ctx) =>
      (await q(ctx, (c) => c.from('prediccion_ia').select('detalle,generado_en').eq('tipo', 'RECOMENDACION').order('generado_en', { ascending: false }).limit(1)))[0] ?? null,

    predicciones: (ctx, limite = 10) =>
      q(ctx, (c) => c.from('prediccion_ia').select('id,nodo_id,variable_id,modelo,tipo,generado_en,objetivo_en,valor,confianza,detalle').order('generado_en', { ascending: false }).limit(limite)),

    estadosSensor: (ctx) =>
      q(ctx, (c) => c.from('estado_sensor').select('codigo,categoria,descripcion,accion_sugerida').order('codigo')),

    crearComando: (ctx, fila) =>
      q(ctx, (c) => c.from('comando_actuador').insert({ ...fila, origen: 'MANUAL' }).select('id,estado').single()),

    detenerTodo: (ctx, motivo) => q(ctx, (c) => c.rpc('fn_detener_todo', { p_motivo: motivo })),

    calibrar: (ctx, codigo, calibracion) => q(ctx, (c) => c.rpc('fn_calibrar_sensor', { p_codigo: codigo, p_calibracion: calibracion })),

    async alertas(ctx) {
      const desde = new Date(Date.now() - 7 * 86_400_000).toISOString();
      const [abiertas, resueltas] = await Promise.all([
        q(ctx, (c) => c.from('v_alertas_activas').select('*').order('ultima_vez_en', { ascending: false }).limit(100)),
        q(ctx, (c) =>
          c.from('alerta').select('id,sensor_id,estado,categoria,mensaje,abierta_en,ultima_vez_en,ocurrencias,resuelta_en,reconocida_en')
            .not('resuelta_en', 'is', null).gte('resuelta_en', desde).order('resuelta_en', { ascending: false }).limit(100)),
      ]);
      return { abiertas, resueltas };
    },

    actividades: (ctx) => q(ctx, (c) => c.from('actividad').select('*').order('programada_en', { ascending: false }).limit(100)),

    crearActividad: (ctx, fila) => q(ctx, (c) => c.from('actividad').insert(fila)),

    /** Actualiza el estado de una actividad existente (PENDIENTE | EN_PROCESO | COMPLETADA). */
    actualizarActividad: (ctx, id, estado) =>
      q(ctx, (c) => c.from('actividad').update({ estado }).eq('id', id).select('id').maybeSingle()),

    async bitacora(ctx, filtros) {
      const { device, tipos, desde, hasta, pagina, porPagina } = filtros;
      const incluyeTelemetria = !tipos || tipos.includes('telemetry');
      const esSensor = typeof device === 'string' && device.startsWith('SENS-');
      const consultarMediciones = incluyeTelemetria && (!device || esSensor);

      // Para carga inicial (Todos/Telemetría) o filtrado por sensor SENS-*, leer
      // directamente inv.medicion para mostrar los valores reales de cada sensor.
      if (consultarMediciones) {
        const catalogo = await q(ctx, (c) => c.from('v_ultima_medicion').select('codigo,sensor_id,variable_id,variable,variable_nombre,unidad,zona'));
        const porCodigo = new Map();
        const porPar = new Map();
        for (const row of catalogo) {
          porCodigo.set(row.codigo, row);
          porPar.set(`${row.sensor_id}:${row.variable_id}`, row);
        }

        const oculto = porCodigo.get('SENS-TEMP-S01');
        let sensorId = null;
        let variableId = null;
        if (esSensor) {
          const meta = porCodigo.get(device);
          if (!meta || device === 'SENS-TEMP-S01') return { filas: [], total: 0 };
          sensorId = meta.sensor_id;
          variableId = meta.variable_id;
        }

        const r = await q(
          ctx,
          (c) =>
            filtrosMedicion(
              c.from('medicion').select('id,tomado_en,sensor_id,variable_id,valor,estado,valido', { count: 'exact' }),
              { sensorId, variableId, excludeSensorId: oculto?.sensor_id ?? null, desde, hasta, pagina, porPagina },
            ),
          true,
        );
        const filas = (r.data ?? []).map((m) => medicionABitacora(m, porPar.get(`${m.sensor_id}:${m.variable_id}`)));
        return { filas, total: r.count ?? filas.length };
      }

      // Para comandos manuales/automáticos, alertas o nodo/actuador, consultar v_bitacora.
      const r = await q(
        ctx,
        (c) => {
          let qb = c.from('v_bitacora').select('*', { count: 'exact' });
          if (!device) qb = qb.neq('dispositivo', 'SENS-TEMP-S01');
          return filtrosBitacora(qb, filtros);
        },
        true,
      );
      return { filas: r.data, total: r.count ?? r.data.length };
    },
  };
}
