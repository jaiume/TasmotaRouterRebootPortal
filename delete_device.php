<?php
require_once 'config.php';
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?error=' . rawurlencode('Delete must be confirmed'));
    exit;
}

$device_id = $_POST['id'] ?? null;

if (!$device_id) {
    header('Location: index.php?error=' . rawurlencode('No device ID provided'));
    exit;
}

$mysqli = db_connect();

$stmt = $mysqli->prepare("SELECT 1 FROM devices WHERE id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows === 0) {
    $stmt->close();
    $mysqli->close();
    header('Location: index.php?error=' . rawurlencode('Invalid device ID provided'));
    exit;
}

$stmt->close();

$stmt = $mysqli->prepare("DELETE FROM device_logs WHERE device_id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$stmt->close();

$stmt = $mysqli->prepare("DELETE FROM devices WHERE id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$stmt->close();

$mysqli->close();

header('Location: index.php?success=' . rawurlencode('Device deleted successfully'));
exit;
