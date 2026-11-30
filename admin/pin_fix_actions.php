<?php
/*
 * Admin action: move listings to their verified map spots and make every destination's
 * "Directions" link use the same point as its map pin (config/malvar_pins.php).
 */
require_once __DIR__ . '/../config/session_boot.php';
define('BASE_URL', '/kultoura');
$role = strtolower((string) ($_SESSION['role'] ?? ''));
if (!isset($_SESSION['user_id']) || !in_array($role, ['admin', 'super admin'], true)) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}
require_once __DIR__ . '/../config/dbmain.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/malvar_pins.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/adminsettings.php');
    exit;
}
csrf_verify();
date_default_timezone_set('Asia/Manila');
$adminId = (int) $_SESSION['user_id'];
try {
    $done = kt_apply_pin_fixes($conn);
    error_log('Map pins fixed by admin ' . $adminId . ': ' . json_encode($done));
    $message = $done['moved'] || $done['links']
        ? 'Map pins fixed: ' . $done['moved'] . ' listing' . ($done['moved'] === 1 ? '' : 's') . ' moved to the exact spot, '
            . $done['links'] . ' "Directions" link' . ($done['links'] === 1 ? '' : 's') . ' now match the map pin.'
        : 'All verified pins and Directions links were already correct.';
} catch (Throwable $error) {
    error_log('Map pin fix failed: ' . $error->getMessage());
    $message = 'The map pins could not be fixed. Please try again.';
}
$_SESSION['flash_message'] = $message;
header('Location: ' . BASE_URL . '/admin/adminsettings.php');
exit;
