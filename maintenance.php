<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found.\n";
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/security.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
$started = time();
$results = [];
$results['login_attempts'] = purgeOldLoginAttempts();
try {
    $results['password_resets'] = purgeExpiredPasswordResets();
} catch (Throwable $e) {
    $results['password_resets'] = false;
    error_log('[maintenance] could not purge expired resets: ' . $e->getMessage());
}
foreach ($results as $table => $ok) {
    echo sprintf("%-18s %s\n", $table, $ok ? 'pruned' : 'skipped (no change or table unavailable)');
}
echo 'Finished in ' . (time() - $started) . "s at " . date('Y-m-d H:i:s') . "\n";
exit;

