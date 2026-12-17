<?php
require_once 'db.php';

function insert_new_device($mqtt_device_name) {
    $mysqli = db_connect();
    
    // Include friendly_name in the SQL query and bind the $mqtt_device_name to it
    $stmt = $mysqli->prepare("INSERT INTO devices (mqtt_device_name, friendly_name) VALUES (?, ?)");
    $stmt->bind_param("ss", $mqtt_device_name, $mqtt_device_name); // Bind $mqtt_device_name to friendly_name as well
    
    if (!$stmt->execute()) {
        error_log("Failed to insert new device: $mqtt_device_name. Error: " . $stmt->error);
    }
    
    $stmt->close();
}


function insert_device_log($device_id, $event_type, $details) {
    $mysqli = db_connect();
    
    $stmt = $mysqli->prepare("INSERT INTO device_logs (device_id, event_type, details) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $device_id, $event_type, $details);
    
    if (!$stmt->execute()) {
        error_log("Failed to insert log for device ID: $device_id, Event Type: $event_type. Error: " . $stmt->error);
    }
    
    $stmt->close();
}




function get_device_id_by_mqtt_name($mqtt_device_name) {
    $mysqli = db_connect();
    
    $device_id = null;
    $stmt = $mysqli->prepare("SELECT id FROM devices WHERE mqtt_device_name = ?");
    $stmt->bind_param("s", $mqtt_device_name);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $device_id = $row['id'];
        } else {
            error_log("Failed to find device ID for mqtt_device_name: $mqtt_device_name");
        }
    } else {
        error_log("Failed to execute query to get device ID for mqtt_device_name: $mqtt_device_name. Error: " . $stmt->error);
    }
    
    $stmt->close();
    return $device_id;
}

function insert_device_log_using_mqtt_name($mqtt_device_name, $event_type, $details) {
    $device_id = get_device_id_by_mqtt_name($mqtt_device_name);
    if ($device_id !== null) {
        insert_device_log($device_id, $event_type, $details);
    }
}


function update_device_ap_bssid_if_changed($device_id, $canonical_mac) {
    $mysqli = db_connect();
    $stmt = $mysqli->prepare('SELECT ap_bssid FROM devices WHERE id = ?');
    $stmt->bind_param('i', $device_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($row !== null && ($row['ap_bssid'] ?? null) === $canonical_mac) {
        $mysqli->close();
        return false;
    }
    $stmt = $mysqli->prepare('UPDATE devices SET ap_bssid = ? WHERE id = ?');
    $stmt->bind_param('si', $canonical_mac, $device_id);
    if (!$stmt->execute()) {
        error_log('Failed to update ap_bssid for device ID: ' . $device_id . '. Error: ' . $stmt->error);
        $stmt->close();
        $mysqli->close();
        return false;
    }
    $stmt->close();
    $mysqli->close();
    return true;
}

function update_device_lan_ip($device_id, $ip) {
    if ($ip === null || $ip === '') {
        return;
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return;
    }
    $mysqli = db_connect();
    $stmt = $mysqli->prepare("UPDATE devices SET lan_ip = ? WHERE id = ?");
    $stmt->bind_param("si", $ip, $device_id);
    if (!$stmt->execute()) {
        error_log("Failed to update lan_ip for device ID: $device_id. Error: " . $stmt->error);
    }
    $stmt->close();
}

// New function to update the last_seen timestamp
function update_last_seen($device_id) {
    $mysqli = db_connect();
    
    $stmt = $mysqli->prepare("UPDATE devices SET last_seen = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->bind_param("i", $device_id);
    
    if (!$stmt->execute()) {
        error_log("Failed to update last_seen for device ID: $device_id. Error: " . $stmt->error);
    }
    
    $stmt->close();
}

function listener_status_path() {
    global $listener_status_file;
    if (!empty($listener_status_file)) {
        return $listener_status_file;
    }
    return '/tmp/powercycle_mqtt_listener.status';
}

function listener_status_max_age() {
    global $listener_status_max_age;
    if (!empty($listener_status_max_age)) {
        return (int) $listener_status_max_age;
    }
    return 150;
}

function write_listener_status() {
    $path = listener_status_path();
    if (@file_put_contents($path, (string) time(), LOCK_EX) === false) {
        return;
    }
    @chmod($path, 0644);
}

function read_listener_status() {
    $raw = @file_get_contents(listener_status_path());
    if ($raw === false || !is_numeric(trim($raw))) {
        return 'InActive';
    }
    $age = time() - (int) trim($raw);
    if ($age >= 0 && $age <= listener_status_max_age()) {
        return 'Active';
    }
    return 'InActive';
}

