-- =============================================================================
--  MIGRACIÓN IDEMPOTENTE · Producción ESP32 actual + Automatización + Web
--  Fecha: 2026-12-04
--  Aplica sobre Supabase vivo (esquema inv) sin borrar paquetes ni lecturas.
-- =============================================================================

BEGIN;

-- 1. Alinear nodo con firmware actual (intervalo 15 s y topics reales)
UPDATE inv.nodo
   SET topic_telemetria = 'invernadero/albahaca/invernadero_albahaca_01/telemetria',
       topic_comandos   = 'invernadero/albahaca/invernadero_albahaca_01/comandos',
       intervalo_ms     = 15000
 WHERE codigo = 'invernadero_albahaca_01';

-- 2. Alinear pines físicos de sensores y actuadores al hardware actual
UPDATE inv.sensor s
   SET pines          = 'GPIO 5',
       gpio_principal = 5
  FROM inv.tipo_sensor t, inv.nodo n
 WHERE s.tipo_sensor_id = t.id
   AND s.nodo_id        = n.id
   AND n.codigo         = 'invernadero_albahaca_01'
   AND t.modelo         = 'DS18B20';

UPDATE inv.sensor s
   SET pines          = 'GPIO 19 (TRIG), GPIO 18 (ECHO)',
       gpio_principal = 19
  FROM inv.tipo_sensor t, inv.nodo n
 WHERE s.tipo_sensor_id = t.id
   AND s.nodo_id        = n.id
   AND n.codigo         = 'invernadero_albahaca_01'
   AND t.modelo         = 'HC-SR04';

UPDATE inv.actuador a
   SET pin            = 'GPIO 27',
       actualizado_en = now()
  FROM inv.nodo n
 WHERE a.nodo_id = n.id
   AND n.codigo  = 'invernadero_albahaca_01'
   AND a.codigo  = 'bomba_riego';

UPDATE inv.actuador a
   SET pin = 'GPIO 26 (opcional)'
  FROM inv.nodo n
 WHERE a.nodo_id = n.id
   AND n.codigo  = 'invernadero_albahaca_01'
   AND a.codigo  = 'calefactor_01';

-- 3. Estados climáticos y descripciones de pines actualizadas
INSERT INTO inv.estado_sensor (codigo, categoria, descripcion, accion_sugerida) VALUES
 ('ALERTA_FRIO_CRITICO',        'CRITICO',  'Temperatura de aire < 10.0 °C o raíz < 15.0 °C (riesgo de necrosis por frío)', 'Bloquear riego automático y proteger cultivo contra frío'),
 ('ALERTA_CALOR_EXTREMO',       'CRITICO',  'Temperatura del aire superior a 30.0 °C (estrés térmico)',                    'Ventilar manualmente (sin extractor físico conectado)'),
 ('ALERTA_AMBIENTE_SECO',       'ALERTA',   'Humedad relativa del aire inferior a 50.0 % (ambiente seco)',                  'Monitorear estrés hídrico (sin humidificador conectado)'),
 ('ALERTA_HUMEDAD_ALTA_HONGOS', 'CRITICO',  'Humedad relativa del aire superior a 85.0 % (riesgo alto de hongos)',          'Inhibir riego automático y ventilar manualmente'),
 ('FALLA_SENSOR',               'ERROR_HW', 'Falla o lectura inválida en sensores críticos (ultrasónico o suelo)',          'Bloquear riego automático y revisar conexiones de hardware'),
 ('ERROR_DS18B20_DESCONECTADO', 'ERROR_HW', 'DS18B20 devuelve -127 °C (desconectado)',                                       'Revisar GPIO 5 y resistencia de 4.7 kΩ'),
 ('ERROR_DS18B20',              'ERROR_HW', 'Falla del DS18B20',                                                           'Revisar GPIO 5 y resistencia de 4.7 kΩ'),
 ('ERROR_ULTRASONICO',          'ERROR_HW', 'Falla del HC-SR04',                                                           'Revisar TRIG (GPIO 19) y ECHO (GPIO 18)')
ON CONFLICT (codigo) DO UPDATE
   SET categoria       = EXCLUDED.categoria,
       descripcion     = EXCLUDED.descripcion,
       accion_sugerida = EXCLUDED.accion_sugerida;

-- 4. Matriz agronómica completa en inv.umbral (incluye aire DHT22)
INSERT INTO inv.umbral (cultivo_id, variable_id, min_optimo, max_optimo, min_critico, max_critico, fuente)
SELECT c.id, v.id, x.min_opt, x.max_opt, x.min_crit, x.max_crit, x.fuente
  FROM (VALUES
        ('temperatura_aire',  18.00, 25.00, 10.00::numeric, 30.00::numeric, 'Matriz agronómica albahaca (DHT22)'),
        ('humedad_aire',      50.00, 70.00, NULL::numeric,  85.00::numeric, 'Matriz agronómica albahaca (DHT22)'),
        ('humedad_suelo',     35.00, 75.00, NULL::numeric,  NULL::numeric,  'Firmware ESP32 v1.0'),
        ('temperatura_suelo', 15.00, 28.00, NULL::numeric,  NULL::numeric,  'Firmware ESP32 v1.0'),
        ('iluminancia',     2000.00, 15000.00, NULL::numeric, NULL::numeric, 'Firmware ESP32 v1.0'),
        ('nivel_tanque',      NULL::numeric, NULL::numeric, 15.00::numeric, NULL::numeric, 'Firmware ESP32 v1.0')
       ) AS x(variable, min_opt, max_opt, min_crit, max_crit, fuente)
  JOIN inv.variable v ON v.codigo = x.variable
  CROSS JOIN inv.cultivo c
 WHERE c.codigo = 'albahaca'
ON CONFLICT (cultivo_id, variable_id) DO UPDATE
   SET min_optimo  = EXCLUDED.min_optimo,
       max_optimo  = EXCLUDED.max_optimo,
       min_critico = EXCLUDED.min_critico,
       max_critico = EXCLUDED.max_critico,
       fuente      = EXCLUDED.fuente;

-- 5. Reglas priorizadas P1-P4 sobre bomba_riego
WITH reglas(nombre, estado_disparador, accion, duracion_s, espera_s, prioridad, activa) AS (
    VALUES
        ('P1: Bloquear bomba si tanque <= 15 %',          'ALERTA_BOMBA_EN_SECO',       'APAGAR',   NULL::int, 0,   1, true),
        ('P1: Bloquear bomba por falla de ultrasónico',   'ERROR_ULTRASONICO',          'APAGAR',   NULL::int, 0,   1, true),
        ('P1: Bloquear bomba por falla crítica sensor',   'FALLA_SENSOR',               'APAGAR',   NULL::int, 0,   1, true),
        ('P2: Cortar riego por inundación (> 75 %)',      'PELIGRO_INUNDACION',         'APAGAR',   NULL::int, 0,   2, true),
        ('P3: Bloquear riego por frío extremo',           'ALERTA_FRIO_CRITICO',        'APAGAR',   NULL::int, 0,   3, true),
        ('P3: Inhibir riego por riesgo de hongos (>85%)', 'ALERTA_HUMEDAD_ALTA_HONGOS', 'APAGAR',   NULL::int, 0,   3, true),
        ('P4: Regar cuando el sustrato esté seco (<35%)', 'RIEGO_NECESARIO',            'ENCENDER', 10,        300, 4, true)
),
bomba AS (
    SELECT a.id AS actuador_id
      FROM inv.actuador a
      JOIN inv.nodo n ON n.id = a.nodo_id
     WHERE n.codigo = 'invernadero_albahaca_01'
       AND a.codigo = 'bomba_riego'
     LIMIT 1
),
actualizadas AS (
    UPDATE inv.regla_automatizacion r
       SET nombre     = reg.nombre,
           accion     = reg.accion,
           duracion_s = reg.duracion_s,
           espera_s   = reg.espera_s,
           prioridad  = reg.prioridad,
           activa     = reg.activa
      FROM reglas reg, bomba b
     WHERE r.actuador_id = b.actuador_id
       AND r.estado_disparador = reg.estado_disparador
    RETURNING r.actuador_id, r.estado_disparador
)
INSERT INTO inv.regla_automatizacion (nombre, estado_disparador, actuador_id, accion, duracion_s, espera_s, prioridad, activa)
SELECT reg.nombre, reg.estado_disparador, b.actuador_id, reg.accion, reg.duracion_s, reg.espera_s, reg.prioridad, reg.activa
  FROM reglas reg
 CROSS JOIN bomba b
 WHERE NOT EXISTS (
     SELECT 1
       FROM inv.regla_automatizacion r
      WHERE r.actuador_id = b.actuador_id
        AND r.estado_disparador = reg.estado_disparador
 );

-- 6. Actualizar fn_ingestar_paquete para sincronizar estado de actuadores desde el JSON
CREATE OR REPLACE FUNCTION inv.fn_ingestar_paquete(
    p_payload     jsonb,
    p_topic       text        DEFAULT NULL,
    p_recibido_en timestamptz DEFAULT now()
) RETURNS bigint
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = inv, pg_temp
AS $$
DECLARE
    v_paquete_id bigint;
    v_nodo_id    smallint;
    v_codigo     text;
    v_s          jsonb;
    v_b          jsonb;
    v_ts_disp    timestamptz;
    v_estado     text;
    v_categoria  text;
    v_fuera      boolean;
    v_avisos     text[] := '{}';
    r            record;
BEGIN
    IF p_payload IS NULL OR jsonb_typeof(p_payload) <> 'object' THEN
        INSERT INTO inv.paquete (topic, recibido_en, payload, error_procesamiento)
        VALUES (left(p_topic, 160), p_recibido_en, p_payload,
                CASE WHEN p_payload IS NULL THEN 'Payload vacío' ELSE 'El payload no es un objeto JSON' END)
        RETURNING id INTO v_paquete_id;
        RETURN v_paquete_id;
    END IF;

    v_codigo := left(p_payload ->> 'nodo_id', 60);
    v_s      := p_payload -> 'sensores';

    BEGIN
        v_ts_disp := (p_payload ->> 'timestamp')::timestamptz;
    EXCEPTION WHEN others THEN
        v_ts_disp := NULL;
    END;

    SELECT id INTO v_nodo_id FROM inv.nodo WHERE codigo = v_codigo AND activo;

    INSERT INTO inv.paquete (nodo_id, nodo_codigo, topic, recibido_en, ts_dispositivo, estado_general, payload)
    VALUES (v_nodo_id, v_codigo, left(p_topic, 160), p_recibido_en, v_ts_disp,
            left(p_payload ->> 'estado_general', 40), p_payload)
    ON CONFLICT (nodo_codigo, recibido_en) DO NOTHING
    RETURNING id INTO v_paquete_id;

    IF v_paquete_id IS NULL THEN
        SELECT id INTO v_paquete_id FROM inv.paquete
         WHERE nodo_codigo = v_codigo AND recibido_en = p_recibido_en;
        RETURN v_paquete_id;
    END IF;

    IF v_nodo_id IS NULL THEN
        UPDATE inv.paquete
           SET error_procesamiento = 'Nodo no registrado o inactivo: ' || coalesce(v_codigo, '(sin nodo_id)')
         WHERE id = v_paquete_id;
        RETURN v_paquete_id;
    END IF;

    IF v_s IS NULL OR jsonb_typeof(v_s) <> 'object' THEN
        UPDATE inv.paquete SET error_procesamiento = 'El JSON no trae el objeto "sensores"'
         WHERE id = v_paquete_id;
        RETURN v_paquete_id;
    END IF;

    FOR r IN
        SELECT s.id AS sensor_id, s.tipo_sensor_id, s.indice, t.clave_json, t.es_arreglo
          FROM inv.sensor s
          JOIN inv.tipo_sensor t ON t.id = s.tipo_sensor_id
         WHERE s.nodo_id = v_nodo_id AND s.activo
         ORDER BY t.id, s.indice
    LOOP
        v_b := NULL;
        IF r.es_arreglo THEN
            IF jsonb_typeof(v_s -> r.clave_json) = 'array' THEN
                SELECT a.e INTO v_b
                  FROM jsonb_array_elements(v_s -> r.clave_json) WITH ORDINALITY AS a(e, o)
                 WHERE coalesce(substring(a.e ->> 'id' FROM '(\d{1,4})\s*$')::int, a.o::int) = r.indice
                 LIMIT 1;
            END IF;
        ELSE
            v_b := v_s -> r.clave_json;
        END IF;

        IF v_b IS NULL OR jsonb_typeof(v_b) <> 'object' THEN
            v_avisos := v_avisos || format('Sin datos para %s[%s]', r.clave_json, r.indice);
            CONTINUE;
        END IF;

        v_estado := left(upper(btrim(coalesce(nullif(v_b ->> 'estado', ''), 'SIN_ESTADO'))), 60);
        INSERT INTO inv.estado_sensor (codigo, categoria, descripcion)
        VALUES (v_estado, 'DESCONOCIDO', 'Alta automática: estado recibido del nodo que no estaba catalogado')
        ON CONFLICT (codigo) DO NOTHING;
        SELECT categoria INTO v_categoria FROM inv.estado_sensor WHERE codigo = v_estado;

        SELECT coalesce(bool_or(x.n IS NOT NULL AND (
                   (v.rango_min IS NOT NULL AND x.n < v.rango_min) OR
                   (v.rango_max IS NOT NULL AND x.n > v.rango_max))), false)
          INTO v_fuera
          FROM inv.tipo_sensor_variable tv
          JOIN inv.variable v ON v.id = tv.variable_id
          CROSS JOIN LATERAL (SELECT inv._num(v_b, VARIADIC tv.campos_json) AS n) x
         WHERE tv.tipo_sensor_id = r.tipo_sensor_id;

        IF v_fuera AND v_categoria <> 'ERROR_HW' THEN
            v_estado    := 'LECTURA_FUERA_DE_RANGO';
            v_categoria := 'ERROR_HW';
        END IF;

        INSERT INTO inv.medicion (paquete_id, sensor_id, variable_id, tomado_en, valor, estado, valido)
        SELECT v_paquete_id, r.sensor_id, v.id, p_recibido_en, x.valor, v_estado,
               (v_categoria <> 'ERROR_HW' AND x.valor IS NOT NULL
                AND (v.rango_min IS NULL OR x.valor >= v.rango_min)
                AND (v.rango_max IS NULL OR x.valor <= v.rango_max))
          FROM inv.tipo_sensor_variable tv
          JOIN inv.variable v ON v.id = tv.variable_id
          CROSS JOIN LATERAL (
                SELECT CASE WHEN abs(q.n) < 1e8 THEN round(q.n, 2) END AS valor
                  FROM (SELECT inv._num(v_b, VARIADIC tv.campos_json) AS n) q
          ) x
         WHERE tv.tipo_sensor_id = r.tipo_sensor_id
        ON CONFLICT (paquete_id, sensor_id, variable_id) DO NOTHING;
    END LOOP;

    -- ALERTAS ---------------------------------------------------------------
    UPDATE inv.alerta al
       SET resuelta_en = p_recibido_en
      FROM (SELECT DISTINCT sensor_id, estado FROM inv.medicion WHERE paquete_id = v_paquete_id) m
     WHERE al.sensor_id = m.sensor_id
       AND al.resuelta_en IS NULL
       AND al.estado <> m.estado;

    INSERT INTO inv.alerta AS al (nodo_id, sensor_id, estado, categoria, mensaje, abierta_en, ultima_vez_en)
    SELECT v_nodo_id, m.sensor_id, m.estado, e.categoria,
           left(s.nombre || ': ' || coalesce(e.descripcion, m.estado), 250),
           p_recibido_en, p_recibido_en
      FROM (SELECT DISTINCT sensor_id, estado FROM inv.medicion WHERE paquete_id = v_paquete_id) m
      JOIN inv.estado_sensor e ON e.codigo = m.estado
      JOIN inv.sensor s        ON s.id = m.sensor_id
     WHERE e.categoria IN ('ALERTA','CRITICO','ERROR_HW')
    ON CONFLICT (sensor_id, estado) WHERE resuelta_en IS NULL
    DO UPDATE SET ultima_vez_en = EXCLUDED.ultima_vez_en,
                  ocurrencias   = al.ocurrencias + 1;

    -- Sincronizar estado reportado de actuadores si viene en el JSON (ej. firmware autónomo)
    IF jsonb_typeof(p_payload -> 'actuadores') = 'object' THEN
        UPDATE inv.actuador a
           SET encendido      = (upper(btrim(act.val ->> 'estado')) = 'ENCENDIDO'),
               actualizado_en = greatest(a.actualizado_en, p_recibido_en)
          FROM jsonb_each(p_payload -> 'actuadores') AS act(cod, val)
         WHERE a.nodo_id = v_nodo_id
           AND a.codigo = act.cod
           AND jsonb_typeof(act.val) = 'object'
           AND upper(btrim(coalesce(act.val ->> 'estado', ''))) IN ('ENCENDIDO', 'APAGADO');
    END IF;

    UPDATE inv.nodo
       SET ultima_conexion = greatest(coalesce(ultima_conexion, p_recibido_en), p_recibido_en)
     WHERE id = v_nodo_id;

    UPDATE inv.paquete
       SET procesado = true,
           error_procesamiento = CASE WHEN cardinality(v_avisos) > 0
                                      THEN array_to_string(v_avisos, '; ') END
     WHERE id = v_paquete_id;

    RETURN v_paquete_id;
END $$;

REVOKE ALL ON FUNCTION inv.fn_ingestar_paquete(jsonb, text, timestamptz) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION inv.fn_ingestar_paquete(jsonb, text, timestamptz) TO service_role;

-- 7. Permitir a OPERADOR crear/editar reglas de automatización desde la web
DROP POLICY IF EXISTS escritura_insert ON inv.regla_automatizacion;
CREATE POLICY escritura_insert ON inv.regla_automatizacion FOR INSERT TO authenticated
WITH CHECK (inv.fn_rol_actual() = ANY ('{OPERADOR,AUTOMATIZACION,ADMIN}'::text[]));

DROP POLICY IF EXISTS escritura_update ON inv.regla_automatizacion;
CREATE POLICY escritura_update ON inv.regla_automatizacion FOR UPDATE TO authenticated
USING      (inv.fn_rol_actual() = ANY ('{OPERADOR,AUTOMATIZACION,ADMIN}'::text[]))
WITH CHECK (inv.fn_rol_actual() = ANY ('{OPERADOR,AUTOMATIZACION,ADMIN}'::text[]));

COMMIT;
