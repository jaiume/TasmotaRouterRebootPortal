<?php
require_once 'config.php';
require 'vendor/autoload.php';

use Bluerhinos\phpMQTT;

class PowercycleMqtt extends phpMQTT {
    public function setReadTimeout($seconds) {
        if ($this->socket) {
            // connect() leaves the socket non-blocking. A blocking read with a
            // short timeout waits for RESULT without spinning or hanging.
            stream_set_blocking($this->socket, true);
            stream_set_timeout($this->socket, (int) $seconds);
        }
    }
}

function mqtt_connect() {
    global $mqtt_server, $mqtt_port, $mqtt_client_id, $mqtt_username, $mqtt_password;

    $mqtt = new phpMQTT($mqtt_server, $mqtt_port, $mqtt_client_id);

    if (!$mqtt->connect(true, null, $mqtt_username, $mqtt_password)) {
        die("Failed to connect to MQTT server: $mqtt_server");
    }

    return $mqtt;
}

function mqtt_publish($topic, $message) {
    global $mqtt_server, $mqtt_port, $mqtt_username, $mqtt_password;

    $clientId = 'powercycle-pub-' . bin2hex(random_bytes(4));
    $mqtt = new phpMQTT($mqtt_server, $mqtt_port, $clientId);

    if (!$mqtt->connect(true, null, $mqtt_username, $mqtt_password)) {
        die("Failed to connect to MQTT server: $mqtt_server");
    }

    $mqtt->publish($topic, $message, 0);
    $mqtt->close();
}

function mqtt_subscribe($topics, $callback) {
    $mqtt = mqtt_connect();
    $mqtt->subscribe($topics, $callback);

    while ($mqtt->proc()) {
    }

    $mqtt->close();
}

function mqtt_rule_result_state($payload, $ruleNumber) {
    $decoded = json_decode($payload, true);
    if (!is_array($decoded)) {
        return null;
    }
    $key = 'Rule' . $ruleNumber;
    if (!isset($decoded[$key]) || !is_array($decoded[$key])) {
        return null;
    }
    return $decoded[$key]['State'] ?? null;
}

function mqtt_result_is_restart($payload) {
    $decoded = json_decode($payload, true);
    return is_array($decoded) && array_key_exists('Restart', $decoded);
}

function mqtt_wait_for_result($mqtt, &$inbox, $timeoutSeconds, $predicate) {
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        $mqtt->proc(false);
        while (!empty($inbox)) {
            $message = array_shift($inbox);
            if ($predicate($message)) {
                return $message;
            }
        }
    }
    return null;
}

/**
 * Store each rule, confirm it is ON, then restart the device.
 * Returns null on success, or the name of the step that failed.
 * A failed step does not restart the device.
 */
function mqtt_push_rules_and_restart($deviceName, array $rules) {
    global $mqtt_server, $mqtt_port, $mqtt_username, $mqtt_password;

    if ($deviceName === null || $deviceName === '') {
        return 'connect';
    }

    $stepTimeoutSeconds = 4;
    $clientId = 'powercycle-cfg-' . bin2hex(random_bytes(4));
    $mqtt = new PowercycleMqtt($mqtt_server, $mqtt_port, $clientId);
    // Stay above phpMQTT's 20-second reconnect loop for the whole save.
    $mqtt->keepalive = 60;

    if (!$mqtt->connect(true, null, $mqtt_username, $mqtt_password)) {
        return 'connect';
    }

    $inbox = [];

    try {
        $mqtt->subscribe([
            'stat/' . $deviceName . '/RESULT' => [
                'qos' => 0,
                'function' => function ($topic, $message) use (&$inbox) {
                    $inbox[] = $message;
                },
            ],
        ], 0);
        $mqtt->setReadTimeout(1);

        foreach ([1, 2, 3] as $ruleNumber) {
            if (!isset($rules[$ruleNumber])) {
                return 'rule ' . $ruleNumber . ' text';
            }

            $inbox = [];
            $mqtt->publish('cmnd/' . $deviceName . '/rule' . $ruleNumber, $rules[$ruleNumber], 0);
            $stored = mqtt_wait_for_result($mqtt, $inbox, $stepTimeoutSeconds, function ($message) use ($ruleNumber) {
                return mqtt_rule_result_state($message, $ruleNumber) !== null;
            });
            if ($stored === null) {
                return 'rule ' . $ruleNumber . ' text';
            }

            $enabled = false;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $inbox = [];
                $mqtt->publish('cmnd/' . $deviceName . '/rule' . $ruleNumber, '1', 0);
                $confirmed = mqtt_wait_for_result($mqtt, $inbox, $stepTimeoutSeconds, function ($message) use ($ruleNumber) {
                    return mqtt_rule_result_state($message, $ruleNumber) === 'ON';
                });
                if ($confirmed !== null) {
                    $enabled = true;
                    break;
                }
            }
            if (!$enabled) {
                return 'rule ' . $ruleNumber . ' enable';
            }
        }

        $inbox = [];
        $mqtt->publish('cmnd/' . $deviceName . '/restart', '1', 0);
        $restarted = mqtt_wait_for_result($mqtt, $inbox, $stepTimeoutSeconds, 'mqtt_result_is_restart');
        if ($restarted === null) {
            return 'restart';
        }

        return null;
    } finally {
        $mqtt->close();
    }
}
?>
