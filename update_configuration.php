<?php
require_once 'config.php';
require_once 'db.php';
require_once 'mqtt.php';
require_once 'functions.php';

$device_id = $_GET['id'] ?? null;
$device = $device_id ? fetch_device_by_id($device_id) : get_default_device_structure();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mysqli = db_connect();
    $device_id = $_POST['device_id'];
    
    // Update device configuration in the database
    update_device_configuration($mysqli, $_POST);
    
    // Publish new configuration to the device via MQTT
    $pushFailure = publish_configuration_to_device($device_id, $_POST);
    
    $mysqli->close();

    if ($pushFailure) {
        header('Location: /?config_push=failed&config_step=' . rawurlencode($pushFailure));
    } else {
        header('Location: /');
    }
    exit;
}

function get_default_device_structure() {
    global $DEFAULT_BOOT_UP_TIMER, $DEFAULT_ONGOING_TEST_TIMER, $DEFAULT_FAILURE_TEST_TIMER, $DEFAULT_FAILURE_THRESHOLD, $DEFAULT_POWER_OFF_DURATION, $DEFAULT_POWER_CYCLE_COUNT;
    
    return [
        'boot_up_timer' => $DEFAULT_BOOT_UP_TIMER,
        'ongoing_test_timer' => $DEFAULT_ONGOING_TEST_TIMER,
        'failure_test_timer' => $DEFAULT_FAILURE_TEST_TIMER,
        'failure_threshold' => $DEFAULT_FAILURE_THRESHOLD,
        'power_off_duration' => $DEFAULT_POWER_OFF_DURATION,
        'power_cycle_count' => $DEFAULT_POWER_CYCLE_COUNT
    ];
}

function fetch_device_by_id($device_id) {
    global $DEFAULT_BOOT_UP_TIMER, $DEFAULT_ONGOING_TEST_TIMER, $DEFAULT_FAILURE_TEST_TIMER, $DEFAULT_FAILURE_THRESHOLD, $DEFAULT_POWER_OFF_DURATION, $DEFAULT_POWER_CYCLE_COUNT;
    
    $mysqli = db_connect();
    $stmt = $mysqli->prepare("SELECT * FROM devices WHERE id = ?");
    $stmt->bind_param("i", $device_id);
    
    if (!$stmt->execute()) {
        error_log("Failed to execute query to get device by ID: $device_id. Error: " . $stmt->error);
        $stmt->close();
        $mysqli->close();
        return get_default_device_structure();
    }
    
    $result = $stmt->get_result();
    $stmt->close();
    
    if ($result->num_rows == 0) {
        error_log("No device found with ID: $device_id");
        $mysqli->close();
        return get_default_device_structure();
    }
    
    $device = $result->fetch_assoc();
    $mysqli->close();

    // Assign default values if the values are not set or are 0.
    $device['boot_up_timer'] = $device['boot_up_timer'] ?: $DEFAULT_BOOT_UP_TIMER;
    $device['ongoing_test_timer'] = $device['ongoing_test_timer'] ?: $DEFAULT_ONGOING_TEST_TIMER;
    $device['failure_test_timer'] = $device['failure_test_timer'] ?: $DEFAULT_FAILURE_TEST_TIMER;
    $device['failure_threshold'] = $device['failure_threshold'] ?: $DEFAULT_FAILURE_THRESHOLD;
    $device['power_off_duration'] = $device['power_off_duration'] ?: $DEFAULT_POWER_OFF_DURATION;
    $device['power_cycle_count'] = $device['power_cycle_count'] ?: $DEFAULT_POWER_CYCLE_COUNT;

    return $device;
}

function update_device_configuration($mysqli, $postData) {
    $device_id = $postData['device_id'];
    
    // Convert power_off_duration to deciseconds before updating the database
    $power_off_duration_deciseconds = $postData['power_off_duration'] * 10;
    
    // Including is_initialized in the SQL query to update it to 1
    $stmt = $mysqli->prepare("UPDATE devices SET boot_up_timer = ?, ongoing_test_timer = ?, failure_test_timer = ?, failure_threshold = ?, power_off_duration = ?, power_cycle_count = ?, is_initialized = 1 WHERE id = ?");
    $stmt->bind_param("iiiiiii", $postData['boot_up_timer'], $postData['ongoing_test_timer'], $postData['failure_test_timer'], $postData['failure_threshold'], $power_off_duration_deciseconds, $postData['power_cycle_count'], $device_id);
    
    if (!$stmt->execute()) {
        error_log("Failed to update device configuration for device ID: $device_id. Error: " . $stmt->error);
    }
    $stmt->close();
}


function publish_configuration_to_device($device_id, $postData) {
    global $rule1_template, $rule2_template, $rule3_template, $heartbeat;
    $device = fetch_device_by_id($device_id);
    $mqtt_device_name = $device['mqtt_device_name'];
    
    // Load the templates from the files
    $rule1_template_content = file_get_contents($rule1_template);
    $rule2_template_content = file_get_contents($rule2_template);
	$rule3_template_content = file_get_contents($rule3_template);
    
    // Replace the placeholders in the loaded rule1 template with the actual values from the form
    $rule1 = str_replace(
        ['{boot_up_timer}', '{ongoing_test_timer}', '{failure_test_timer}', '{failure_threshold}', '{power_off_duration}', '{power_cycle_count}'],
        [$postData['boot_up_timer'], $postData['ongoing_test_timer'], $postData['failure_test_timer'], $postData['failure_threshold'], $postData['power_off_duration']*10, $postData['power_cycle_count']],
        $rule1_template_content
    );
    
    // Replace the placeholder in the loaded rule2 template
    $rule2 = str_replace('{power_off_duration}', $postData['power_off_duration']*10, $rule2_template_content);
	

	$rule3 = str_replace('{heartbeat}', $heartbeat, $rule3_template_content);

	
	
	
    
    $rules_text = "Rule1: $rule1\nRule2: $rule2\nRule3: $rule3";
    $pushFailure = mqtt_push_rules_and_restart($mqtt_device_name, [
        1 => $rule1,
        2 => $rule2,
        3 => $rule3,
    ]);

    if ($pushFailure === null) {
        insert_device_log($device_id, 'Rules Updated', "The device rules were updated and confirmed ON.\n$rules_text");
    } else {
        insert_device_log(
            $device_id,
            'Rules Updated',
            "The device configuration was saved in the database, but the plug did not confirm the update. Failed step: $pushFailure. The device was not restarted.\n$rules_text"
        );
    }

    return $pushFailure;
}



$rule1_template_content = file_get_contents($rule1_template);
$rule2_template_content = file_get_contents($rule2_template);
$rule3_template_content = file_get_contents($rule3_template);

$page_title = 'Update device configuration';
require_once 'header.php';
?>

<div class="content-container">
    <h1>Update device configuration</h1>
    <p><strong>Friendly name: </strong><?php echo htmlspecialchars((string) ($device['friendly_name'] ?? '')); ?></p>
    <p><strong>Tasmota device name: </strong><?php echo htmlspecialchars((string) ($device['mqtt_device_name'] ?? '')); ?></p>
    <form id="configForm" method="POST" action="update_configuration.php">
        <input type="hidden" name="device_id" value="<?php echo htmlspecialchars((string) $device_id, ENT_QUOTES, 'UTF-8'); ?>">

        <div class="form-group">
            <label for="boot_up_timer">Boot up timer (seconds)</label>
            <input type="number" id="boot_up_timer" name="boot_up_timer" min="0" step="1" value="<?php echo htmlspecialchars((string) $device['boot_up_timer'], ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="boot_up_timer-error" class="field-error" hidden></p>
        </div>

        <div class="form-group">
            <label for="ongoing_test_timer">Ongoing test timer (seconds)</label>
            <input type="number" id="ongoing_test_timer" name="ongoing_test_timer" min="0" step="1" value="<?php echo htmlspecialchars((string) $device['ongoing_test_timer'], ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="ongoing_test_timer-error" class="field-error" hidden></p>
        </div>

        <div class="form-group">
            <label for="failure_test_timer">Failure test timer (seconds)</label>
            <input type="number" id="failure_test_timer" name="failure_test_timer" min="0" step="1" value="<?php echo htmlspecialchars((string) $device['failure_test_timer'], ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="failure_test_timer-error" class="field-error" hidden></p>
        </div>

        <div class="form-group">
            <label for="failure_threshold">Failure threshold (count)</label>
            <input type="number" id="failure_threshold" name="failure_threshold" min="0" step="1" value="<?php echo htmlspecialchars((string) $device['failure_threshold'], ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="failure_threshold-error" class="field-error" hidden></p>
        </div>

        <div class="form-group">
            <label for="power_off_duration">Power off duration (seconds)</label>
            <input type="number" id="power_off_duration" name="power_off_duration" min="0" step="0.1" value="<?php echo htmlspecialchars((string) ($device['power_off_duration'] / 10), ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="power_off_duration-error" class="field-error" hidden></p>
        </div>

        <div class="form-group">
            <label for="power_cycle_count">Power cycle count</label>
            <input type="number" id="power_cycle_count" name="power_cycle_count" min="0" step="1" value="<?php echo htmlspecialchars((string) $device['power_cycle_count'], ENT_QUOTES, 'UTF-8'); ?>" required>
            <p id="power_cycle_count-error" class="field-error" hidden></p>
        </div>

        <input type="hidden" name="heartbeat" value="<?php echo htmlspecialchars((string) $heartbeat, ENT_QUOTES, 'UTF-8'); ?>">

        <p id="reboot-warning">Saving pushes the new rules to the device and reboots it.</p>
        <button type="submit" class="button-primary">Save and reboot device</button>
    </form>
    <details id="rulePreview">
        <summary>Rule preview</summary>
        <h2>Rule 1</h2>
        <pre id="rule1Preview"></pre>
        <h2>Rule 2</h2>
        <pre id="rule2Preview"></pre>
        <h2>Rule 3</h2>
        <pre id="rule3Preview"></pre>
    </details>
</div>

<script>
    var rule1Template = <?php echo json_encode($rule1_template_content); ?>;
    var rule2Template = <?php echo json_encode($rule2_template_content); ?>;
    var rule3Template = <?php echo json_encode($rule3_template_content); ?>;

    function updateRulePreview() {
        var form = document.getElementById('configForm');
        var boot_up_timer = form.elements['boot_up_timer'].value;
        var ongoing_test_timer = form.elements['ongoing_test_timer'].value;
        var failure_test_timer = form.elements['failure_test_timer'].value;
        var failure_threshold = form.elements['failure_threshold'].value;
        var power_off_duration = form.elements['power_off_duration'].value * 10;
        var power_cycle_count = form.elements['power_cycle_count'].value;
        var heartbeat = form.elements['heartbeat'].value;

        var rule1 = rule1Template
            .split('{boot_up_timer}').join(boot_up_timer)
            .split('{ongoing_test_timer}').join(ongoing_test_timer)
            .split('{failure_test_timer}').join(failure_test_timer)
            .split('{failure_threshold}').join(failure_threshold)
            .split('{power_off_duration}').join(power_off_duration)
            .split('{power_cycle_count}').join(power_cycle_count);

        var rule2 = rule2Template.split('{power_off_duration}').join(power_off_duration);
        var rule3 = rule3Template.split('{heartbeat}').join(heartbeat);

        document.getElementById('rule1Preview').textContent = rule1;
        document.getElementById('rule2Preview').textContent = rule2;
        document.getElementById('rule3Preview').textContent = rule3;
    }

    var configForm = document.getElementById('configForm');
    configForm.addEventListener('input', updateRulePreview);
    updateRulePreview();

    configForm.addEventListener('invalid', function (event) {
        var field = event.target;
        var error = document.getElementById(field.id + '-error');
        if (!error) {
            return;
        }
        error.hidden = false;
        error.textContent = field.validationMessage;
        field.setAttribute('aria-describedby', error.id);
    }, true);

    configForm.addEventListener('input', function (event) {
        var field = event.target;
        var error = document.getElementById(field.id + '-error');
        if (error && field.validity.valid) {
            error.hidden = true;
            error.textContent = '';
        }
    });

    configForm.addEventListener('submit', function () {
        var button = configForm.querySelector('[type="submit"]');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Saving';
    });
</script>
<?php require_once 'footer.php'; ?>


