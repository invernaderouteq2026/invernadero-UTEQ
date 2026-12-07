// =========================================================================
// Firmware ESP32 · Invernadero de Albahaca (Modo Híbrido con Watchdog)
// - Con Wi-Fi/MQTT y backend activo (heartbeat <= 2 min): control 100 % remoto.
// - Sin Wi-Fi o sin MQTT conectado: riego autónomo INMEDIATO (sin esperar el Watchdog).
// - Con MQTT conectado pero > 2 min sin heartbeat del servidor: respaldo autónomo local.
// - HC-SR04 en falla (0, NaN, <= 2 cm o > 400 cm): NO bloquea; se asume tanque 80 % disponible.
// - Candado de tanque solo con lectura ultrasónica VÁLIDA <= 15 %.
// - Riego autónomo por promedio de suelo: < 35 % enciende, >= 75 % apaga (histéresis).
// - Relé en GPIO 27 con lógica configurable mediante BOMBA_ON / BOMBA_OFF.
// =========================================================================

// Lógica del relevador de la bomba (invertir aquí si el módulo físico es activo-ALTO)
#define BOMBA_ON  LOW
#define BOMBA_OFF HIGH

#include <Arduino.h>
#include <Wire.h>
#include <BH1750.h>
#include <OneWire.h>
#include <DallasTemperature.h>
#include <DHT.h>
#include <math.h>
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <PubSubClient.h>
#include <ArduinoJson.h>
#include <queue>

// ==========================================
// CONFIGURACIÓN DE RED Y MQTT
// ==========================================
const char* WIFI_SSID     = "UTEQ-Alumnos";
const char* WIFI_PASSWORD = "";

const char* MQTT_BROKER   = "b19ca3e7.ala.us-east-1.emqxsl.com";
const int   MQTT_PORT     = 8883;
const char* MQTT_USER     = "esp32_albahaca";
const char* MQTT_PASS     = "4lb4h4c4_67//";

const char* TOPIC_TELEMETRIA  = "invernadero/albahaca/invernadero_albahaca_01/telemetria";
const char* TOPIC_ESTADO      = "invernadero/albahaca/invernadero_albahaca_01/estado";
const char* TOPIC_COMANDOS    = "invernadero/albahaca/invernadero_albahaca_01/comandos";
const char* TOPIC_CONFIRMACION = "invernadero/albahaca/invernadero_albahaca_01/confirmacion";

WiFiClientSecure espClient;
PubSubClient client(espClient);

// ==========================================
// BÚFER OFFLINE (MEMORIA TEMPORAL)
// ==========================================
std::queue<String> colaMensajesOffline;
const size_t CAPACIDAD_MAX_COLA = 120;

unsigned long ultimoEnvio = 0;
const unsigned long INTERVALO_ENVIO = 15000UL; // 15 segundos
unsigned long ultimoIntentoRedMs = 0;
const unsigned long INTERVALO_REINTENTO_RED_MS = 30000UL; // Reintentar red cada 30 s en modo offline

// ==========================================
// CONFIGURACIÓN DE PINES Y SENSORES (GUÍA DE YARA / BORNERAS)
// ==========================================
// DHT22 (Ambiente): pin digital asignado en bornera de la placa
#define DHTPIN 4
#define DHTTYPE DHT22
DHT dht(DHTPIN, DHTTYPE);

// Humedad de suelo capacitiva (ADC1: 32, 33, 34 -> seguros con WiFi activo)
const int PINES_SUELO[3] = {32, 33, 34};

// BH1750 (Luz - Bus I2C estándar)
const int SDA_PIN = 21;
const int SCL_PIN = 22;
BH1750 sensorLuz;
bool bh1750Iniciado = false;

// HC-SR04 (Nivel de agua)
const int TRIG_PIN = 19;
const int ECHO_PIN = 18;

// DS18B20 (Temperatura de suelo - OneWire con pull-up 4.7kΩ a 3.3V en placa)
const int ONE_WIRE_BUS = 5;
OneWire oneWire(ONE_WIRE_BUS);
DallasTemperature sensorTempSuelo(&oneWire);

// --- PIN ACTUADOR (BORNERA DE RELÉ / SISTEMA DE RIEGO) ---
const int PIN_RELEVADOR = 27;     // Bomba de riego (estados definidos por BOMBA_ON / BOMBA_OFF)

bool bombaEncendida = false;
const char* motivoBomba = "EN_ESPERA";
unsigned long inicioRiegoMs = 0;
unsigned long duracionRiegoMs = 0;
long comandoActivoId = -1;
long ultimoIdProcesado = -1;

bool tanqueBloqueado = false;
const char* motivoBloqueoTanque = "NINGUNO";

// Estado del tanque usado por la lógica de riego (bypass seguro si falla el HC-SR04)
const float TANQUE_NIVEL_DEFECTO_PCT = 80.0f;
float nivelTanquePct = TANQUE_NIVEL_DEFECTO_PCT;
bool tanqueDisponible = true;
bool ultrasonicoFallando = true;

// Último promedio de humedad de suelo (GPIO 32, 33, 34) para evaluar el riego en el loop
float promedioHumedadSuelo = 0.0f;
int sensoresSueloValidos = 0;

// Watchdog de comunicación con el backend (2 minutos)
const unsigned long WATCHDOG_SERVIDOR_MS = 120000UL;
bool recibioLatidoServidor = false;
unsigned long ultimoLatidoServidorMs = 0;
unsigned long momentoConexionMqttMs = 0;
bool enlaceUsbActivo = false;
unsigned long ultimoMensajeUsbMs = 0;
bool riegoAutonomoActivo = false;
bool pruebaHardwareActiva = false;

const unsigned long DURACION_DEFECTO_S = 10UL;
const unsigned long DURACION_MAX_S     = 3600UL;

bool controlRemotoVigente() {
  unsigned long ahora = millis();
  bool puenteUsbVigente = enlaceUsbActivo && (ahora - ultimoMensajeUsbMs) < WATCHDOG_SERVIDOR_MS;

  // Sin Wi-Fi o sin MQTT: modo autónomo inmediato, sin esperar el Watchdog de 2 min.
  // (Única excepción: puente USB con la laptop enviando comandos/heartbeats recientes.)
  if (WiFi.status() != WL_CONNECTED || !client.connected()) {
    return puenteUsbVigente;
  }
  if (recibioLatidoServidor && (ahora - ultimoLatidoServidorMs) < WATCHDOG_SERVIDOR_MS) {
    return true;
  }
  // Ventana inicial tras conectar MQTT esperando el primer heartbeat/comando del servidor
  return (ahora - momentoConexionMqttMs) < WATCHDOG_SERVIDOR_MS;
}

void bombaEncender() {
  digitalWrite(PIN_RELEVADOR, BOMBA_ON);
  bombaEncendida = true;
}

void bombaApagar(const char* motivo) {
  digitalWrite(PIN_RELEVADOR, BOMBA_OFF);
  bombaEncendida = false;
  pruebaHardwareActiva = false;
  duracionRiegoMs = 0;
  motivoBomba = motivo;
}

// Calibración
const int AIRE_CRUDO = 2450;
const int AGUA_CRUDO = 550;
const int ADC_MIN_VALIDO = 100;
const int ADC_MAX_VALIDO = 4000;

float humedad_filtrada[3] = {0, 0, 0};
bool filtroInicializado[3] = {false, false, false};
const float ALFA = 0.15f;

const float TEMP_OFFSET = 0.00f;
const float HUM_OFFSET = 0.00f;
const float DHT_TEMP_MIN = -40.0f;
const float DHT_TEMP_MAX = 80.0f;
const float DHT_HUM_MIN = 0.0f;
const float DHT_HUM_MAX = 100.0f;

const float DS_TEMP_MIN = -55.0f;
const float DS_TEMP_MAX = 125.0f;
const float DS_TEMP_AMBIGUA = 85.0f;
const float TOLERANCIA_85 = 0.01f;

const float TANQUE_VACIO_CM = 40.0f;
const float TANQUE_LLENO_CM = 5.0f;
const float HC_SR04_MIN_CM = 2.0f;
const float HC_SR04_MAX_CM = 400.0f;
const unsigned long TIMEOUT_ECO_US = 30000UL;

// ==========================================
// FUNCIONES DE CONECTIVIDAD DE COMANDOS Y CONFIRMACIÓN
// ==========================================
void publicarConfirmacion(long id, const char* accion, const char* estado, const char* motivo, long duracionS) {
  JsonDocument doc;
  doc["nodo_id"] = "invernadero_albahaca_01";
  if (id >= 0) {
    doc["id"] = id;
  }
  doc["actuador"] = "bomba_riego";
  doc["accion"] = accion;
  doc["estado"] = estado;
  if (motivo != nullptr && motivo[0] != '\0') {
    doc["motivo"] = motivo;
  }
  if (duracionS >= 0) {
    doc["duracion_s"] = duracionS;
  }
  doc["bomba_encendida"] = bombaEncendida;

  String confirmacion;
  serializeJson(doc, confirmacion);

  // Salida espejo por puerto serie para puente local USB cuando la red Wi-Fi bloquea el puerto 8883
  Serial.print("[USB_ACK]");
  Serial.println(confirmacion);

  if (!client.connected()) {
    return;
  }

  if (client.publish(TOPIC_CONFIRMACION, confirmacion.c_str())) {
    Serial.print("[MQTT] Confirmación enviada a ");
    Serial.print(TOPIC_CONFIRMACION);
    Serial.print(": ");
    Serial.println(confirmacion);
  } else {
    Serial.println("[MQTT] Error al publicar mensaje de confirmación.");
  }
}

void verificarTemporizadorBomba() {
  if (bombaEncendida && duracionRiegoMs > 0 && (millis() - inicioRiegoMs) >= duracionRiegoMs) {
    long idFinalizado = comandoActivoId;
    comandoActivoId = -1;
    bombaApagar("DURACION_COMPLETADA");
    Serial.println("[RIEGO] Temporizador cumplido: bomba apagada autónomamente.");
    publicarConfirmacion(idFinalizado, "APAGAR", "FINALIZADO", "DURACION_COMPLETADA", -1);
  }
}

void aplicarCandadoTanque() {
  if (pruebaHardwareActiva) {
    return;
  }
  if (tanqueBloqueado && bombaEncendida) {
    long idCortado = comandoActivoId;
    comandoActivoId = -1;
    riegoAutonomoActivo = false;
    bombaApagar(motivoBloqueoTanque);
    Serial.print("[SEGURIDAD] Candado local de tanque activado: ");
    Serial.println(motivoBloqueoTanque);
    publicarConfirmacion(idCortado, "APAGAR", "APAGADO_SEGURIDAD", motivoBloqueoTanque, -1);
  }
}

void ejecutarDiagnosticoHCSR04() {
  // 1. Prueba eléctrica del pin ECHO (GPIO 18): reposo, pull-up y pull-down internos
  pinMode(ECHO_PIN, INPUT);
  delay(2);
  int echoReposo = digitalRead(ECHO_PIN);

  pinMode(ECHO_PIN, INPUT_PULLUP);
  delay(2);
  int echoPullup = digitalRead(ECHO_PIN);

  pinMode(ECHO_PIN, INPUT_PULLDOWN);
  delay(2);
  int echoPulldown = digitalRead(ECHO_PIN);

  pinMode(ECHO_PIN, INPUT);
  delay(2);

  const char* estadoLineaEcho = "ACTIVO_BAJO_OK";
  if (echoPullup == HIGH && echoPulldown == LOW) {
    estadoLineaEcho = "PIN_FLOTANTE_CABLE_SUELTO_O_SIN_ENERGIA";
  } else if (echoReposo == HIGH && echoPulldown == HIGH) {
    estadoLineaEcho = "PEGADO_EN_HIGH_BLOQUEADO";
  }

  // 2. Ráfaga de 5 mediciones normales (TRIG=19, ECHO=18)
  long ecosNormales[5] = {0, 0, 0, 0, 0};
  int exitosNormales = 0;
  for (int i = 0; i < 5; i++) {
    digitalWrite(TRIG_PIN, LOW);
    delayMicroseconds(4);
    digitalWrite(TRIG_PIN, HIGH);
    delayMicroseconds(10);
    digitalWrite(TRIG_PIN, LOW);
    ecosNormales[i] = pulseIn(ECHO_PIN, HIGH, TIMEOUT_ECO_US);
    if (ecosNormales[i] > 0) exitosNormales++;
    delay(60);
  }

  // 3. Si las 5 normales dieron 0, probar pines invertidos (TRIG=18, ECHO=19)
  long ecoInvertidoMax = 0;
  if (exitosNormales == 0) {
    pinMode(ECHO_PIN, OUTPUT);
    digitalWrite(ECHO_PIN, LOW);
    pinMode(TRIG_PIN, INPUT);
    delay(5);
    for (int i = 0; i < 3; i++) {
      digitalWrite(ECHO_PIN, LOW);
      delayMicroseconds(4);
      digitalWrite(ECHO_PIN, HIGH);
      delayMicroseconds(10);
      digitalWrite(ECHO_PIN, LOW);
      long d = pulseIn(TRIG_PIN, HIGH, TIMEOUT_ECO_US);
      if (d > ecoInvertidoMax) ecoInvertidoMax = d;
      delay(60);
    }
    // Restaurar configuración original de pines
    pinMode(TRIG_PIN, OUTPUT);
    digitalWrite(TRIG_PIN, LOW);
    pinMode(ECHO_PIN, INPUT);
  }

  // 4. Verificación eléctrica segura del riel de DS18B20 (GPIO 5) e I2C (GPIO 21/22)
  // Sin escaneo completo de 126 direcciones para evitar bloqueo de esp32-hal-i2c en 2.0.17 si SDA/SCL están en LOW
  int nivelOneWireReposo = digitalRead(ONE_WIRE_BUS);
  uint8_t presenciaOneWire = oneWire.reset();
  int dispositivosDs18b20 = sensorTempSuelo.getDeviceCount();

  int sdaNivel = digitalRead(SDA_PIN);
  int sclNivel = digitalRead(SCL_PIN);

  JsonDocument doc;
  doc["ts_ms"] = millis();
  doc["core_arduino"] = ESP.getSdkVersion();
  doc["echo_gpio18_reposo"] = echoReposo;
  doc["echo_gpio18_pullup"] = echoPullup;
  doc["echo_gpio18_pulldown"] = echoPulldown;
  doc["linea_echo"] = estadoLineaEcho;

  JsonArray arr = doc["pulsos_us_19_a_18"].to<JsonArray>();
  for (int i = 0; i < 5; i++) {
    arr.add(ecosNormales[i]);
  }
  doc["eco_invertido_18_a_19_us"] = ecoInvertidoMax;
  doc["ds18b20_gpio5_nivel"] = nivelOneWireReposo;
  doc["ds18b20_presencia_1wire"] = presenciaOneWire;
  doc["ds18b20_detectados"] = dispositivosDs18b20;
  doc["i2c_sda21_nivel"] = sdaNivel;
  doc["i2c_scl22_nivel"] = sclNivel;

  JsonArray i2cArr = doc["i2c_detectados"].to<JsonArray>();
  if (sdaNivel == HIGH && sclNivel == HIGH) {
    const uint8_t dirsBh1750[2] = {0x23, 0x5C};
    for (int k = 0; k < 2; k++) {
      Wire.beginTransmission(dirsBh1750[k]);
      if (Wire.endTransmission() == 0) {
        String hexAddr = "0x" + String(dirsBh1750[k], HEX);
        i2cArr.add(hexAddr);
      }
    }
    if (!bh1750Iniciado && i2cArr.size() > 0) {
      bh1750Iniciado = sensorLuz.begin();
    }
  }
  doc["bh1750_iniciado"] = bh1750Iniciado;

  // Diagnóstico automático sintetizado
  const char* conclusion = "HC-SR04 respondiendo correctamente.";
  if (exitosNormales == 0) {
    if (ecoInvertidoMax > 0) {
      conclusion = "PINES INVERTIDOS: TRIG y ECHO están cruzados entre GPIO 19 y GPIO 18.";
    } else if (strcmp(estadoLineaEcho, "PIN_FLOTANTE_CABLE_SUELTO_O_SIN_ENERGIA") == 0) {
      conclusion = "GPIO 18 FLOTANTE: el pin ECHO no está conectado al ESP32 o el HC-SR04 no tiene VCC/GND.";
    } else if (strcmp(estadoLineaEcho, "PEGADO_EN_HIGH_BLOQUEADO") == 0) {
      conclusion = "ECHO PEGADO EN HIGH: módulo HC-SR04 trabado o alimentado con voltaje insuficiente (requiere 5V en VCC).";
    } else {
      conclusion = "ECHO en LOW activo (sí hay GND/conexión en GPIO 18), pero no dispara ultrasonido: revisar que VCC del HC-SR04 tenga 5V reales (no 3.3V) y que TRIG esté en GPIO 19.";
    }
  }
  doc["conclusion"] = conclusion;

  String salida;
  serializeJson(doc, salida);
  Serial.print("[USB_DIAG]");
  Serial.println(salida);
}

void procesarComandoEntrante(const String& payload) {
  Serial.print("[MQTT] Comando recibido en ");
  Serial.print(TOPIC_COMANDOS);
  Serial.print(": ");
  Serial.println(payload);

  JsonDocument doc;
  DeserializationError err = deserializeJson(doc, payload);
  if (err) {
    publicarConfirmacion(-1, "", "FALLIDO", "JSON_INVALIDO", -1);
    return;
  }

  long id = doc["id"] | -1L;
  const char* actuador = doc["actuador"] | "bomba_riego";
  const char* accion = doc["accion"] | "";
  long dur = doc["duracion_s"] | 0L;

  if (strcmp(actuador, "bomba_riego") != 0) {
    publicarConfirmacion(id, accion, "FALLIDO", "ACTUADOR_DESCONOCIDO", -1);
    return;
  }

  // Cualquier mensaje válido del backend renueva el Watchdog del servidor
  ultimoLatidoServidorMs = millis();
  recibioLatidoServidor = true;

  if (strcmp(accion, "HEARTBEAT") == 0) {
    if (riegoAutonomoActivo) {
      riegoAutonomoActivo = false;
      bombaApagar("SERVIDOR_RESTABLECIDO");
      Serial.println("[WATCHDOG] Heartbeat recibido: servidor activo, cediendo control al backend.");
    }
    return;
  }

  if (id >= 0 && id == ultimoIdProcesado && (strcmp(accion, "ENCENDER") == 0 || strcmp(accion, "APAGAR") == 0)) {
    publicarConfirmacion(id, accion, "CONFIRMADO", nullptr, -1);
    return;
  }

  if (strcmp(accion, "APAGAR") == 0) {
    riegoAutonomoActivo = false;
    bombaApagar("COMANDO_REMOTO_APAGAR");
    comandoActivoId = -1;
    if (id >= 0) ultimoIdProcesado = id;
    publicarConfirmacion(id, "APAGAR", "CONFIRMADO", nullptr, -1);
    return;
  }

  if (strcmp(accion, "DIAG_HCSR04") == 0) {
    ejecutarDiagnosticoHCSR04();
    return;
  }

  // Instrucción diagnóstica acotada (máx 15 s) para probar relé y bomba aunque los sensores estén en falla
  if (strcmp(accion, "PRUEBA_BOMBA") == 0) {
    riegoAutonomoActivo = false;
    long durPrueba = (dur > 0 && dur <= 15) ? dur : 5L;
    bombaEncender();
    pruebaHardwareActiva = true;
    motivoBomba = "PRUEBA_DIAGNOSTICO_HW";
    inicioRiegoMs = millis();
    duracionRiegoMs = (unsigned long)durPrueba * 1000UL;
    comandoActivoId = id;
    if (id >= 0) ultimoIdProcesado = id;
    Serial.print("[DIAGNÓSTICO] Prueba directa de bomba por ");
    Serial.print(durPrueba);
    Serial.println("s (ignorando bloqueo de sensores).");
    publicarConfirmacion(id, "ENCENDER", "CONFIRMADO", "PRUEBA_DIAGNOSTICO_HW", durPrueba);
    return;
  }

  if (strcmp(accion, "ENCENDER") == 0) {
    riegoAutonomoActivo = false;
    if (tanqueBloqueado) {
      bombaApagar(motivoBloqueoTanque);
      comandoActivoId = -1;
      publicarConfirmacion(id, "ENCENDER", "FALLIDO", motivoBloqueoTanque, -1);
      return;
    }

    if (dur <= 0) dur = (long)DURACION_DEFECTO_S;
    if ((unsigned long)dur > DURACION_MAX_S) dur = (long)DURACION_MAX_S;

    bombaEncender();
    motivoBomba = "COMANDO_REMOTO";
    inicioRiegoMs = millis();
    duracionRiegoMs = (unsigned long)dur * 1000UL;
    comandoActivoId = id;
    if (id >= 0) ultimoIdProcesado = id;

    publicarConfirmacion(id, "ENCENDER", "CONFIRMADO", nullptr, dur);
    return;
  }

  publicarConfirmacion(id, accion, "FALLIDO", "ACCION_DESCONOCIDA", -1);
}

void callbackMQTT(char* topic, byte* payload, unsigned int length) {
  // Evitar choques con comandos externos de EMQX Cloud mientras el puente USB local controla el nodo
  if (enlaceUsbActivo && (millis() - ultimoMensajeUsbMs) < WATCHDOG_SERVIDOR_MS) {
    Serial.println("[MQTT] Comando externo ignorado (puente USB local activo).");
    return;
  }

  String mensaje = "";
  mensaje.reserve(length);
  for (unsigned int i = 0; i < length; i++) {
    mensaje += (char)payload[i];
  }

  if (String(topic) == TOPIC_COMANDOS) {
    procesarComandoEntrante(mensaje);
  }
}

String bufferComandoSerial = "";

void leerComandosSerial() {
  while (Serial.available() > 0) {
    char c = (char)Serial.read();
    if (c == '\r') continue;
    if (c == '\n') {
      bufferComandoSerial.trim();
      if (bufferComandoSerial.startsWith("[USB_CMD]")) {
        String jsonCmd = bufferComandoSerial.substring(9);
        jsonCmd.trim();
        if (jsonCmd.length() > 0) {
          enlaceUsbActivo = true;
          ultimoMensajeUsbMs = millis();
          if (client.connected()) {
            client.disconnect();
            Serial.println("[MQTT] Desconectado de EMQX Cloud para evitar choque con puente USB local.");
          }
          procesarComandoEntrante(jsonCmd);
        }
      }
      bufferComandoSerial = "";
    } else if (bufferComandoSerial.length() < 512) {
      bufferComandoSerial += c;
    }
  }
}

// ==========================================
// FUNCIONES AUXILIARES
// ==========================================
bool lecturaSueloValida(int valor) {
  return valor >= ADC_MIN_VALIDO && valor <= ADC_MAX_VALIDO;
}

int calcularHumedadSuelo(float valorFiltrado) {
  if (!isfinite(valorFiltrado)) return -1;
  float denominador = (float)(AIRE_CRUDO - AGUA_CRUDO);
  if (fabsf(denominador) < 0.0001f) return -1;
  float porcentaje = 100.0f * (AIRE_CRUDO - valorFiltrado) / denominador;
  if (porcentaje < 0.0f) porcentaje = 0.0f;
  if (porcentaje > 100.0f) porcentaje = 100.0f;
  return (int)(porcentaje + 0.5f);
}

// ==========================================
// GESTIÓN DE BÚFER OFFLINE
// ==========================================
void guardarEnBufer(const String& json) {
  if (colaMensajesOffline.size() >= CAPACIDAD_MAX_COLA) {
    colaMensajesOffline.pop();
    Serial.println("[BÚFER] Advertencia: Búfer lleno. Se descartó la lectura más antigua.");
  }
  colaMensajesOffline.push(json);
  Serial.print("[BÚFER] Lectura guardada offline. Mensajes acumulados en RAM: ");
  Serial.println(colaMensajesOffline.size());
}

void vaciarBuferOffline() {
  if (colaMensajesOffline.empty()) return;
  Serial.println("\n[BÚFER] Recomunicación establecida. Procesando cola...");
  while (!colaMensajesOffline.empty() && client.connected()) {
    String jsonPendiente = colaMensajesOffline.front();
    if (client.publish(TOPIC_TELEMETRIA, jsonPendiente.c_str())) {
      colaMensajesOffline.pop();
      delay(100);
    } else {
      break;
    }
  }
}

// ==========================================
// FUNCIONES DE CONEXIÓN
// ==========================================
void conectarWiFi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.print("Conectando a Wi-Fi: ");
  Serial.println(WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  int intentos = 0;
  while (WiFi.status() != WL_CONNECTED && intentos < 20) {
    delay(500);
    verificarTemporizadorBomba();
    Serial.print(".");
    intentos++;
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\nWi-Fi Conectado.");
  } else {
    Serial.println("\n[RED] No se pudo conectar a Wi-Fi. Se operará en modo Offline.");
  }
}

void reconectarMQTT() {
  if (WiFi.status() != WL_CONNECTED) return;
  if (!client.connected()) {
    Serial.print("Intentando conexión MQTT a EMQX...");
    String clientId = "ESP32_Invernadero_" + String(random(0xffff), HEX);
    if (client.connect(clientId.c_str(), MQTT_USER, MQTT_PASS, TOPIC_ESTADO, 1, true, "OFFLINE")) {
      Serial.println(" ¡CONECTADO!");
      momentoConexionMqttMs = millis();
      client.publish(TOPIC_ESTADO, "ONLINE", true);

      if (client.subscribe(TOPIC_COMANDOS, 1)) {
        Serial.print("[MQTT] Suscrito activamente a: ");
        Serial.println(TOPIC_COMANDOS);
      } else {
        Serial.print("[MQTT] Error al suscribirse a: ");
        Serial.println(TOPIC_COMANDOS);
      }

      vaciarBuferOffline();
    } else {
      Serial.println(" Fallo, rc=" + String(client.state()));
    }
  }
}

// ==========================================
// CONSTRUCCIÓN DE JSON Y CONTROL DE RIEGO
// ==========================================
// ==========================================
// MEDICIÓN DEL TANQUE CON BYPASS DEL HC-SR04
// ==========================================
// Devuelve true si la lectura ultrasónica es válida. Actualiza nivelTanquePct, tanqueDisponible
// y tanqueBloqueado. Ante falla (0, NaN, <= 2 cm o > 400 cm) asume 80 % y tanque disponible.
bool medirTanque(float& dist_agua, int& pct_agua, const char*& agua_estado) {
  digitalWrite(TRIG_PIN, LOW);
  delayMicroseconds(2);
  digitalWrite(TRIG_PIN, HIGH);
  delayMicroseconds(10);
  digitalWrite(TRIG_PIN, LOW);
  long duracion = pulseIn(ECHO_PIN, HIGH, TIMEOUT_ECO_US);

  dist_agua = 0.0f;
  pct_agua = 0;
  agua_estado = "ERROR_ULTRASONICO";
  bool distanciaValida = false;

  if (duracion > 0) {
    dist_agua = duracion * 0.0343f / 2.0f;
    distanciaValida = isfinite(dist_agua) && dist_agua > HC_SR04_MIN_CM && dist_agua <= HC_SR04_MAX_CM;
    if (distanciaValida) {
      float denominador_tanque = TANQUE_VACIO_CM - TANQUE_LLENO_CM;
      if (fabsf(denominador_tanque) > 0.0001f) {
        float nivel = 100.0f * (TANQUE_VACIO_CM - dist_agua) / denominador_tanque;
        pct_agua = (int)(nivel + 0.5f);
        pct_agua = constrain(pct_agua, 0, 100);
        agua_estado = (pct_agua <= 15) ? "ALERTA_BOMBA_EN_SECO" : ((pct_agua >= 85) ? "NIVEL_MAXIMO" : "NIVEL_SEGURO");
      } else {
        distanciaValida = false;
      }
    }
  }
  if (!distanciaValida) {
    dist_agua = 0.0f;  // El JSON conserva sus campos y reporta ERROR_ULTRASONICO con 0
    pct_agua = 0;
    agua_estado = "ERROR_ULTRASONICO";
  }

  if (distanciaValida) {
    ultrasonicoFallando = false;
    nivelTanquePct = (float)pct_agua;
    tanqueDisponible = (pct_agua > 15);
  } else {
    // Bypass: el sensor no es confiable, se asume un valor seguro para permitir regar
    ultrasonicoFallando = true;
    nivelTanquePct = TANQUE_NIVEL_DEFECTO_PCT;
    tanqueDisponible = true;
  }

  tanqueBloqueado = !tanqueDisponible;
  motivoBloqueoTanque = tanqueBloqueado ? "ALERTA_TANQUE_VACIO" : "NINGUNO";
  return distanciaValida;
}

// ==========================================
// REGLAS AGRONÓMICAS DE RIEGO AUTÓNOMO (SUELO GPIO 32/33/34)
// ==========================================
// Se llama en cada vuelta del loop y tras cada lectura: < 35 % enciende, >= 75 % apaga.
// Entre 35 % y 75 % conserva el estado actual (histéresis).
void evaluarRiegoAutonomo() {
  if (pruebaHardwareActiva) {
    return;  // La prueba diagnóstica de 5 s tiene prioridad y termina por temporizador
  }

  bool servidorEnControl = controlRemotoVigente();
  // Con el backend al mando solo se supervisa el apagado de un ciclo autónomo previo
  if (servidorEnControl && !riegoAutonomoActivo) {
    return;
  }

  if (!tanqueDisponible) {
    if (bombaEncendida) {
      riegoAutonomoActivo = false;
      comandoActivoId = -1;
      bombaApagar(motivoBloqueoTanque);
    }
    return;
  }

  if (sensoresSueloValidos <= 0) {
    if (bombaEncendida && (riegoAutonomoActivo || !servidorEnControl)) {
      riegoAutonomoActivo = false;
      comandoActivoId = -1;
      bombaApagar("ERROR_SENSORES_SUELO");
    }
    return;
  }

  if (promedioHumedadSuelo >= 75.0f) {
    if (bombaEncendida && (riegoAutonomoActivo || !servidorEnControl)) {
      riegoAutonomoActivo = false;
      comandoActivoId = -1;
      bombaApagar("AUTONOMO_HUMEDAD_OPTIMA");
    }
    return;
  }

  if (servidorEnControl) {
    return;  // Control remoto recuperado: no iniciar nuevos riegos autónomos
  }

  if (promedioHumedadSuelo < 35.0f) {
    if (!bombaEncendida) {
      bombaEncender();
      duracionRiegoMs = 0;  // En autónomo corta por umbral (>= 75 %) o por tanque vacío real
      comandoActivoId = -1;
      riegoAutonomoActivo = true;
      motivoBomba = "AUTONOMO_SUSTRATO_BAJO";
      Serial.print("[AUTONOMO] Suelo ");
      Serial.print(promedioHumedadSuelo, 1);
      Serial.println("% < 35%: bomba ENCENDIDA.");
    }
    return;
  }

  // Rango 35 % - 75 %: mantener estado (histéresis)
  if (bombaEncendida && riegoAutonomoActivo) {
    motivoBomba = "AUTONOMO_RANGO_ESTABLE";
  } else if (!bombaEncendida) {
    motivoBomba = "AUTONOMO_EN_ESPERA";
  }
}

// Filtro de mediana de 3 lecturas para BH1750: descarta picos espurios I2C (~54 612 lx = 0xFFFF/1.2)
float leerLuxesMediana3() {
  const float LUX_SATURACION_I2C = 54000.0f;
  float muestras[3];
  int validas = 0;

  for (int i = 0; i < 3; i++) {
    if (i > 0) {
      delay(130);  // Tiempo de conversión del BH1750 en modo alta resolución (120 ms)
      verificarTemporizadorBomba();
    }
    float v = sensorLuz.readLightLevel();
    if (isfinite(v) && v >= 0.0f && v < LUX_SATURACION_I2C) {
      muestras[validas++] = v;
    }
  }

  if (validas == 0) {
    return -1.0f;
  }
  if (validas == 1) {
    return muestras[0];
  }
  if (validas == 2) {
    return (muestras[0] + muestras[1]) * 0.5f;
  }
  // Ordenamiento simple de 3 elementos para obtener la mediana
  if (muestras[0] > muestras[1]) { float t = muestras[0]; muestras[0] = muestras[1]; muestras[1] = t; }
  if (muestras[1] > muestras[2]) { float t = muestras[1]; muestras[1] = muestras[2]; muestras[2] = t; }
  if (muestras[0] > muestras[1]) { float t = muestras[0]; muestras[0] = muestras[1]; muestras[1] = t; }
  return muestras[1];
}

String construirJSON() {
  // 1. DHT22
  float h_raw = dht.readHumidity();
  float t_raw = dht.readTemperature();
  bool tempAmbienteValida = isfinite(t_raw) && t_raw >= DHT_TEMP_MIN && t_raw <= DHT_TEMP_MAX;
  bool humedadAmbienteValida = isfinite(h_raw) && h_raw >= DHT_HUM_MIN && h_raw <= DHT_HUM_MAX;
  float t_calib = tempAmbienteValida ? (t_raw + TEMP_OFFSET) : 0.0f;
  float h_calib = humedadAmbienteValida ? (h_raw + HUM_OFFSET) : 0.0f;
  const char* dht_estado = (tempAmbienteValida && humedadAmbienteValida) ? "OPTIMO" : "ERROR_DHT";

  // 2. BH1750 (con auto-reintento en caliente y filtro de mediana de 3 lecturas)
  float luxes = 0.0f;
  bool luzValida = false;
  const char* luz_estado = "ERROR_BH1750";
  if (!bh1750Iniciado) {
    Wire.beginTransmission(0x23);
    if (Wire.endTransmission() == 0) {
      bh1750Iniciado = sensorLuz.begin();
      if (bh1750Iniciado) {
        delay(130);
      }
    }
  }
  if (bh1750Iniciado) {
    luxes = leerLuxesMediana3();
    luzValida = isfinite(luxes) && luxes >= 0.0f;
    if (!luzValida) {
      bh1750Iniciado = false;
      luz_estado = "ERROR_BH1750";
      luxes = 0.0f;
    } else if (luxes < 2000.0f) luz_estado = "SOMBRA_EXCESIVA";
    else if (luxes <= 15000.0f) luz_estado = "ILUMINACION_ADECUADA";
    else luz_estado = "SOL_DIRECTO_EXTREMO";
  }

  // 3. DS18B20 (con re-escaneo 1-Wire en caliente si se reconecta en bornera sin reiniciar)
  if (sensorTempSuelo.getDeviceCount() == 0 && oneWire.reset() == 1) {
    sensorTempSuelo.begin();
  }
  bool ds18b20Detectado = sensorTempSuelo.getDeviceCount() > 0;
  float temp_raiz = 0.0f;
  bool tempRaizValida = false;
  const char* raiz_estado = "ERROR_DS18B20_DESCONECTADO";
  if (ds18b20Detectado) {
    sensorTempSuelo.requestTemperatures();
    float t_ds = sensorTempSuelo.getTempCByIndex(0);
    if (isfinite(t_ds) && t_ds != DEVICE_DISCONNECTED_C && fabsf(t_ds - DS_TEMP_AMBIGUA) >= TOLERANCIA_85 && t_ds >= DS_TEMP_MIN && t_ds <= DS_TEMP_MAX) {
      temp_raiz = t_ds;
      tempRaizValida = true;
      if (temp_raiz < 15.0f) raiz_estado = "ALERTA_FRIO_ACTIVAR_CALEFACCION";
      else if (temp_raiz <= 28.0f) raiz_estado = "TEMPERATURA_OPTIMA";
      else raiz_estado = "PELIGRO_SOBRECALENTADO";
    }
  }

  // 4. HC-SR04 (con bypass seguro: una falla de lectura NO bloquea la bomba)
  float dist_agua = 0.0f;
  int pct_agua = 0;
  const char* agua_estado = "ERROR_ULTRASONICO";
  bool distanciaValida = medirTanque(dist_agua, pct_agua, agua_estado);
  aplicarCandadoTanque();

  // Construcción manual del JSON
  String json = "{";
  json += "\"nodo_id\":\"invernadero_albahaca_01\",";
  json += "\"cultivo\":\"albahaca\",";
  json += "\"sensores\":{";

  json += "\"ambiente\":{";
  json += "\"tipo\":\"DHT22\",";
  json += "\"temperatura_c\":" + String(tempAmbienteValida ? t_calib : 0.0f, 2) + ",";
  json += "\"humedad_relativa_pct\":" + String(humedadAmbienteValida ? h_calib : 0.0f, 2) + ",";
  json += "\"estado\":\"" + String(dht_estado) + "\"},";

  json += "\"luz\":{";
  json += "\"tipo\":\"BH1750\",";
  json += "\"luxes\":" + String(luzValida ? luxes : 0.0f, 2) + ",";
  json += "\"estado\":\"" + String(luz_estado) + "\"},";

  json += "\"suelo_profundidad\":{";
  json += "\"tipo\":\"DS18B20\",";
  json += "\"temperatura_c\":" + String(tempRaizValida ? temp_raiz : 0.0f, 2) + ",";
  json += "\"estado\":\"" + String(raiz_estado) + "\"},";

  json += "\"tanque_agua\":{";
  json += "\"tipo\":\"HC-SR04\",";
  json += "\"distancia_cm\":" + String(distanciaValida ? dist_agua : 0.0f, 2) + ",";
  json += "\"nivel_llenado_pct\":" + String(distanciaValida ? pct_agua : 0) + ",";
  json += "\"estado\":\"" + String(agua_estado) + "\"},";

  // 5. Suelo Superficie
  json += "\"suelo_superficie\":[";
  float suma_humedad = 0.0f;
  int sensores_validos = 0;

  for (int i = 0; i < 3; i++) {
    int valor_crudo = analogRead(PINES_SUELO[i]);
    bool sueloValido = lecturaSueloValida(valor_crudo);
    int pct_suelo = 0;
    const char* suelo_estado = "ALERTA_DESCONECTADO";

    if (sueloValido) {
      if (!filtroInicializado[i]) {
        humedad_filtrada[i] = valor_crudo;
        filtroInicializado[i] = true;
      } else {
        humedad_filtrada[i] = ALFA * valor_crudo + (1.0f - ALFA) * humedad_filtrada[i];
      }
      pct_suelo = calcularHumedadSuelo(humedad_filtrada[i]);
      if (pct_suelo < 0) {
        sueloValido = false;
        pct_suelo = 0;
      } else if (pct_suelo < 35) { suelo_estado = "RIEGO_NECESARIO"; }
      else if (pct_suelo <= 75)  { suelo_estado = "OPTIMO"; }
      else { suelo_estado = "PELIGRO_INUNDACION"; }

      if (sueloValido) {
        suma_humedad += pct_suelo;
        sensores_validos++;
      }
    }

    json += "{";
    json += "\"id\":" + String(i + 1) + ",";
    json += "\"pin\":" + String(PINES_SUELO[i]) + ",";
    json += "\"humedad_pct\":" + String(sueloValido ? pct_suelo : 0) + ",";
    json += "\"estado\":\"" + String(suelo_estado) + "\"";
    json += "}" + String((i < 2) ? "," : "");
  }
  json += "]";
  json += "},";

  // Guardar el promedio de suelo para que el loop evalúe el riego sin esperar el próximo envío
  sensoresSueloValidos = sensores_validos;
  promedioHumedadSuelo = (sensores_validos > 0) ? (suma_humedad / sensores_validos) : 0.0f;

  // ==========================================
  // RIEGO AUTÓNOMO LOCAL (INMEDIATO SI OFFLINE, O TRAS WATCHDOG > 2 MIN SIN HEARTBEAT)
  // ==========================================
  bool servidorEnControl = controlRemotoVigente();
  evaluarRiegoAutonomo();

  Serial.print("[CONTROL] Modo=");
  Serial.print(servidorEnControl ? "REMOTO_MQTT" : "AUTONOMO_LOCAL");
  Serial.print(" | Tanque=");
  Serial.print(agua_estado);
  Serial.print(" (");
  Serial.print(distanciaValida ? pct_agua : 0);
  Serial.print("%) | Bomba=");
  Serial.print(bombaEncendida ? "ENCENDIDO" : "APAGADO");
  Serial.print(" (");
  Serial.print(motivoBomba);
  Serial.println(")");

  json += "\"actuadores\":{";
  json += "\"bomba_riego\":{";
  json += "\"tipo\":\"Mini_Bomba_Sumergible_5V\",";
  json += "\"pin\":" + String(PIN_RELEVADOR) + ",";
  json += "\"estado\":\"" + String(bombaEncendida ? "ENCENDIDO" : "APAGADO") + "\",";
  json += "\"motivo\":\"" + String(motivoBomba) + "\"";
  json += "}}}";

  return json;
}

// ==========================================
// SETUP
// ==========================================
void setup() {
  Serial.begin(115200);
  delay(1000);

  // Iniciar Relevador (Siempre HIGH/Apagado por seguridad al arrancar)
  pinMode(PIN_RELEVADOR, OUTPUT);
  bombaApagar("ARRANQUE_SEGURO");

  analogReadResolution(12);
  analogSetAttenuation(ADC_11db);

  float sumaInicial = 0.0f;
  int validosIniciales = 0;
  for (int i = 0; i < 3; i++) {
    int lectura = analogRead(PINES_SUELO[i]);
    if (lecturaSueloValida(lectura)) {
      humedad_filtrada[i] = lectura;
      filtroInicializado[i] = true;
      int pct = calcularHumedadSuelo(humedad_filtrada[i]);
      if (pct >= 0) {
        sumaInicial += pct;
        validosIniciales++;
      }
    }
  }
  sensoresSueloValidos = validosIniciales;
  promedioHumedadSuelo = (validosIniciales > 0) ? (sumaInicial / validosIniciales) : 0.0f;

  dht.begin();
  Wire.begin(SDA_PIN, SCL_PIN);
  Wire.setTimeOut(250);
  Wire.beginTransmission(0x23);
  if (Wire.endTransmission() == 0) {
    bh1750Iniciado = sensorLuz.begin();
  }

  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);
  digitalWrite(TRIG_PIN, LOW);

  sensorTempSuelo.begin();

  // Evaluación de riego inmediata al arrancar, antes de intentar la red (no depende de Wi-Fi/MQTT)
  {
    float distArranque = 0.0f;
    int pctArranque = 0;
    const char* estadoArranque = "ERROR_ULTRASONICO";
    medirTanque(distArranque, pctArranque, estadoArranque);
  }
  evaluarRiegoAutonomo();

  conectarWiFi();
  ultimoIntentoRedMs = millis();

  espClient.setInsecure();
  espClient.setHandshakeTimeout(3);
  espClient.setTimeout(3);
  client.setServer(MQTT_BROKER, MQTT_PORT);
  client.setBufferSize(1536);
  client.setCallback(callbackMQTT);

  if (WiFi.status() == WL_CONNECTED) {
    reconectarMQTT();
  }
  ultimoIntentoRedMs = millis();

  Serial.println("SISTEMA INVERNADERO AGRONÓMICO ROBUSTO INICIALIZADO (CON RIEGO)");
}

// ==========================================
// LOOP
// ==========================================
void loop() {
  verificarTemporizadorBomba();
  leerComandosSerial();
  evaluarRiegoAutonomo();  // Riego autónomo inmediato si se pierde Wi-Fi/MQTT
  unsigned long ahoraRed = millis();
  bool puenteUsbVigente = enlaceUsbActivo && (ahoraRed - ultimoMensajeUsbMs) < WATCHDOG_SERVIDOR_MS;
  if (puenteUsbVigente) {
    if (client.connected()) {
      client.disconnect();
    }
  } else {
    if (WiFi.status() != WL_CONNECTED) {
      if (ahoraRed - ultimoIntentoRedMs >= INTERVALO_REINTENTO_RED_MS) {
        ultimoIntentoRedMs = ahoraRed;
        conectarWiFi();
      }
    } else if (!client.connected()) {
      if (ahoraRed - ultimoIntentoRedMs >= INTERVALO_REINTENTO_RED_MS) {
        ultimoIntentoRedMs = ahoraRed;
        reconectarMQTT();
      }
    }
    if (client.connected()) { client.loop(); }
  }

  unsigned long ahora = millis();
  if (ahora - ultimoEnvio >= INTERVALO_ENVIO) {
    ultimoEnvio = ahora;

    String payloadPayload = construirJSON();
    Serial.println("\n--- NUEVA LECTURA AGRONÓMICA (Y ESTADO DE RIEGO) GENERADA ---");
    Serial.print("[USB_TELEMETRIA]");
    Serial.println(payloadPayload);

    if (client.connected()) {
      if (client.publish(TOPIC_TELEMETRIA, payloadPayload.c_str())) {
        Serial.println("-> Transmisión directa a EMQX exitosa.");
        vaciarBuferOffline();
      } else {
        Serial.println("-> Error al transmitir a EMQX. Guardando lectura offline...");
        guardarEnBufer(payloadPayload);
      }
    } else {
      Serial.println("-> Sin conexión a red. Guardando lectura offline...");
      guardarEnBufer(payloadPayload);
    }
  }
}
