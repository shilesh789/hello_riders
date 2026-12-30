<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/auth_layout.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        $user = db()->execute_query(
            'SELECT id, password_hash FROM users WHERE email = ?',
            [text_input('email')]
        )->fetch_assoc();
        $password = $_POST['password'] ?? '';
        if ($user && is_string($password) && password_verify($password, $user['password_hash'])) {
            log_in((int) $user['id']);
        }
        $error = 'Incorrect email or password.';
    }
}

auth_page(
    'Log in',
    'Welcome<br>Back',
    'Login to continue your journey<br>and explore new adventures with Hello Riders.',
    'Welcome back! Please enter your details.',
    $error,
    function (): void {
        auth_field('Email', 'email', 'email', 'fa-regular fa-envelope', 'Enter your email', 'email');
        auth_field('Password', 'password', 'password', 'fa-solid fa-lock', 'Enter your password', 'current-password');
    },
    'Log in',
    'Don\'t have an account? <a href="signup.php">Sign Up</a>'
);
