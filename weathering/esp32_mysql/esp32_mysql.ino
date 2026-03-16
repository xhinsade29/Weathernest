/*
 * ============================================================
 *  WeatherNest · ESP32 + DHT11 → MySQL via PHP API
 *  UPDATED VERSION - Better DHT11 handling
 * ============================================================
 *  WIRING:
 *    DHT11 VCC  (pin 1) → ESP32 3.3V
 *    DHT11 DATA (pin 2) → ESP32 GPIO4 (D4)
 *    DHT11 GND  (pin 3) → ESP32 GND
 *
 *    Optional: 10kΩ resistor between VCC and DATA pin
 * ============================================================
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>
#include <ArduinoJson.h>

// ── WiFi Credentials ─────────────────────────────────────────
const char* WIFI_SSID     = "Chichi";       // <-- your WiFi name
const char* WIFI_PASSWORD = "12345678";     // <-- your WiFi password

// ── Server URL ───────────────────────────────────────────────
const char* SERVER_URL = "http://10.137.34.184/weathering/api.php";
const char* API_KEY    = "my_secret_key_123";

// ── DHT11 Config ─────────────────────────────────────────────
#define DHTPIN  4           // GPIO4 = D4
#define DHTTYPE DHT11

// ── Timing ───────────────────────────────────────────────────
#define POST_INTERVAL_MS  10000   // send every 10 seconds
#define DHT_READ_DELAY    2500    // wait between DHT reads

// ── Objects ──────────────────────────────────────────────────
DHT dht(DHTPIN, DHTTYPE);

uint32_t lastPostMs  = 0;
uint32_t bootTime    = 0;
uint32_t postCount   = 0;
uint32_t failCount   = 0;

// ── Dew Point Formula ────────────────────────────────────────
float calcDewPoint(float t, float h) {
  float a = 17.27f, b = 237.7f;
  float alpha = ((a * t) / (b + t)) + log(h / 100.0f);
  return (b * alpha) / (a - alpha);
}

// ── Read DHT with Retry ──────────────────────────────────────
bool readDHT(float &temp, float &hum) {
  // Try up to 5 times
  for (int attempt = 1; attempt <= 5; attempt++) {
    hum  = dht.readHumidity();
    temp = dht.readTemperature();

    if (!isnan(hum) && !isnan(temp)) {
      // Sanity check ranges
      if (temp >= -10 && temp <= 60 && hum >= 0 && hum <= 100) {
        Serial.printf("[DHT] Read OK on attempt %d\n", attempt);
        return true;
      }
    }

    Serial.printf("[DHT] Attempt %d failed — retrying...\n", attempt);
    delay(DHT_READ_DELAY);
  }

  Serial.println("[DHT] ❌ All 5 attempts failed!");
  Serial.println("[DHT]    → Check wiring: VCC=3.3V, GND=GND, DATA=GPIO4");
  Serial.println("[DHT]    → Check pull-up: 10kΩ between VCC and DATA");
  return false;
}

// ── WiFi Connect ─────────────────────────────────────────────
void connectWiFi() {
  Serial.print("[WiFi] Connecting to: ");
  Serial.println(WIFI_SSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int tries = 0;
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
    if (++tries > 40) {
      Serial.println("\n[WiFi] ❌ Failed to connect! Restarting...");
      delay(1000);
      ESP.restart();
    }
  }

  Serial.println();
  Serial.println("[WiFi] ✅ Connected!");
  Serial.print("[WiFi] IP Address : "); Serial.println(WiFi.localIP());
  Serial.print("[WiFi] Signal     : "); Serial.print(WiFi.RSSI()); Serial.println(" dBm");
  Serial.print("[WiFi] Gateway    : "); Serial.println(WiFi.gatewayIP());
}

// ── POST to MySQL via PHP ─────────────────────────────────────
bool postReading(float temp, float hum, float heatIndex, float dewPoint) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[HTTP] ❌ Not connected to WiFi!");
    return false;
  }

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");
  http.setTimeout(10000); // 10 second timeout

  // Build JSON
  StaticJsonDocument<256> doc;
  doc["api_key"]    = API_KEY;
  doc["temp"]       = serialized(String(temp,      1));
  doc["humidity"]   = serialized(String(hum,       1));
  doc["heat_index"] = serialized(String(heatIndex, 1));
  doc["dew_point"]  = serialized(String(dewPoint,  1));
  doc["rssi"]       = WiFi.RSSI();
  doc["uptime_s"]   = (millis() - bootTime) / 1000;

  String body;
  serializeJson(doc, body);

  Serial.println("[HTTP] Sending → " + body);

  int httpCode = http.POST(body);

  if (httpCode == 200) {
    String response = http.getString();
    Serial.println("[HTTP] ✅ 200 OK → " + response);
    http.end();
    return true;
  } else if (httpCode > 0) {
    String response = http.getString();
    Serial.printf("[HTTP] ❌ Error %d → %s\n", httpCode, response.c_str());
  } else {
    Serial.printf("[HTTP] ❌ Connection failed: %s\n", http.errorToString(httpCode).c_str());
    Serial.println("[HTTP]    → Check SERVER_URL");
    Serial.println("[HTTP]    → Check XAMPP is running");
    Serial.println("[HTTP]    → Check PC IP address");
  }

  http.end();
  return false;
}

// ── SETUP ────────────────────────────────────────────────────
void setup() {
  Serial.begin(115200);
  delay(1000);

  Serial.println("\n╔══════════════════════════════════╗");
  Serial.println("║  WeatherNest · ESP32 → MySQL     ║");
  Serial.println("║  DHT11 on GPIO4 · Auto-retry     ║");
  Serial.println("╚══════════════════════════════════╝\n");

  // Enable internal pull-up on DHT pin
  pinMode(DHTPIN, INPUT_PULLUP);
  delay(100);

  // Start DHT
  dht.begin();
  Serial.println("[DHT] Sensor initialized on GPIO" + String(DHTPIN));
  Serial.println("[DHT] Internal pull-up enabled");

  // Connect WiFi
  connectWiFi();

  bootTime = millis();

  // Long warm-up for DHT11
  Serial.println("\n[DHT] Warming up sensor — please wait 5 seconds...");
  for (int i = 5; i >= 1; i--) {
    Serial.printf("      %d...\n", i);
    delay(1000);
  }
  Serial.println("[DHT] Ready!\n");

  // Trigger first read immediately
  lastPostMs = millis() - POST_INTERVAL_MS;
}

// ── LOOP ─────────────────────────────────────────────────────
void loop() {

  // WiFi watchdog
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[WiFi] ⚠ Lost connection — reconnecting...");
    connectWiFi();
  }

  uint32_t now = millis();

  if (now - lastPostMs >= POST_INTERVAL_MS) {
    lastPostMs = now;

    Serial.println("\n──────────────────────────────────");
    Serial.printf("[SYS] Uptime: %lu seconds | Posts: %lu | Fails: %lu\n",
                  (now - bootTime) / 1000, postCount, failCount);

    // Read sensor with retry
    float temp, hum;
    if (!readDHT(temp, hum)) {
      failCount++;
      Serial.println("[SYS] Skipping this reading due to sensor error.");
      return;
    }

    float heatIndex = dht.computeHeatIndex(temp, hum, false);
    float dewPoint  = calcDewPoint(temp, hum);

    // Print to Serial
    Serial.println("┌─────────────────────────────────");
    Serial.printf( "│ 🌡 Temperature : %.1f °C\n", temp);
    Serial.printf( "│ 💧 Humidity    : %.1f %%\n", hum);
    Serial.printf( "│ 🔥 Heat Index  : %.1f °C\n", heatIndex);
    Serial.printf( "│ 🌫 Dew Point   : %.1f °C\n", dewPoint);
    Serial.println("└─────────────────────────────────");

    // Send to MySQL
    bool ok = postReading(temp, hum, heatIndex, dewPoint);

    if (ok) {
      postCount++;
      Serial.printf("[DB] ✅ Saved to MySQL! Total: %lu\n", postCount);
    } else {
      failCount++;
      Serial.printf("[DB] ❌ Failed to save. Total fails: %lu\n", failCount);
    }
  }

  delay(100);
}
