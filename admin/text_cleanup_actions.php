<?php
/*
 * Admin action: remove map codes (24WC+8JR) and coordinates from every listing's description and summary
 * (config/malvar_address.php). The original text is kept in kt_text_cleanup_backup.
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
require_once __DIR__ . '/../config/malvar_address.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/adminsettings.php');
    exit;
}
csrf_verify();
date_default_timezone_set('Asia/Manila');
$adminId = (int) $_SESSION['user_id'];
try {
    $cleaned = kt_strip_coordinates_from_listings($conn, true);
    error_log('Map codes removed from descriptions by admin ' . $adminId . ': ' . count($cleaned) . ' listings');
    $message = $cleaned
        ? 'Map codes and coordinates removed from ' . count($cleaned) . ' listing' . (count($cleaned) === 1 ? '' : 's') . ': ' . implode(', ', array_column($cleaned, 'name')) . '.'
        : 'No listing description contains map codes or coordinates.';
} catch (Throwable $error) {
    error_log('Description clean-up failed: ' . $error->getMessage());
    $message = 'The descriptions could not be cleaned. Please try again.';
}
$_SESSION['flash_message'] = $message;
header('Location: ' . BASE_URL . '/admin/adminsettings.php');
exit;
