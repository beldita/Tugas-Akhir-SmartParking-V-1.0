<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

class ConsumeMqttTelemetry extends Command
{
    protected $signature = 'smart-parking:consume-mqtt';

    protected $description = 'Consume Smart Parking telemetry from EMQX.';

    public function handle(): int
    {
        $client = new MqttClient(env('MQTT_HOST', 'emqx'), (int) env('MQTT_PORT', 1883), 'laravel-'.gethostname());
        $client->connect(new ConnectionSettings, true);
        $client->subscribe('smart-parking/+/sensors/+/telemetry', function ($topic, $message) {
            $payload = json_decode($message, true);
            if (is_array($payload)) {
                Http::post(rtrim(env('APP_URL', 'http://nginx'), '/').'/api/telemetry/sensors', $payload);
            }
        }, 0);
        $client->loop(true);

        return self::SUCCESS;
    }
}
