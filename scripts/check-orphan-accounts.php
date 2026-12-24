<?php
/**
 * Command line only, READ ONLY: accounts and resident profiles that do not match up.
 *   php scripts/check-orphan-accounts.php
 * Prints ids and states, never names, addresses or hashes. See docs/AUTHENTICATION.md.
 */
if (PHP_SAPI !== 'cli') exit(1);
$app = __DIR__ . '/../app/vanvo';
require $app . '/config/config.php';
require $app . '/config/Database.php';

$db = new Database();
$db->query("SELECT u.id, u.reset_required, u.must_change_password, u.email IS NULL AS no_email FROM users u
            WHERE u.role = 'resident' AND NOT EXISTS (SELECT 1 FROM residents r WHERE r.user_id = u.id) ORDER BY u.id");
$orphans = $db->resultSet();
echo "Resident accounts without a resident profile: " . count($orphans) . "\n";
foreach ($orphans as $o) {
    $state = $o->reset_required ? 'cannot log in (reset required)' : ($o->must_change_password ? 'temporary password issued' : 'can log in, sees no resident data');
    echo "  user {$o->id}: $state" . ($o->no_email ? ', no e-mail' : '') . "\n";
}

$db->query("SELECT r.id, r.user_id, u.role FROM residents r LEFT JOIN users u ON u.id = r.user_id
            WHERE u.id IS NULL OR u.role <> 'resident' ORDER BY r.id");
$profiles = $db->resultSet();
echo "Resident profiles without a resident account: " . count($profiles) . "\n";
foreach ($profiles as $p) {
    echo "  resident {$p->id}: " . ($p->role === null ? 'no account' : "linked to {$p->role} user {$p->user_id}") . "\n";
}
