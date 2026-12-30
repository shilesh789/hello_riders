<?php
declare(strict_types=1);

function auth_field(string $label, string $name, string $type, string $icon, string $placeholder, string $autocomplete): void
{
    $value = $type === 'password' ? '' : text_input($name);
    ?>
    <div class="form-group">
        <label for="<?= $name ?>"><?= $label ?></label>
        <div class="input-box">
            <i class="<?= $icon ?>"></i>
            <input type="<?= $type ?>" id="<?= $name ?>" name="<?= $name ?>" value="<?= e($value) ?>"
                   placeholder="<?= $placeholder ?>" autocomplete="<?= $autocomplete ?>" required>
            <?php if ($type === 'password'): ?>
                <button type="button" class="password-eye" aria-label="Show password">
                    <i class="fa-regular fa-eye"></i>
                </button>
            <?php endif ?>
        </div>
    </div>
    <?php
}

function auth_page(string $title, string $heading, string $intro, string $subtitle, ?string $error, callable $fields, string $button, string $switch): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hello Riders - <?= $title ?></title>
    <link rel="icon" href="assets/images/logo.png">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<div class="login-page">
    <div class="overlay"></div>
    <div class="left-section">
        <div class="logo"><img src="assets/images/logo.png" alt="Hello Riders"></div>
        <div class="welcome-content">
            <h1><?= $heading ?></h1>
            <p><?= $intro ?></p>
        </div>
        <div class="safety-message">
            <img src="assets/images/secure.png" alt="">
            <div>
                <p>Ride Together. Stay Connected.</p>
                <p>Stay Safe With Hello Riders</p>
            </div>
        </div>
    </div>
    <div class="right-section">
        <form method="post" class="login-container">
            <h2><?= $title ?></h2>
            <p class="login-subtitle"><?= $subtitle ?></p>
            <?php if ($error !== null): ?>
                <p class="form-error" role="alert"><?= e($error) ?></p>
            <?php endif ?>
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <?php $fields() ?>
            <button class="login-button"><?= $button ?></button>
            <p class="signup-text"><?= $switch ?></p>
        </form>
    </div>
</div>
<script src="assets/js/auth.js"></script>
</body>
</html>
    <?php
}
