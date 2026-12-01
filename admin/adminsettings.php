<?php
require_once __DIR__ . '/../config/session_boot.php';
require_once __DIR__ . '/../config/csrf.php';
define('BASE_URL', '/kultoura');
require_once __DIR__ . '/../config/dbmain.php';
require_once __DIR__ . '/../config/site_settings.php';
require_once __DIR__ . '/../config/admin_email_approval.php';
require_once __DIR__ . '/../config/admin_requests.php';
require_once __DIR__ . '/../config/ai_recommend.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/index.php");
    exit;
}
$role = strtolower($_SESSION['role'] ?? '');
if (!in_array($role, ['admin', 'super admin'], true)) {
    header("Location: " . BASE_URL . "/index.php");
    exit;
}
$adminName = $_SESSION['username'] ?? 'Admin';
$adminRole = $_SESSION['role'] ?? 'Admin';
$isSuperAdmin = kt_is_super_admin();
$pendingRequestCount = kt_requests_pending_count($conn);
require_once __DIR__ . '/../config/malvar_address.php';
$addressHealth = kt_listing_address_health($conn);
require_once __DIR__ . '/../config/malvar_pins.php';
$pinPlan = kt_pin_fix_plan($conn);
$sharedPinGroups = kt_shared_pin_groups($conn);
$codeListings = kt_strip_coordinates_from_listings($conn, false);   // preview only
$flashMessage = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);
$currentAdmin = ['first_name' => '', 'last_name' => '', 'email' => ''];
$stmt = $conn->prepare("SELECT first_name, last_name, email FROM admins WHERE admin_id = ? LIMIT 1");
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if ($row) {
    $currentAdmin = $row;
}
$displayName = trim(($currentAdmin['first_name'] ?? '') . ' ' . ($currentAdmin['last_name'] ?? '')) ?: $adminName;
$maskedEmail = $currentAdmin['email'] ? kt_mask_email($currentAdmin['email']) : 'no email on file';
$settings = site_settings_get_all($conn, [
    'maintenance_mode'      => false,
    'email_alerts'          => true,
    'new_listing_alert'     => true,
]);
$aiActive = ai_configured();
$aiTextActive = ai_text_configured();
$aiTextIssue = ai_text_configuration_issue();
$aiTextProvider = ai_configured() && groq_configured()
    ? 'Gemini, with Groq as a fallback'
    : (ai_configured() ? 'Gemini' : (groq_configured() ? 'Groq' : null));
$aiEmbeddingModel = defined('GEMINI_EMBEDDING_MODEL') ? GEMINI_EMBEDDING_MODEL : null;
$aiTextModel = ai_configured() && groq_configured()
    ? GEMINI_TEXT_MODEL . ' (falls back to ' . GROQ_MODEL . ')'
    : (ai_configured() ? GEMINI_TEXT_MODEL : (groq_configured() ? GROQ_MODEL : null));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/png" href="/kultoura/assets/images/K.png?v=20261008">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings – KULTOURA Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;0,900;1,400&family=DM+Sans:wght@400;500;600;700&family=Bebas+Neue&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.462.0/dist/umd/lucide.min.js"></script>
    <link rel="stylesheet" href="../assets/css/adminsettings.css">
    <link rel="stylesheet" href="../assets/css/admin-theme.css?v=20261127-basis">
    <link rel="stylesheet" href="../assets/css/admin-sidebar-collapse.css">
</head>
<body>
<aside class="sidebar" id="sidebar">
    <button type="button" class="sidebar-collapse-btn" onclick="toggleSidebarCollapse()" aria-label="Collapse sidebar"><i data-lucide="chevrons-left" class="lucide"></i></button>
    <div class="sidebar-logo">KulToura</div>
    <div class="sidebar-tagline">Malvar, Batangas</div>
    <div class="sidebar-section">Overview</div>
    <ul class="sidebar-nav">
        <li><a href="<?php echo BASE_URL; ?>/admin/admindashboard.php"><span class="nav-icon"><i data-lucide="bar-chart-2" class="lucide"></i></span> Analytics</a></li>
    </ul>
    <div class="sidebar-section">Content</div>
    <ul class="sidebar-nav">
        <li><a href="<?php echo BASE_URL; ?>/admin/admindestinations.php"><span class="nav-icon"><i data-lucide="map-pin" class="lucide"></i></span> Destinations</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminpromote.php"><span class="nav-icon"><i data-lucide="sparkles" class="lucide"></i></span> Promote Content</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminfoodanddining.php"><span class="nav-icon"><i data-lucide="utensils" class="lucide"></i></span> Food &amp; Dining</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/admineventandfiesta.php"><span class="nav-icon"><i data-lucide="calendar-heart" class="lucide"></i></span> Events &amp; Fiesta</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminpeople.php"><span class="nav-icon"><i data-lucide="users-round" class="lucide"></i></span> People of Malvar</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminsitecontent.php"><span class="nav-icon"><i data-lucide="image" class="lucide"></i></span> Site Content</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminhomepage.php"><span class="nav-icon"><i data-lucide="layout-grid" class="lucide"></i></span> Homepage Content</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminpagewidgets.php"><span class="nav-icon"><i data-lucide="layout-template" class="lucide"></i></span> Page Widgets</a></li>
    </ul>
    <div class="sidebar-section">Management</div>
    <ul class="sidebar-nav">
        <li><a href="<?php echo BASE_URL; ?>/admin/adminusers.php"><span class="nav-icon"><i data-lucide="users" class="lucide"></i></span> Users</a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminannouncements.php"><span class="nav-icon"><i data-lucide="megaphone" class="lucide"></i></span> Announcements</a></li>
        <?php if ($isSuperAdmin): ?>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminrequests.php"><span class="nav-icon"><i data-lucide="inbox" class="lucide"></i></span> Requests<?php if ($pendingRequestCount > 0): ?> <span class="sidebar-badge"><?php echo $pendingRequestCount; ?></span><?php endif; ?></a></li>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminarchive.php"><span class="nav-icon"><i data-lucide="archive" class="lucide"></i></span> Archive</a></li>
        <?php endif; ?>
        <li><a href="<?php echo BASE_URL; ?>/admin/adminsettings.php" class="active"><span class="nav-icon"><i data-lucide="settings" class="lucide"></i></span> Settings</a></li>
    </ul>
    <div class="sidebar-footer">
        <div class="admin-avatar">
            <div class="avatar-circle"><i data-lucide="user" class="lucide" style="width:1.1rem;height:1.1rem;"></i></div>
            <div>
                <div class="avatar-name"><?php echo htmlspecialchars($adminName); ?></div>
                <div class="avatar-role"><?php echo htmlspecialchars($adminRole); ?></div>
            </div>
        </div>
        <a href="<?php echo BASE_URL; ?>/auth/auth.php?action=logout" class="logout-link">
            <i data-lucide="log-out" class="lucide" style="width:.9rem;height:.9rem;"></i> Log Out
        </a>
    </div>
</aside>
<button class="hamburger-btn" onclick="toggleSidebar()"><i data-lucide="menu" class="lucide"></i></button>
<div class="main-content">
    <div class="dash-wrapper">
        <div class="page-header animate">
            <div>
                <div class="section-label">Admin Panel</div>
                <h1>Site <em>Settings</em></h1>
                <p>Control site visibility, notifications, and your admin account.</p>
            </div>
        </div>
        <div class="settings-grid animate">
            <div class="settings-card">
                <h3><i data-lucide="cpu" class="lucide" style="width:1rem;height:1rem;color:var(--gold);"></i> System Status</h3>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">AI Recommendations</div>
                        <div class="setting-desc">
                            Powers the "Because You Explored" picks on the For You page.
                            <?php if ($aiActive): ?>
                                Running on real Gemini embeddings.
                            <?php else: ?>
                                No GEMINI_API_KEY found — using the local TF-IDF fallback (still works, just not AI-based).
                            <?php endif; ?>
                            <?php if ($aiEmbeddingModel): ?><code class="setting-model"><?php echo htmlspecialchars($aiEmbeddingModel); ?></code><?php endif; ?>
                        </div>
                    </div>
                    <span class="status-pill <?php echo $aiActive ? 'status-pill-on' : 'status-pill-off'; ?>">
                        <span class="status-pill-dot"></span><?php echo $aiActive ? 'Active' : 'Inactive'; ?>
                    </span>
                </div>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">AI Text Generation</div>
                        <div class="setting-desc">
                            Powers the Analytics dashboard's forecast, monthly summary, recommended actions, and
                            per-chart insights.
                            <?php if ($aiTextActive): ?>
                                Configured for <?php echo htmlspecialchars($aiTextProvider); ?>. A failed request's provider status is recorded in the server error log.
                            <?php else: ?>
                                <?php echo htmlspecialchars($aiTextIssue ?? "AI text generation is unavailable."); ?> The dashboard is using data-based fallbacks.
                            <?php endif; ?>
                            <?php if ($aiTextModel): ?><code class="setting-model"><?php echo htmlspecialchars($aiTextModel); ?></code><?php endif; ?>
                        </div>
                    </div>
                    <span class="status-pill <?php echo $aiTextActive ? 'status-pill-on' : 'status-pill-off'; ?>">
                        <span class="status-pill-dot"></span><?php echo $aiTextActive ? 'Configured' : 'Inactive'; ?>
                    </span>
                </div>
            </div>
            <div class="settings-card">
                <h3><i data-lucide="map-pin" class="lucide" style="width:1rem;height:1rem;color:var(--gold);"></i> Listing Addresses</h3>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">Exact addresses on every listing</div>
                        <div class="setting-desc">Shows each address as "Street, Brgy. Barangay, Malvar, Batangas": removes map codes like 24WC+8JR, zip codes and country names, and fills a missing street or barangay from the listing's map pin. <?php echo $addressHealth['not_standard'] || $addressHealth['missing_barangay'] ? '<strong>' . (int) $addressHealth['not_standard'] . ' of ' . (int) $addressHealth['total'] . ' need cleaning, ' . (int) $addressHealth['missing_barangay'] . ' have no barangay.</strong>' : 'All ' . (int) $addressHealth['total'] . ' active listings are in the standard format.'; ?>
                        <?php if ($addressHealth['outside']): ?>
                            <div style="margin-top:.5rem;color:#b42318;"><strong><?php echo count($addressHealth['outside']); ?> listing<?php echo count($addressHealth['outside']) === 1 ? ' has its' : 's have their'; ?> map pin outside Malvar</strong> (checked against the official town boundary). Open each one, move the pin to its real spot in Malvar, or archive it if the place is not in Malvar:
                                <ul style="margin:.35rem 0 0 1.1rem;padding:0;"><?php foreach ($addressHealth['outside'] as $item): ?><li><?php echo htmlspecialchars($item); ?></li><?php endforeach; ?></ul>
                            </div>
                        <?php else: ?>
                            <div style="margin-top:.5rem;color:#067647;">Every listing pin is inside the Municipality of Malvar.</div>
                        <?php endif; ?></div>
                    </div>
                    <form method="post" action="address_fix_actions.php" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Cleaning… (up to 2 min)';"><?php echo csrf_field(); ?><button type="submit" class="btn-primary"<?php echo $addressHealth['not_standard'] || $addressHealth['missing_barangay'] ? '' : ' disabled'; ?>>Clean up addresses</button></form>
                </div>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">Exact map pins</div>
                        <div class="setting-desc">Moves listings to their exact spot where the place is mapped on OpenStreetMap, and makes each destination's "Directions" button lead to the same point as its map pin. Each correction is applied once; if you move a pin yourself later, it is kept.
                            <?php if ($pinPlan['moves'] || $pinPlan['links']): ?>
                                <div style="margin-top:.5rem;"><strong>Ready to fix:</strong>
                                    <ul style="margin:.3rem 0 0 1.1rem;padding:0;">
                                        <?php foreach ($pinPlan['moves'] as $move): ?><li><?php echo htmlspecialchars($move['name']); ?>: move to the exact spot<?php echo $move['off_m'] !== null ? ' (now ' . number_format($move['off_m']) . ' m away)' : ''; ?></li><?php endforeach; ?>
                                        <?php if ($pinPlan['links']): ?><li><?php echo count($pinPlan['links']); ?> destination<?php echo count($pinPlan['links']) === 1 ? '' : 's'; ?> whose Directions button <?php echo count($pinPlan['links']) === 1 ? 'is' : 'are'; ?> missing or points somewhere else: <?php echo htmlspecialchars(implode(', ', array_column(array_slice($pinPlan['links'], 0, 8), 'name'))); ?><?php echo count($pinPlan['links']) > 8 ? ' and ' . (count($pinPlan['links']) - 8) . ' more' : ''; ?></li><?php endif; ?>
                                    </ul>
                                </div>
                            <?php else: ?>
                                <div style="margin-top:.5rem;color:#067647;">Verified pins and Directions buttons are all up to date.</div>
                            <?php endif; ?>
                            <?php if ($sharedPinGroups): ?>
                                <details style="margin-top:.5rem;"><summary><strong><?php echo array_sum(array_map('count', $sharedPinGroups)); ?> listings share a pin with other places</strong>, so their pin marks the area, not the building. Open each one and drag its pin onto the real spot.</summary>
                                    <ul style="margin:.3rem 0 0 1.1rem;padding:0;"><?php foreach ($sharedPinGroups as $group): ?><li><?php echo htmlspecialchars(implode(' · ', $group)); ?></li><?php endforeach; ?></ul>
                                </details>
                            <?php endif; ?>
                        </div>
                    </div>
                    <form method="post" action="pin_fix_actions.php" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Fixing…';"><?php echo csrf_field(); ?><button type="submit" class="btn-primary"<?php echo $pinPlan['moves'] || $pinPlan['links'] ? '' : ' disabled'; ?>>Fix map pins</button></form>
                </div>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">Map codes in descriptions</div>
                        <div class="setting-desc">Removes map codes such as 24WC+8JR and coordinates such as 14.0444, 121.1240 from descriptions and summaries, and rewrites the sentence ("situated at 24WC+8JR, Malvar" becomes "situated in Malvar"). The location stays on the map pin. New edits are cleaned automatically when saved.
                            <?php if ($codeListings): ?>
                                <div style="margin-top:.5rem;color:#b42318;"><strong><?php echo count($codeListings); ?> listing<?php echo count($codeListings) === 1 ? ' has' : 's have'; ?> map codes or coordinates in the text:</strong>
                                    <ul style="margin:.3rem 0 0 1.1rem;padding:0;"><?php foreach ($codeListings as $codeListing): ?><li><?php echo htmlspecialchars($codeListing['label'] . ': ' . $codeListing['name'] . ' (' . implode(' and ', $codeListing['fields']) . ')'); ?></li><?php endforeach; ?></ul>
                                </div>
                            <?php else: ?>
                                <div style="margin-top:.5rem;color:#067647;">No description or summary contains map codes or coordinates.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <form method="post" action="text_cleanup_actions.php" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Cleaning…';"><?php echo csrf_field(); ?><button type="submit" class="btn-primary"<?php echo $codeListings ? '' : ' disabled'; ?>>Remove map codes</button></form>
                </div>
            </div>
            <div class="settings-card">
                <h3><i data-lucide="globe" class="lucide" style="width:1rem;height:1rem;color:var(--gold);"></i> Site Visibility</h3>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">Maintenance Mode</div>
                        <div class="setting-desc">Redirect all visitors to a maintenance page</div>
                    </div>
                    <button class="toggle <?php echo $settings['maintenance_mode'] ? 'on' : ''; ?>" data-key="maintenance_mode" onclick="toggleSetting(this)"></button>
                </div>
            </div>
            <div class="settings-card">
                <h3><i data-lucide="bell" class="lucide" style="width:1rem;height:1rem;color:var(--gold);"></i> Notifications</h3>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">Email Alerts</div>
                        <div class="setting-desc">Receive admin notifications by email</div>
                    </div>
                    <button class="toggle <?php echo $settings['email_alerts'] ? 'on' : ''; ?>" data-key="email_alerts" onclick="toggleSetting(this)"></button>
                </div>
                <div class="setting-row">
                    <div class="setting-info">
                        <div class="setting-label">New Listing Submitted</div>
                        <div class="setting-desc">Alert when a new listing is pending</div>
                    </div>
                    <button class="toggle <?php echo $settings['new_listing_alert'] ? 'on' : ''; ?>" data-key="new_listing_alert" onclick="toggleSetting(this)"></button>
                </div>
            </div>
            <div class="settings-card">
                <h3><i data-lucide="user-cog" class="lucide" style="width:1rem;height:1rem;color:var(--gold);"></i> Admin Account</h3>
                <form id="accountForm" action="<?php echo BASE_URL; ?>/admin/settings_actions.php" method="POST">
                    <input type="hidden" name="action" value="update_account">
                    <?php echo csrf_field(); ?>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label">Display Name</label>
                        <input class="form-input" type="text" name="display_name" value="<?php echo htmlspecialchars($displayName); ?>" placeholder="Display Name" required>
                    </div>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label">Email</label>
                        <input class="form-input" type="email" name="email" value="" placeholder="<?php echo htmlspecialchars($maskedEmail); ?>">
                        <p class="field-hint">Current email, hidden for privacy. Type a new address only if you want to change it — doing so needs approval from the current one first.</p>
                    </div>
                    <div style="display:flex; gap:10px; margin-top:4px; flex-wrap:wrap;">
                        <button type="submit" class="btn-primary"><i data-lucide="check" class="lucide" style="width:.85rem;height:.85rem;"></i> Save Changes</button>
                        <button type="button" class="btn-ghost" onclick="openChangePasswordModal()"><i data-lucide="key-round" class="lucide" style="width:.85rem;height:.85rem;"></i> Change Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<div class="modal-overlay" id="changePasswordModal" onclick="closeModalOutside(event, 'changePasswordModal')">
    <div class="modal-card">
        <button class="modal-close" onclick="closeModal('changePasswordModal')"><i data-lucide="x" class="lucide"></i></button>
        <div class="modal-title">Change Password</div>
        <div class="modal-sub">Confirm your current password to request a change. You'll choose the new one after approving it by email.</div>
        <form id="changePasswordForm" onsubmit="return submitChangePassword(event)">
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label">Current Password</label>
                <input class="form-input" type="password" name="current_password" required autocomplete="current-password">
            </div>
            <div style="display:flex; gap:10px;">
                <button type="submit" class="btn-primary" style="flex:1"><i data-lucide="mail" class="lucide" style="width:.85rem;height:.85rem;"></i> Send Approval Email</button>
                <button type="button" class="btn-ghost" onclick="closeModal('changePasswordModal')">Cancel</button>
            </div>
        </form>
        <div id="changePasswordPending" hidden style="text-align:center; padding:8px 0;">
            <i data-lucide="mail-check" class="lucide" style="width:2.5rem;height:2.5rem;margin-bottom:10px;"></i>
            <div class="modal-title" style="margin-bottom:6px;">Check Your Email</div>
            <div class="modal-sub" id="changePasswordPendingMsg" style="margin-bottom:18px;"></div>
            <button type="button" class="btn-primary" onclick="closeModal('changePasswordModal')" style="width:100%;">Got It</button>
        </div>
    </div>
</div>
<div class="toast" id="toast"></div>
<script src="../assets/js/admin-sidebar-collapse.js"></script>

<script src="../assets/js/admin-notifications.js"></script>
<script src="../assets/js/adminsettings.js"></script>
<script>
initSidebarCollapse();
const KT_CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;
<?php if ($flashMessage): ?>
showToast(<?php echo json_encode($flashMessage); ?>);
<?php endif; ?>
</script>

    <script src="../assets/js/admin-filter-state.js"></script>

</body>
</html>
