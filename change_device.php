<?php
require_once 'config.php';
require_once 'db.php';

$device_id = $_GET['id'] ?? null;
$friendly_name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $device_id = $_POST['device_id'];
    $friendly_name = $_POST['friendly_name'];

    $mysqli = db_connect();
    $stmt = $mysqli->prepare("UPDATE devices SET friendly_name = ? WHERE id = ?");
    $stmt->bind_param("si", $friendly_name, $device_id);
    $stmt->execute();
    $stmt->close();
    $mysqli->close();

    header('Location: index.php?success=' . rawurlencode('Device name saved'));
    exit;
} else if ($device_id) {
    $mysqli = db_connect();
    $stmt = $mysqli->prepare("SELECT friendly_name FROM devices WHERE id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $friendly_name = $row['friendly_name'];
    }
    $stmt->close();
    $mysqli->close();
}

$page_title = 'Change device name';
require_once 'header.php';
?>
<div class="content-container">
    <h1>Change device friendly name</h1>
    <form id="nameForm" method="POST" action="change_device.php">
        <div class="form-group">
            <input type="hidden" name="device_id" value="<?php echo htmlspecialchars((string) $device_id, ENT_QUOTES, 'UTF-8'); ?>">
            <label for="friendly_name">Friendly name</label>
            <input type="text" id="friendly_name" name="friendly_name" value="<?php echo htmlspecialchars($friendly_name, ENT_QUOTES, 'UTF-8'); ?>" required autofocus>
            <p id="friendly_name-error" class="field-error" hidden></p>
        </div>
        <button type="submit" class="button-primary">Save</button>
    </form>
</div>
<script>
    var nameForm = document.getElementById('nameForm');
    nameForm.addEventListener('invalid', function (event) {
        var field = event.target;
        var error = document.getElementById(field.id + '-error');
        if (!error) {
            return;
        }
        error.hidden = false;
        error.textContent = field.validationMessage;
        field.setAttribute('aria-describedby', error.id);
    }, true);
    nameForm.addEventListener('input', function (event) {
        var field = event.target;
        var error = document.getElementById(field.id + '-error');
        if (error && field.validity.valid) {
            error.hidden = true;
            error.textContent = '';
        }
    });
    nameForm.addEventListener('submit', function () {
        var button = nameForm.querySelector('[type="submit"]');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Saving';
    });
</script>
<?php require_once 'footer.php'; ?>
