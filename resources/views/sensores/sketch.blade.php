/*
  MAKIYAKU - Sensor ESP32 "{!! $d->nombre !!}"
  Generado el {{ now()->format('Y-m-d H:i') }}

  Envia cada {{ $d->intervalo_seg }} s: humedad del suelo, temperatura y humedad del aire,
  luz y lluvia. Makiyaku responde si hay que regar y este codigo enciende el rele de la bomba.

  CONEXIONES (cambialas abajo si usas otros pines):
    Sensor de humedad de suelo capacitivo v1.2 -> GPIO34 (AOUT), 3V3, GND
    DHT22 (temperatura y humedad del aire)      -> GPIO4 (DATA), 3V3, GND  (resistencia 10k a 3V3)
    LDR / modulo de luz (salida analogica)       -> GPIO35
    Sensor de lluvia (salida analogica AO)       -> GPIO32
    Modulo rele de la bomba (IN)                 -> GPIO26

  LIBRERIAS (Arduino IDE -> Administrar bibliotecas):
    - "DHT sensor library" de Adafruit (y "Adafruit Unified Sensor")
    - "ArduinoJson" de Benoit Blanchon (version 7)

  IMPORTANTE:
    - El ESP32 no puede usar "localhost". Corre Laravel con:  php artisan serve --host=0.0.0.0 --port=8000
      y pon abajo la IP local de tu PC (ver con "ipconfig"), por ejemplo http://192.168.1.50:8000/api/esp32
    - Calibra SECO_RAW (sensor al aire) y MOJADO_RAW (sensor en un vaso de agua) mirando el Monitor Serie.
*/

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <DHT.h>

// ======== CONFIGURA AQUI ========
const char* WIFI_SSID     = "TU_WIFI";
const char* WIFI_PASSWORD = "TU_CLAVE_WIFI";
const char* API_URL       = "{!! rtrim($urlApi, '/') !!}";
const char* DEVICE_TOKEN  = "{!! $d->token !!}";
const char* FIRMWARE      = "makiyaku-1.0";

#define PIN_SUELO   34
#define PIN_DHT     4
#define PIN_LUZ     35
#define PIN_LLUVIA  32
#define PIN_RELE    26
#define RELE_ACTIVO LOW      // la mayoria de modulos rele se activan con LOW
#define DHTTYPE     DHT22

int SECO_RAW   = 3200;       // lectura con el sensor al aire
int MOJADO_RAW = 1300;       // lectura con el sensor en agua
unsigned long intervaloMs = {{ $d->intervalo_seg }}000UL;
// =================================

DHT dht(PIN_DHT, DHTTYPE);
bool bomba = false;
unsigned long ultimoEnvio = 0;

float leerPromedio(int pin) {
  long suma = 0;
  for (int i = 0; i < 10; i++) { suma += analogRead(pin); delay(10); }
  return suma / 10.0;
}

float humedadSuelo() {
  float raw = leerPromedio(PIN_SUELO);
  float pct = (SECO_RAW - raw) * 100.0 / (SECO_RAW - MOJADO_RAW);
  Serial.printf("Suelo raw=%.0f -> %.1f%%\n", raw, pct);
  return constrain(pct, 0, 100);
}

void ponerBomba(bool on) {
  bomba = on;
  digitalWrite(PIN_RELE, on ? RELE_ACTIVO : !RELE_ACTIVO);
}

void conectarWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.printf("Conectando a %s", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  for (int i = 0; i < 40 && WiFi.status() != WL_CONNECTED; i++) { delay(500); Serial.print("."); }
  Serial.println(WiFi.status() == WL_CONNECTED ? "\nWiFi OK, IP: " + WiFi.localIP().toString() : "\nSin WiFi, reintento luego");
}

void enviarLectura() {
  JsonDocument doc;
  doc["humedad_suelo"] = humedadSuelo();
  float t = dht.readTemperature(), h = dht.readHumidity();
  if (!isnan(t)) doc["temperatura"] = t;
  if (!isnan(h)) doc["humedad_aire"] = h;
  doc["luz"]    = leerPromedio(PIN_LUZ) * 100.0 / 4095.0;
  doc["lluvia"] = 100.0 - leerPromedio(PIN_LLUVIA) * 100.0 / 4095.0;
  doc["rssi"]   = WiFi.RSSI();
  doc["bomba"]  = bomba;
  doc["firmware"] = FIRMWARE;

  String cuerpo; serializeJson(doc, cuerpo);
  Serial.println("Enviando: " + cuerpo);

  HTTPClient http;
  http.begin(String(API_URL) + "/lecturas");
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-Device-Token", DEVICE_TOKEN);
  http.setTimeout(10000);
  int code = http.POST(cuerpo);
  String resp = http.getString();
  http.end();
  Serial.printf("HTTP %d: %s\n", code, resp.c_str());

  if (code == 201) {
    JsonDocument r;
    if (!deserializeJson(r, resp)) {
      bool regar = r["regar"] | false;
      ponerBomba(regar);
      Serial.printf("Makiyaku dice: %s (%s)\n", regar ? "REGAR" : "no regar", (const char*) (r["motivo"] | ""));
      int seg = r["intervalo_seg"] | 0;
      if (seg >= 10) intervaloMs = seg * 1000UL;
    }
  } else if (code == 401) {
    Serial.println("Token invalido: copialo de nuevo desde Makiyaku -> Sensores.");
  } else {
    ponerBomba(false);   // por seguridad, sin servidor no se riega
  }
}

void setup() {
  Serial.begin(115200);
  pinMode(PIN_RELE, OUTPUT);
  ponerBomba(false);
  analogReadResolution(12);
  dht.begin();
  conectarWifi();
}

void loop() {
  if (millis() - ultimoEnvio >= intervaloMs || ultimoEnvio == 0) {
    ultimoEnvio = millis();
    conectarWifi();
    if (WiFi.status() == WL_CONNECTED) enviarLectura();
  }
  delay(200);
}
