<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = current_user();
if (!$user) {
    redirect('index.php');
}
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <title>Hello Riders - Live Ride</title>
    <link rel="icon" href="assets/images/logo.png">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<div class="dashboard-container">
    <aside class="sidebar">
        <div class="logo-section">
            <img src="assets/images/logo.png" alt="Hello Riders" class="logo">
        </div>
        <nav class="navigation">
            <a href="dashboard.php" class="nav-item active-nav">
                <img src="assets/images/live-ride.png" alt="" class="nav-icon">
                <span>Live Ride</span>
            </a>
        </nav>
        <div class="sidebar-bottom">
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <button class="bottom-nav-item">
                    <img src="assets/images/logout.png" alt="">
                    <span>Logout</span>
                </button>
            </form>
            <div class="safety-message">
                <div class="safety-line"></div>
                <p>Ride safe, stay<br>connected.</p>
            </div>
        </div>
    </aside>

    <main class="main-content">
        <p id="notice" class="notice" role="status" hidden></p>

        <section id="lobby" class="lobby" hidden>
            <h1>Hi, <?= e($user['name']) ?></h1>
            <p>Start a group ride, or join one with a code.</p>
            <div class="lobby-cards">
                <form id="createForm" class="info-box">
                    <h2>Create a ride</h2>
                    <label for="rideName">Ride name</label>
                    <input id="rideName" maxlength="60" placeholder="Morning Ride" required>
                    <button class="control-button share-button">Create Ride</button>
                </form>
                <form id="joinForm" class="info-box">
                    <h2>Join a ride</h2>
                    <label for="rideCode">Ride code</label>
                    <input id="rideCode" class="code-input" maxlength="6" placeholder="K7P2QX"
                           autocomplete="off" autocapitalize="characters" required>
                    <button class="control-button pause-button">Join Ride</button>
                </form>
            </div>
        </section>

        <div id="rideView" class="ride-view" hidden>
            <div id="sosBanner" class="sos-banner" role="alert" hidden></div>
            <section class="ride-header">
                <div class="ride-title">
                    <h1 id="rideTitle"></h1>
                    <button type="button" id="copyCode" class="code-button">
                        Ride code <strong id="codeText"></strong> <i class="fa-regular fa-copy"></i>
                    </button>
                </div>
                <div class="ride-stats">
                    <div class="stat"><strong id="riderCount"></strong><span>Riders</span></div>
                    <div class="stat"><strong id="onlineCount"></strong><span>Online</span></div>
                    <div class="stat"><strong id="distance"></strong><span>Distance</span></div>
                    <div class="stat"><strong id="duration"></strong><span>Duration</span></div>
                </div>
            </section>
            <section class="ride-area">
                <div class="map-section">
                    <div id="map"></div>
                    <p id="gpsStatus" class="coordinate"></p>
                </div>
                <aside class="right-panel">
                    <div class="info-box ride-status-box">
                        <div class="info-title-row">
                            <h2>Ride Status</h2>
                            <span id="myStatus" class="small-active"></span>
                        </div>
                        <div class="status-information">
                            <div class="status-row">
                                <span><i class="fa-solid fa-gauge-high status-icon"></i>Your Speed</span>
                                <strong id="mySpeed"></strong>
                            </div>
                            <div class="status-row">
                                <span><i class="fa-solid fa-gauge-high status-icon"></i>Max Speed</span>
                                <strong id="myMaxSpeed"></strong>
                            </div>
                        </div>
                    </div>
                    <div class="info-box members-box">
                        <h2>Live Members</h2>
                        <div id="members"></div>
                    </div>
                </aside>
            </section>
            <section class="ride-controls">
                <button type="button" id="pauseButton" class="control-button pause-button">
                    <i class="fa-solid fa-pause"></i><span></span>
                </button>
                <button type="button" id="leaveButton" class="control-button end-button">
                    <i class="fa-regular fa-circle-stop"></i><span></span>
                </button>
                <button type="button" id="shareButton" class="control-button share-button">
                    <i class="fa-solid fa-share-nodes"></i><span>Share Location</span>
                </button>
                <button type="button" id="sosButton" class="control-button sos-button">
                    <i class="fa-solid fa-satellite-dish"></i><span></span>
                </button>
            </section>
        </div>
    </main>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="assets/js/dashboard.js"></script>
</body>
</html>
