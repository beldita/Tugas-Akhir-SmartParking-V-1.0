<?php

namespace App\Services;

use App\Http\Controllers\OperatorMqttController;
use Throwable;

/**
 * Lightweight zero-dependency MQTT 3.1.1 publisher (QoS 0, optional retain)
 * using PHP stream sockets. Reads broker host/port dynamically from /operator/mqtt.
 */
class MqttPublisher
{
    public static function publish(string $topic, string $payload, bool $retain = true, int $timeoutSeconds = 3): array
    {
        $cfg = OperatorMqttController::currentSettings();
        $host = trim((string) ($cfg['mqtt_host'] ?? 'emqx'));
        $port = (int) ($cfg['mqtt_port'] ?? 1883);
        $username = env('PARKING_MQTT_USERNAME');
        $password = env('PARKING_MQTT_PASSWORD');

        $socket = null;
        try {
            $errno = 0;
            $errstr = '';
            $socket = @fsockopen($host, $port, $errno, $errstr, $timeoutSeconds);
            if (!$socket) {
                return [
                    'sent' => false,
                    'ok' => false,
                    'broker' => "{$host}:{$port}",
                    'topic' => $topic,
                    'error' => "Koneksi MQTT gagal ({$errno}): {$errstr}",
                ];
            }
            stream_set_timeout($socket, $timeoutSeconds);

            // 1. CONNECT packet (MQTT 3.1.1)
            $clientId = 'smartparking-web-' . substr(bin2hex(random_bytes(4)), 0, 8);
            $varHeader = self::encodeString('MQTT') . "\x04"; // Protocol level 4 (3.1.1)
            $connectFlags = 0x02; // Clean session
            $connectPayload = self::encodeString($clientId);

            if ($username !== null && $username !== '') {
                $connectFlags |= 0x80;
                $connectPayload .= self::encodeString((string) $username);
                if ($password !== null && $password !== '') {
                    $connectFlags |= 0x40;
                    $connectPayload .= self::encodeString((string) $password);
                }
            }

            $varHeader .= chr($connectFlags) . pack('n', 30); // Keep-alive 30s
            $connectBody = $varHeader . $connectPayload;
            fwrite($socket, "\x10" . self::encodeRemainingLength(strlen($connectBody)) . $connectBody);

            $connack = fread($socket, 4);
            if ($connack === false || strlen($connack) < 4 || ord($connack[0]) !== 0x20 || ord($connack[3]) !== 0x00) {
                $rc = (is_string($connack) && strlen($connack) >= 4) ? ord($connack[3]) : -1;
                return [
                    'sent' => false,
                    'ok' => false,
                    'broker' => "{$host}:{$port}",
                    'topic' => $topic,
                    'error' => "Broker menolak CONNECT (CONNACK rc={$rc})",
                ];
            }

            // 2. PUBLISH packet (QoS 0, optional retain)
            $pubFlags = 0x30 | ($retain ? 0x01 : 0x00);
            $pubBody = self::encodeString($topic) . $payload;
            fwrite($socket, chr($pubFlags) . self::encodeRemainingLength(strlen($pubBody)) . $pubBody);

            // 3. DISCONNECT cleanly
            fwrite($socket, "\xE0\x00");
            fflush($socket);

            return [
                'sent' => true,
                'ok' => true,
                'broker' => "{$host}:{$port}",
                'topic' => $topic,
                'retain' => $retain,
            ];
        } catch (Throwable $e) {
            return [
                'sent' => false,
                'ok' => false,
                'broker' => "{$host}:{$port}",
                'topic' => $topic,
                'error' => $e->getMessage(),
            ];
        } finally {
            if (is_resource($socket)) {
                @fclose($socket);
            }
        }
    }

    private static function encodeString(string $str): string
    {
        return pack('n', strlen($str)) . $str;
    }

    private static function encodeRemainingLength(int $len): string
    {
        $encoded = '';
        do {
            $digit = $len % 128;
            $len = intdiv($len, 128);
            if ($len > 0) {
                $digit |= 0x80;
            }
            $encoded .= chr($digit);
        } while ($len > 0);

        return $encoded;
    }
}
