<?php
if (!isset($page_title) || $page_title === '') {
    $page_title = 'Power Cycle Dashboard';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header class="app-bar">
        <a class="logo-link" href="/">
            <img src="<?php echo htmlspecialchars($logo_filename); ?>" alt="Home" class="logo">
        </a>
        <p class="service-status" id="serviceStatus">
            <span id="serviceDot" class="status-dot" aria-hidden="true"></span>
            <span id="serviceText">Checking service</span>
        </p>
    </header>
    <script>
        fetch('manage_service.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=status'
        })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('status');
            }
            return response.json();
        })
        .then(function (data) {
            var status = data.status;
            var dot = document.getElementById('serviceDot');
            var text = document.getElementById('serviceText');
            if (status === 'Not Installed') {
                window.location.href = 'setup.php';
                return;
            }
            dot.hidden = false;
            if (status === 'Active') {
                dot.classList.add('is-running');
                text.textContent = 'Service is running';
            } else {
                dot.classList.add('is-stopped');
                text.textContent = 'Service is not running';
            }
        })
        .catch(function () {
            document.getElementById('serviceText').textContent = 'Service status unavailable';
        });
    </script>
    <main>
