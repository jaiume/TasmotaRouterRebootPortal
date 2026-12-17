<?php
	require_once 'config.php';
	require_once 'db.php';
	require_once 'mqtt.php';
	require_once 'ieee_oui.php';

	$page_title = 'Device management';
	require_once 'header.php';

	$mysqli = db_connect();
	$result = $mysqli->query("SELECT * FROM devices");
	$rows = [];
	while ($row = $result->fetch_assoc()) {
		$rows[] = $row;
	}
	$result->free();
	$vendorByOui = [];
	if (!empty($ieee_oui_enabled)) {
		foreach ($rows as $row) {
			$ap = $row['ap_bssid'] ?? '';
			if ($ap === '') {
				continue;
			}
			$normAp = normalize_ap_mac($ap);
			if ($normAp === null) {
				continue;
			}
			$oui = mac_to_oui($normAp);
			if (!isset($vendorByOui[$oui])) {
				$vendorByOui[$oui] = resolve_vendor_for_ap_mac($normAp);
			}
		}
	}
	$mysqli->close();

	$configFailed = (($_GET['config_push'] ?? '') === 'failed');
	$configStep = $_GET['config_step'] ?? '';
	$successMessage = $_GET['success'] ?? '';
	$errorMessage = $_GET['error'] ?? '';
?>
<div class="content-container">
    <div class="page-heading">
        <h1>Device management</h1>
        <div class="page-heading-meta">
            <p id="status-updated">Waiting for status</p>
            <a class="button-quiet" href="index.php">Reload</a>
        </div>
    </div>

    <?php if ($configFailed): ?>
        <p class="alert" role="alert">The configuration was saved here, but the plug did not confirm the update<?php
            if ($configStep !== '') {
                echo ' (' . htmlspecialchars($configStep) . ')';
            }
        ?>. The device was not restarted.</p>
    <?php endif; ?>
    <?php if ($successMessage !== ''): ?>
        <p class="alert alert-success" role="status"><?php echo htmlspecialchars($successMessage); ?></p>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
        <p class="alert" role="alert"><?php echo htmlspecialchars($errorMessage); ?></p>
    <?php endif; ?>

    <p id="status-summary" class="status-summary" role="status" aria-atomic="true"></p>

    <?php if (empty($rows)): ?>
        <p>No devices yet.</p>
    <?php else: ?>
    <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="device-table-caption">
        <table class="devices">
            <caption id="device-table-caption">Devices</caption>
            <thead>
                <tr>
                    <th scope="col">Friendly name</th>
                    <th scope="col">LAN IP</th>
                    <th scope="col">Connectivity status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row):
                $id = (int) $row['id'];
                $name = (string) $row['friendly_name'];
                $lan_ip = $row['lan_ip'] ?? '';
                $lan_display = ($lan_ip !== '') ? htmlspecialchars($lan_ip) : '—';
                $vendorLine = '';
                if (!empty($ieee_oui_enabled) && !empty($row['ap_bssid'])) {
                    $normBssid = normalize_ap_mac($row['ap_bssid']);
                    $v = ($normBssid !== null) ? ($vendorByOui[mac_to_oui($normBssid)] ?? null) : null;
                    if ($v !== null && $v !== '') {
                        $vendorLine = '<span class="ap-vendor-meta">' . htmlspecialchars($v) . '</span>';
                    }
                }
                $nameAttr = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            ?>
                <tr id="device-row-<?php echo $id; ?>">
                    <th scope="row"><?php echo htmlspecialchars($name); ?></th>
                    <td class="numeric"><?php echo $lan_display; ?><?php echo $vendorLine; ?></td>
                    <?php if ($row['is_initialized'] == 0): ?>
                    <td><span class="status-pill status-unknown">Not initialized</span></td>
                    <td class="row-actions">
                        <a class="button-quiet" href="update_configuration.php?id=<?php echo $id; ?>">Update configuration</a>
                        <button type="button" class="button-danger" data-action="delete" data-id="<?php echo $id; ?>" data-name="<?php echo $nameAttr; ?>">Delete</button>
                    </td>
                    <?php else: ?>
                    <td data-status-id="<?php echo $id; ?>">
                        <span class="status-pill status-checking">Checking</span>
                        <span class="status-detail"></span>
                    </td>
                    <td class="row-actions">
                        <button type="button" class="button-danger" data-action="powercycle" data-id="<?php echo $id; ?>" data-name="<?php echo $nameAttr; ?>">Power cycle</button>
                        <a class="button-quiet" href="update_configuration.php?id=<?php echo $id; ?>">Update configuration</a>
                        <a class="button-quiet" href="change_device.php?id=<?php echo $id; ?>">Change name</a>
                        <a class="button-quiet" href="view_logs.php?id=<?php echo $id; ?>&amp;timezone=UTC">View logs</a>
                        <button type="button" class="button-danger" data-action="delete" data-id="<?php echo $id; ?>" data-name="<?php echo $nameAttr; ?>">Delete</button>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<dialog id="confirm-action" aria-labelledby="confirm-title" closedby="any">
    <h1 id="confirm-title"></h1>
    <p id="confirm-body"></p>
    <form method="POST" id="confirm-post" action="delete_device.php">
        <input type="hidden" name="id" id="confirm-id" value="">
        <div id="confirm-phrase" hidden>
            <p>Copy the device name and paste it below.</p>
            <div class="confirm-phrase-row">
                <code id="confirm-phrase-text" tabindex="0"></code>
                <button type="button" id="confirm-copy">Copy</button>
            </div>
            <label for="confirm-phrase-input">Device name</label>
            <input type="text" name="confirm_name" id="confirm-phrase-input" autocomplete="off" spellcheck="false" disabled>
        </div>
        <div class="dialog-actions">
            <button type="submit" formmethod="dialog" value="cancel" autofocus>Cancel</button>
            <button type="submit" id="confirm-submit" class="button-danger">Delete</button>
        </div>
    </form>
</dialog>

<script>
    var timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    document.querySelectorAll('a[href*="view_logs.php"]').forEach(function (link) {
        var url = new URL(link.href, window.location.href);
        url.searchParams.set('timezone', timezone);
        link.href = url.pathname + url.search;
    });

    var dialog = document.getElementById('confirm-action');
    var confirmTitle = document.getElementById('confirm-title');
    var confirmBody = document.getElementById('confirm-body');
    var confirmForm = document.getElementById('confirm-post');
    var confirmId = document.getElementById('confirm-id');
    var confirmSubmit = document.getElementById('confirm-submit');
    var confirmPhrase = document.getElementById('confirm-phrase');
    var confirmPhraseText = document.getElementById('confirm-phrase-text');
    var confirmPhraseInput = document.getElementById('confirm-phrase-input');
    var confirmCopy = document.getElementById('confirm-copy');
    var expectedName = '';

    function powerCycleReady() {
        return confirmPhrase.hidden || confirmPhraseInput.value.trim() === expectedName;
    }

    function refreshPowerCycleSubmit() {
        if (!confirmPhrase.hidden) {
            confirmSubmit.disabled = !powerCycleReady();
        }
    }

    confirmPhraseInput.addEventListener('input', refreshPowerCycleSubmit);
    confirmCopy.addEventListener('click', function () {
        var done = function () {
            confirmCopy.textContent = 'Copied';
            confirmPhraseInput.focus();
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(expectedName).then(done).catch(function () {
                confirmPhraseText.focus();
            });
            return;
        }
        confirmPhraseText.focus();
    });
    confirmForm.addEventListener('submit', function (event) {
        if (!confirmPhrase.hidden && !powerCycleReady()) {
            event.preventDefault();
        }
    });

    document.querySelectorAll('[data-action]').forEach(function (button) {
        button.addEventListener('click', function () {
            var name = button.getAttribute('data-name');
            confirmId.value = button.getAttribute('data-id');
            confirmPhraseInput.value = '';
            confirmCopy.textContent = 'Copy';
            if (button.getAttribute('data-action') === 'delete') {
                confirmForm.action = 'delete_device.php';
                confirmTitle.textContent = 'Delete ' + name + '?';
                confirmBody.textContent = 'Deleting will remove the device and its logs. If the device is still sending MQTT messages, it will be rediscovered immediately. This action cannot be undone.';
                confirmSubmit.textContent = 'Delete';
                confirmSubmit.disabled = false;
                confirmPhrase.hidden = true;
                confirmPhraseInput.disabled = true;
                expectedName = '';
            } else {
                confirmForm.action = 'powercycle.php';
                confirmTitle.textContent = 'Power cycle ' + name + '?';
                confirmBody.textContent = 'The plug will turn off and back on. Paste the device name to continue.';
                confirmSubmit.textContent = 'Power cycle';
                confirmPhrase.hidden = false;
                confirmPhraseInput.disabled = false;
                confirmPhraseText.textContent = name;
                expectedName = name;
                refreshPowerCycleSubmit();
            }
            dialog.showModal();
        });
    });

    var updatedLabel = document.getElementById('status-updated');
    var summary = document.getElementById('status-summary');
    var lastUpdatedAt = 0;

    function formatOffline(seconds) {
        var absoluteValue = Math.abs(seconds);
        if (absoluteValue > 60) {
            return Math.floor(absoluteValue / 60) + 'm ' + (absoluteValue % 60) + 's';
        }
        return absoluteValue + 's';
    }

    function renderUpdatedLabel() {
        if (!lastUpdatedAt) {
            return;
        }
        var elapsed = Math.floor((Date.now() - lastUpdatedAt) / 1000);
        updatedLabel.textContent = elapsed < 5 ? 'Updated just now' : 'Updated ' + elapsed + 's ago';
    }

    function updateDeviceStatus() {
        fetch('get_device_status.php')
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('status');
                }
                return response.json();
            })
            .then(function (data) {
                var online = 0;
                var offline = 0;
                var unknown = 0;
                document.querySelectorAll('[data-status-id]').forEach(function (cell) {
                    var id = cell.getAttribute('data-status-id');
                    var pill = cell.querySelector('.status-pill');
                    var detail = cell.querySelector('.status-detail');
                    if (!Object.prototype.hasOwnProperty.call(data, id)) {
                        unknown += 1;
                        pill.className = 'status-pill status-unknown';
                        pill.textContent = 'Unknown';
                        detail.textContent = '';
                        return;
                    }
                    var value = Number(data[id]);
                    if (value >= 0) {
                        online += 1;
                        pill.className = 'status-pill status-online';
                        pill.textContent = 'Online';
                        detail.textContent = '';
                    } else {
                        offline += 1;
                        pill.className = 'status-pill status-offline';
                        pill.textContent = 'Offline';
                        detail.textContent = 'Offline for ' + formatOffline(value);
                    }
                });
                var message = online + ' online, ' + offline + ' offline';
                if (unknown > 0) {
                    message += ', ' + unknown + ' unknown';
                }
                summary.textContent = message;
                lastUpdatedAt = Date.now();
                renderUpdatedLabel();
            })
            .catch(function () {
                lastUpdatedAt = 0;
                updatedLabel.textContent = 'Status is stale';
                summary.textContent = 'Status update failed';
                document.querySelectorAll('.status-pill.status-checking').forEach(function (pill) {
                    pill.className = 'status-pill status-unknown';
                    pill.textContent = 'Unknown';
                });
            });
    }

    if (document.querySelector('[data-status-id]')) {
        updateDeviceStatus();
        setInterval(updateDeviceStatus, 10000);
        setInterval(renderUpdatedLabel, 1000);
    } else if (updatedLabel) {
        updatedLabel.textContent = '';
    }
</script>
<?php require_once 'footer.php'; ?>
