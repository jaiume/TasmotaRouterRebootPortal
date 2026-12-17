<?php
require_once 'config.php';
require_once 'db.php';
require_once 'mqtt.php';
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?error=' . rawurlencode('Power cycle must be confirmed'));
    exit;
}

$device_id = $_POST['id'] ?? null;
$confirmName = trim($_POST['confirm_name'] ?? '');

if (!$device_id) {
    header('Location: index.php?error=' . rawurlencode('No device ID provided'));
    exit;
}

$mysqli = db_connect();
$stmt = $mysqli->prepare("SELECT * FROM devices WHERE id = ?");
$stmt->bind_param("i", $device_id);

$found = false;
if ($stmt->execute()) {
    $result = $stmt->get_result();
    if ($device = $result->fetch_assoc()) {
        $found = true;
        $friendlyName = trim($device['friendly_name'] ?? '');
        if ($friendlyName === '' || $confirmName !== $friendlyName) {
            $stmt->close();
            $mysqli->close();
            header('Location: index.php?error=' . rawurlencode('Paste the device name to power cycle'));
            exit;
        }
        $mqtt_device_name = $device['mqtt_device_name'];
        $topic = "cmnd/{$mqtt_device_name}/event";
        $payload = "PowerCycle";
        mqtt_publish($topic, $payload);
        insert_device_log($device_id, "PowerCycle", "Device was power cycled via the dashboard");
    }
}
$stmt->close();
$mysqli->close();

if (!$found) {
    header('Location: index.php?error=' . rawurlencode('Invalid device ID provided'));
    exit;
}

header('Location: index.php?success=' . rawurlencode('Power cycle sent'));
exit;
