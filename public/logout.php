<?php
declare(strict_types=1);

session_start();
header('Cache-Control: no-store');

$token = $_POST['csrf_token'] ?? null;

if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' ||
    !is_string($token) ||
    !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)
) {
    header('Location: dashboard.php', true, 303);
    exit;
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
}

session_destroy();

header('Location: login.php', true, 303);
exit;