#include <Arduino.h>
#include <Wire.h>
#include <WiFi.h>
#include <PubSubClient.h>
#include <esp_system.h>
#include <time.h>
#include "config.h"

constexpr uint8_t ECHO_PINS[] = {32, 33, 16, 17, 18, 19, 35, 36, 4, 34, 39};
constexpr uint8_t SERVO_PINS[] = {25, 23};
constexpr uint8_t DATA_PIN = 13, CLOCK_PIN = 14, LATCH_PIN = 27, OE_PIN = 26;
constexpr uint8_t MCP = 0x20, OLATB = 0x15;
constexpr uint8_t SENSOR_COUNT = PARKING_BOARD_A ? 11 : 9;
static_assert(PARKING_BOARD_A == 0 || PARKING_BOARD_A == 1, "Select board A or B");
static_assert(ROUTE_BLOCK_CM < ROUTE_CLEAR_CM, "Route thresholds must have hysteresis");

struct Status {
  int8_t value = -1;
  int8_t candidate = -1;
  uint8_t samples = 0;
  uint32_t lastReport = 0;
};

struct Observation {
  uint8_t index;
  bool route;
  bool active;
  time_t observed;
  uint32_t receivedMs;
  uint8_t uuid[16];
};

QueueHandle_t outbox;
Status slots[8], routes[9];

portMUX_TYPE captureLock = portMUX_INITIALIZER_UNLOCKED;
volatile int activeEcho = -1;
volatile uint32_t riseAt = 0, widthUs = 0;
volatile bool rose = false, complete = false;

int measuring = -1;
uint32_t triggerAt = 0, nextTrigger = 0;
uint8_t routeCursor = 0, scheduleStep = 0;

bool expanderReady = false;
uint8_t ledIndex = 0, ledFrame = 0, lastAddress = 0;
uint32_t nextLed = 0, nextLdr = 0, nextI2cInit = 0, servoUntil[2] = {};
bool servoAttached[2] = {};

bool due(uint32_t now, uint32_t when) {
  return static_cast<int32_t>(now - when) >= 0;
}

void IRAM_ATTR echoChanged(void* argument) {
  const int pin = static_cast<int>(reinterpret_cast<intptr_t>(argument));
  const bool high = digitalRead(pin);
  const uint32_t at = micros();
  portENTER_CRITICAL_ISR(&captureLock);
  if (activeEcho == pin && !complete) {
    if (high && !rose) {
      riseAt = at;
      rose = true;
    } else if (!high && rose) {
      widthUs = at - riseAt;
      complete = true;
    }
  }
  portEXIT_CRITICAL_ISR(&captureLock);
}

void writeTriggers(uint16_t bits) {
  digitalWrite(LATCH_PIN, LOW);
  shiftOut(DATA_PIN, CLOCK_PIN, MSBFIRST, bits >> 8);
  shiftOut(DATA_PIN, CLOCK_PIN, MSBFIRST, bits & 0xFF);
  digitalWrite(LATCH_PIN, HIGH);
}

bool mcpWrite(uint8_t reg, uint8_t value) {
  Wire.beginTransmission(MCP);
  Wire.write(reg);
  Wire.write(value);
  return Wire.endTransmission() == 0;
}

bool readSlots(uint8_t& raw) {
  Wire.beginTransmission(MCP);
  Wire.write(0x12);
  if (Wire.endTransmission(false) != 0 || Wire.requestFrom(MCP, uint8_t(2)) != 2)
    return false;
  const uint8_t a = Wire.read(), b = Wire.read();
  raw = (a & 0x7F) | ((b & 0x10) << 3);
  return true;
}

void report(Status& state, uint8_t index, bool route, uint32_t now) {
  if (!outbox || state.value < 0 || !due(now, state.lastReport + 5000)) return;
  Observation item{};
  item.observed = time(nullptr);
  if (item.observed < 1704067200) return; // NTP belum tersedia
  item.index = index;
  item.route = route;
  item.active = state.value;
  item.receivedMs = now;
  esp_fill_random(item.uuid, sizeof(item.uuid));
  item.uuid[6] = (item.uuid[6] & 0x0F) | 0x40;
  item.uuid[8] = (item.uuid[8] & 0x3F) | 0x80;
  if (xQueueSend(outbox, &item, 0) == pdTRUE) state.lastReport = now;
}

void sample(Status& state, bool active, uint8_t required, uint32_t now) {
  if (state.candidate != active) {
    state.candidate = active;
    state.samples = 0;
  }
  if (state.samples < required) ++state.samples;
  if (state.samples == required && state.value != active) {
    state.value = active;
    state.lastReport = now - 5000;
  }
}

void serviceSlots(uint32_t now) {
  if (!expanderReady) {
    if (!due(now, nextI2cInit)) return;
    nextI2cInit = now + 500;
    expanderReady = mcpWrite(0x14, 0) && mcpWrite(OLATB, 0)
        && mcpWrite(0x00, 0x7F) && mcpWrite(0x01, 0x70)
        && mcpWrite(0x0D, 0x60);
    if (!expanderReady) return;
    ledIndex = lastAddress = ledFrame = 0;
    nextLed = micros();
  }
  if (due(now, nextLdr)) {
    nextLdr = now + 20;
    uint8_t raw;
    if (!readSlots(raw)) {
      expanderReady = false;
    } else {
      const uint8_t occupied = raw ^ LDR_ACTIVE_LOW;
      for (uint8_t i = 0; i < 8; ++i) {
        sample(slots[i], (occupied >> i) & 1, 3, now);
        report(slots[i], i, false, now);
      }
    }
  }
  const uint32_t ledNow = micros();
  if (expanderReady && due(ledNow, nextLed)) {
    nextLed = ledNow + 1000;
    if (ledIndex == 0) {
      ledFrame = 0;
      for (uint8_t i = 0; i < 8; ++i)
        if (slots[i].value == 1) ledFrame |= (1U << i);
    }
    expanderReady = mcpWrite(OLATB, lastAddress) && mcpWrite(OLATB, ledIndex)
        && (!(ledFrame & (1U << ledIndex)) || mcpWrite(OLATB, ledIndex | 8));
    lastAddress = ledIndex;
    ledIndex = (ledIndex + 1) & 7;
  }
  if (!expanderReady) {
    mcpWrite(OLATB, 0);
    for (auto& slot : slots) slot = Status{};
  }
}

void serviceUltrasonic(uint32_t now) {
  if (measuring >= 0) {
    bool finished;
    uint32_t duration;
    const bool timedOut = micros() - triggerAt >= 30000;
    portENTER_CRITICAL(&captureLock);
    finished = complete;
    duration = widthUs;
    if (finished || timedOut) activeEcho = -1;
    portEXIT_CRITICAL(&captureLock);
    if (!finished && !timedOut) return;

    const uint8_t index = measuring;
    measuring = -1;
    const bool valid = finished && duration >= 116 && duration <= 23200;
    if (index < 9) {
      Status& route = routes[index];
      if (!valid) {
        route = Status{};
      } else {
        if (duration <= uint32_t(ROUTE_BLOCK_CM) * 58) sample(route, true, 2, now);
        else if (duration >= uint32_t(ROUTE_CLEAR_CM) * 58) sample(route, false, 2, now);
        else {
          route.candidate = -1;
          route.samples = 0;
        }
        if (PUBLISH_ROUTE_STATUS) report(route, index, true, now);
      }
    } else if (valid) {
      Serial.printf("US%02u %.1f cm\n", index == 9 ? 1 : 11, duration / 58.0);
    }
  }
  if (!due(now, nextTrigger)) return;
  nextTrigger = now + 60;
  if (PARKING_BOARD_A && scheduleStep < 2) {
    measuring = 9 + scheduleStep++;
  } else {
    measuring = routeCursor;
    routeCursor = (routeCursor + 1) % 9;
    scheduleStep = 0;
  }
  if (digitalRead(ECHO_PINS[measuring])) {
    if (measuring < 9) routes[measuring] = Status{};
    measuring = -1;
    return;
  }
  portENTER_CRITICAL(&captureLock);
  rose = complete = false;
  activeEcho = ECHO_PINS[measuring];
  portEXIT_CRITICAL(&captureLock);
  triggerAt = micros();
  writeTriggers(1U << measuring);
  delayMicroseconds(12);
  writeTriggers(0);
}

void serviceServoBench(uint32_t now) {
  if (!PARKING_BOARD_A || !ENABLE_SERVO_BENCH) return;
  for (uint8_t i = 0; i < 2; ++i) {
    if (servoAttached[i] && due(now, servoUntil[i])) {
      ledcWrite(SERVO_PINS[i], 0);
      ledcDetach(SERVO_PINS[i]);
      servoAttached[i] = false;
    }
  }
  if (!Serial.available()) return;
  const int key = Serial.read();
  if (key < '1' || key > '4') return;
  const uint8_t i = (key - '1') / 2;
  const uint16_t pulse = (key - '1') % 2 ? SERVO_OPEN_US[i] : SERVO_CLOSED_US[i];
  if (pulse < 1000 || pulse > 2000) return;
  if (!servoAttached[i]) servoAttached[i] = ledcAttach(SERVO_PINS[i], 50, 14);
  if (servoAttached[i]) {
    ledcWrite(SERVO_PINS[i], uint32_t(pulse) * 16384 / 20000);
    servoUntil[i] = now + 1000;
  }
}

void networkTask(void*) {
  WiFiClient connection;
  PubSubClient mqtt(connection);
  mqtt.setServer(MQTT_HOST, MQTT_PORT);
  mqtt.setSocketTimeout(2);
  if (!mqtt.setBufferSize(768)) {
    vTaskDelete(nullptr);
    return;
  }

  char clientId[32];
  snprintf(clientId, sizeof(clientId), "parking-%c-%012llx",
           PARKING_BOARD_A ? 'a' : 'b', static_cast<unsigned long long>(ESP.getEfuseMac()));
  uint32_t nextRetry = 0;
  Observation item{};
  bool hasPending = false;

  for (;;) {
    const uint32_t now = millis();
    if (WiFi.status() == WL_CONNECTED) {
      if (!mqtt.connected() && due(now, nextRetry)) {
        nextRetry = now + 5000;
        if (MQTT_USER[0]) mqtt.connect(clientId, MQTT_USER, MQTT_PASSWORD);
        else mqtt.connect(clientId);
      }
      if (mqtt.connected()) {
        mqtt.loop();
        if (!hasPending) hasPending = xQueueReceive(outbox, &item, 0) == pdTRUE;
        if (hasPending && millis() - item.receivedMs > 15000) hasPending = false;
        if (hasPending) {
          char sensor[24], topic[128], utc[24], uuid[37], payload[420];
          snprintf(sensor, sizeof(sensor), "%s-L%u-%c%02u",
                   item.route ? "OBS" : "LDR", PARKING_BOARD_A ? 1 : 2,
                   item.route ? 'J' : 'S', item.index + 1);
          snprintf(topic, sizeof(topic), "smart-parking/%s/sensors/%s/telemetry",
                   MQTT_SITE, sensor);
          struct tm timeParts;
          gmtime_r(&item.observed, &timeParts);
          strftime(utc, sizeof(utc), "%Y-%m-%dT%H:%M:%SZ", &timeParts);
          const uint8_t* id = item.uuid;
          snprintf(uuid, sizeof(uuid),
                   "%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x",
                   id[0], id[1], id[2], id[3], id[4], id[5], id[6], id[7],
                   id[8], id[9], id[10], id[11], id[12], id[13], id[14], id[15]);
          const char* status = item.route ? (item.active ? "BLOCKED" : "CLEAR")
                                          : (item.active ? "OCCUPIED" : "AVAILABLE");
          char edges[96] = "";
          if (item.route && item.active && ROUTE_EDGES[item.index][0]) {
            snprintf(edges, sizeof(edges), ",\"blocked_edge_codes\":[\"%s\"]",
                     ROUTE_EDGES[item.index]);
          }
          snprintf(payload, sizeof(payload),
                   "{\"event_id\":\"%s\",\"sensor_code\":\"%s\",\"status\":\"%s\","
                   "\"observed_at\":\"%s\"%s}", uuid, sensor, status, utc, edges);
          if (mqtt.publish(topic, payload, false)) hasPending = false;
        }
      }
    }
    vTaskDelay(pdMS_TO_TICKS(10));
  }
}

void setup() {
  Serial.begin(115200);
  Serial.printf("Smart Parking ESP32 %c\n", PARKING_BOARD_A ? 'A' : 'B');
  pinMode(DATA_PIN, OUTPUT);
  pinMode(CLOCK_PIN, OUTPUT);
  pinMode(LATCH_PIN, OUTPUT);
  writeTriggers(0);
  pinMode(OE_PIN, OUTPUT);
  digitalWrite(OE_PIN, LOW);

  for (uint8_t i = 0; i < SENSOR_COUNT; ++i) {
    const uint8_t pin = ECHO_PINS[i];
    pinMode(pin, INPUT);
    attachInterruptArg(pin, echoChanged, reinterpret_cast<void*>(intptr_t(pin)), CHANGE);
  }
  Wire.begin(21, 22, 400000);
  Wire.setTimeOut(3);

  if (WIFI_SSID[0] && MQTT_HOST[0]) {
    outbox = xQueueCreate(32, sizeof(Observation));
    if (outbox) {
      WiFi.mode(WIFI_STA);
      WiFi.setSleep(false);
      WiFi.setAutoReconnect(true);
      WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
      configTime(0, 0, NTP_HOST);
      if (xTaskCreatePinnedToCore(networkTask, "parking-mqtt", 6144, nullptr, 1,
                                  nullptr, 0) != pdPASS) {
        vQueueDelete(outbox);
        outbox = nullptr;
      }
    }
    if (!outbox) Serial.println("MQTT task unavailable");
  } else {
    Serial.println("Local mode: WIFI_SSID or MQTT_HOST is empty");
  }
  nextTrigger = nextLdr = nextI2cInit = millis();
}

void loop() {
  const uint32_t now = millis();
  serviceUltrasonic(now);
  serviceSlots(now);
  serviceServoBench(now);
  delay(1);
}
