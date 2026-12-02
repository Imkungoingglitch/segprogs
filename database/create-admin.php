<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/functions.php';

function prompt(string $label, bool $secret = false): string
{
    fwrite(STDOUT, $label);

    $hide = $secret && stream_isatty(STDIN);
    if ($hide) {
        shell_exec('stty -echo');
    }
    $value = fgets(STDIN);
    if ($hide) {
        shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }

    return $value === false ? '' : rtrim($value, "\r\n");
}

function fail(string $message): never
{
    fwrite(STDERR, 'Error: ' . $message . PHP_EOL);
    exit(1);
}

echo "== BantuIT: create administrator account ==" . PHP_EOL;

$name     = trim(prompt('Name: '));
$email    = mb_strtolower(trim(prompt('Email: ')));
$password = prompt('Password: ', true);
$confirm  = prompt('Confirm password: ', true);

if (!(mb_strlen($name) >= 2 && mb_strlen($name) <= 100)) {
    fail('Name must be between 2 and 100 characters.');
}
if (!(filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 255)) {
    fail('Invalid email address.');
}
if (($policyError = password_policy_error($password, $name, $email)) !== null) {
    fail($policyError);
}
if (!hash_equals($password, $confirm)) {
    fail('Passwords do not match.');
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
$stmt->execute([$email]);
$existingId = $stmt->fetchColumn();

if ($existingId !== false) {
    db()->prepare("UPDATE users SET name = ?, password_hash = ?, role = 'admin', is_active = 1, password_changed_at = NOW() WHERE id = ?")
        ->execute([$name, $hash, $existingId]);
    echo "Existing user {$email} is now an active admin." . PHP_EOL;
} else {
    db()->prepare(
        "INSERT INTO users (name, email, password_hash, role, department, password_changed_at)
         VALUES (?, ?, ?, 'admin', 'Teknologi Informasi', NOW())"
    )->execute([$name, $email, $hash]);
    echo "Admin {$email} created." . PHP_EOL;
}
