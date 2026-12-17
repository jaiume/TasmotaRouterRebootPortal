<?php
require_once 'config.php';
require_once 'db.php';

$device_id = $_GET['id'] ?? null;
$timezone = $_GET['timezone'] ?? date_default_timezone_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_logs'])) {
    $device_id = $_POST['device_id'] ?? $device_id;
    $timezone = $_POST['timezone'] ?? $timezone;
    if ($device_id) {
        $mysqli = db_connect();
        $stmt = $mysqli->prepare("DELETE FROM device_logs WHERE device_id = ?");
        $stmt->bind_param("i", $device_id);
        $stmt->execute();
        $stmt->close();
        $mysqli->close();
        header('Location: view_logs.php?id=' . rawurlencode((string) $device_id) . '&timezone=' . rawurlencode($timezone));
        exit;
    }
}

if (!$device_id) {
    die('No device ID provided');
}

$mysqli = db_connect();

$stmt = $mysqli->prepare("SELECT friendly_name FROM devices WHERE id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$stmt->bind_result($friendly_name);
$stmt->fetch();
$stmt->close();

if (!$friendly_name) {
    $mysqli->close();
    die('Invalid device ID provided');
}

$stmt = $mysqli->prepare("SELECT event_timestamp, event_type, details FROM device_logs WHERE device_id = ? ORDER BY event_timestamp DESC");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$result = $stmt->get_result();
$logs = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$mysqli->close();

foreach ($logs as &$log) {
    $datetime = new DateTime($log['event_timestamp']);
    $datetime->setTimezone(new DateTimeZone($timezone));
    $log['event_timestamp_iso'] = $datetime->format('c');
    $log['event_timestamp'] = $datetime->format('Y-m-d H:i:s');
}
unset($log);

$page_title = 'Logs for ' . $friendly_name;
$refreshUrl = 'view_logs.php?id=' . rawurlencode((string) $device_id) . '&timezone=' . rawurlencode($timezone);
require_once 'header.php';
?>
<div class="content-container">
    <div class="page-heading">
        <h1>Logs for <?php echo htmlspecialchars($friendly_name); ?></h1>
        <div class="page-heading-meta">
            <a class="button-quiet" href="<?php echo htmlspecialchars($refreshUrl, ENT_QUOTES, 'UTF-8'); ?>">Refresh</a>
            <button type="button" class="button-danger" id="open-clear-logs">Clear logs</button>
        </div>
    </div>

    <?php if (empty($logs)): ?>
        <p>No log entries.</p>
    <?php else: ?>
    <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="log-table-caption">
        <table class="logs">
            <caption id="log-table-caption">Logs for <?php echo htmlspecialchars($friendly_name); ?></caption>
            <thead>
                <tr>
                    <th scope="col">Timestamp (<?php echo htmlspecialchars($timezone); ?>)</th>
                    <th scope="col">Event type</th>
                    <th scope="col">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="numeric"><time datetime="<?php echo htmlspecialchars($log['event_timestamp_iso']); ?>"><?php echo htmlspecialchars($log['event_timestamp']); ?></time></td>
                    <td><?php echo htmlspecialchars($log['event_type']); ?></td>
                    <td><?php echo htmlspecialchars($log['details']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<dialog id="clear-logs" aria-labelledby="clear-logs-title" closedby="any">
    <h1 id="clear-logs-title">Clear logs for <?php echo htmlspecialchars($friendly_name); ?>?</h1>
    <p>This removes every log entry for this device. This action cannot be undone.</p>
    <form method="POST" action="<?php echo htmlspecialchars($refreshUrl, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="device_id" value="<?php echo htmlspecialchars((string) $device_id, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="timezone" value="<?php echo htmlspecialchars($timezone, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="dialog-actions">
            <button type="submit" formmethod="dialog" value="cancel" autofocus>Cancel</button>
            <button type="submit" name="clear_logs" value="1" class="button-danger">Clear logs</button>
        </div>
    </form>
</dialog>
<script>
    document.getElementById('open-clear-logs').addEventListener('click', function () {
        document.getElementById('clear-logs').showModal();
    });
</script>
<?php require_once 'footer.php'; ?>
