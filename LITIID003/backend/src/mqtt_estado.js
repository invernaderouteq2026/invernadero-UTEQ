// Estado en memoria del cliente MQTT del suscriptor (sin efectos de red al importarse).
const estado = {
  habilitado: false,
  conectado: false,
  topicTelemetria: process.env.MQTT_TOPIC_TELEMETRIA || 'invernadero/albahaca/invernadero_albahaca_01/telemetria',
  topicEstado: process.env.MQTT_TOPIC_ESTADO || 'invernadero/albahaca/invernadero_albahaca_01/estado',
  esp32Estado: 'DESCONOCIDO',
  ultimoMensajeEn: null,
  ultimoError: null,
  pendientesBuffer: 0,
};

export function actualizarEstadoMqtt(parcial) {
  Object.assign(estado, parcial);
}

export function obtenerEstadoMqtt() {
  return { ...estado };
}
