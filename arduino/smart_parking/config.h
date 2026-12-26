#pragma once

// A menangani lantai 1 dan kedua palang. Set 0 untuk papan B.
#ifndef PARKING_BOARD_A
#define PARKING_BOARD_A 1
#endif

constexpr char WIFI_SSID[] = "";
constexpr char WIFI_PASSWORD[] = "";
constexpr char MQTT_HOST[] = "";
constexpr uint16_t MQTT_PORT = 1883;
constexpr char MQTT_USER[] = "";
constexpr char MQTT_PASSWORD[] = "";
constexpr char MQTT_SITE[] = "demo";
constexpr char NTP_HOST[] = "pool.ntp.org";

// Bit 0 = slot A. Set bit ke 1 jika DO LOW berarti terisi.
constexpr uint8_t LDR_ACTIVE_LOW = 0xFF;

// Aktifkan setelah kalibrasi jarak dan pemetaan edge selesai.
constexpr bool PUBLISH_ROUTE_STATUS = false;
constexpr uint16_t ROUTE_BLOCK_CM = 15;
constexpr uint16_t ROUTE_CLEAR_CM = 20;
constexpr const char* ROUTE_EDGES[9] = {"", "", "", "", "", "", "", "", ""};

// Aktifkan hanya untuk uji maket yang diawasi. Ukur batas servo terlebih dahulu.
constexpr bool ENABLE_SERVO_BENCH = false;
constexpr uint16_t SERVO_CLOSED_US[2] = {1500, 1500};
constexpr uint16_t SERVO_OPEN_US[2] = {1500, 1500};
