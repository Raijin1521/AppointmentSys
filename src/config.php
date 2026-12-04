<?php
declare(strict_types=1);

// Match this timezone to the barbershop's local timezone.
const APP_TIMEZONE = 'Asia/Manila';
const DB_HOST = '127.0.0.1';
const DB_NAME = 'barber_shop';
const DB_USER = 'root';
const DB_PASS = '';
const APPOINTMENT_DEPOSIT_PERCENT = 30;

date_default_timezone_set(APP_TIMEZONE);

$scriptName = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$adminScripts = ['admin_dashboard.php', 'setup_admin.php'];
$ownerScripts = ['owner_dashboard.php'];
$clientScripts = ['customer_dashboard.php', 'book_appointment.php', 'demo_checkout.php', 'cancel_booking.php', 'reschedule_booking.php', 'register.php'];
if (in_array($scriptName, $adminScripts, true)) {
    $appWorkspace = 'admin';
} elseif (in_array($scriptName, $ownerScripts, true)) {
    $appWorkspace = 'owner';
} elseif (in_array($scriptName, $clientScripts, true)) {
    $appWorkspace = 'client';
} else {
    $requestedWorkspace = (string) ($_GET['workspace'] ?? $_POST['workspace'] ?? 'client');
    $appWorkspace = in_array($requestedWorkspace, ['client', 'admin', 'owner'], true) ? $requestedWorkspace : 'client';
}
define('APP_WORKSPACE', $appWorkspace);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionName = match (APP_WORKSPACE) {
        'admin' => 'cornerchair_admin_session',
        'owner' => 'cornerchair_owner_session',
        default => 'cornerchair_client_session',
    };
    session_name($sessionName);
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $connection = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $connection;
}