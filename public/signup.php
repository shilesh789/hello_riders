<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/auth_layout.php';

if (current_user()) {
    redirect('dashboard.php');
}

function sign_up(): string
{
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        return 'Your session expired. Please try again.';
    }
    $name = text_input('name');
    $email = text_input('email');
    $phone = text_input('phone');
    $password = $_POST['password'] ?? '';

    if ($name === '' || mb_strlen($name) > 60) {
        return 'Enter a name of up to 60 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        return 'Enter a valid email address.';
    }
    if (!preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
        return 'Enter a valid phone number, digits only.';
    }
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
        return 'Use a password of 8 to 72 characters.';
    }
    if ($password !== ($_POST['confirm_password'] ?? '')) {
        return 'The passwords do not match.';
    }
    try {
        db()->execute_query(
            'INSERT INTO users (name, email, phone, password_hash) VALUES (?, ?, ?, ?)',
            [$name, $email, $phone, password_hash($password, PASSWORD_BCRYPT)]
        );
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            return 'That email already has an account.';
        }
        throw $error;
    }
    log_in((int) db()->insert_id);
}

$error = $_SERVER['REQUEST_METHOD'] === 'POST' ? sign_up() : null;

auth_page(
    'Sign up',
    'Welcome',
    'Signup to start your journey<br>and explore new adventures with Hello Riders.',
    'Welcome! Please enter your details.',
    $error,
    function (): void {
        auth_field('Name', 'name', 'text', 'fa-regular fa-user', 'Enter your name', 'name');
        auth_field('Email', 'email', 'email', 'fa-regular fa-envelope', 'Enter your email', 'email');
        auth_field('Phone number', 'phone', 'tel', 'fa-regular fa-address-book', 'Enter your phone number', 'tel');
        auth_field('Password', 'password', 'password', 'fa-solid fa-lock', 'At least 8 characters', 'new-password');
        auth_field('Confirm password', 'confirm_password', 'password', 'fa-solid fa-lock', 'Enter it again', 'new-password');
    },
    'Sign up',
    'Already have an account? <a href="index.php">Log in</a>'
);
