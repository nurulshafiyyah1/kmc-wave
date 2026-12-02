<?php
require_once 'db.php';
require_once 'storage.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found.\n";
    exit;
}
$esignReminderToken = trim((string) (getenv('ESIGN_REMINDER_TOKEN') ?: ''));
if ($esignReminderToken === '') {
    http_response_code(500);
    echo "Misconfigured: ESIGN_REMINDER_TOKEN is not set on the server.\n";
    exit;
}
define('ESIGN_REMINDER_TOKEN', $esignReminderToken);
define('ESIGN_REMINDER_MONTH', 12);
define('ESIGN_REMINDER_DAY', 31);
define('ESIGN_REMINDER_HOUR', 23);
define('ESIGN_REMINDER_MINUTE', 30);
define('ESIGN_CATCHUP_MONTH', 1);
define('ESIGN_CATCHUP_DAY', 2);
$args = array_slice($argv, 1);
$token = $args[0] ?? null;
$force = in_array('force', $args, true);
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(ESIGN_REMINDER_TOKEN, (string) $token)) {
    http_response_code(403);
    echo "Forbidden: invalid token.\n";
    exit;
}
$now = time();
$month = (int) date('n', $now);
$day   = (int) date('j', $now);
$hour  = (int) date('G', $now);
$minute = (int) date('i', $now);
$isMainWindow = ($month === ESIGN_REMINDER_MONTH
    && $day === ESIGN_REMINDER_DAY
    && $hour === ESIGN_REMINDER_HOUR
    && $minute === ESIGN_REMINDER_MINUTE);
$isCatchUpWindow = ($month === ESIGN_CATCHUP_MONTH
    && $day <= ESIGN_CATCHUP_DAY);
if (!$force && !$isMainWindow && !$isCatchUpWindow) {
    echo 'Not the scheduled window (' . date('Y-m-d H:i:s') . "). Nothing done.\n";
    exit;
}
$year = (int) date('Y', $now);
if ($isCatchUpWindow && !$isMainWindow) {
    $year--;
    echo 'Catch-up run for ' . $year . " (missed window).\n";
}
$sent = sendEsignRenewalReminders($year, $force);
echo sprintf(
    "eSign reminder run for %d: %d email(s) processed (%d sent, %d failed, %d already reminded).\n",
    $year,
    $sent['total'],
    $sent['sent'],
    $sent['failed'],
    $sent['skipped']
);
exit;
function sendEsignRenewalReminders($year, $force = false)
{
    $pdo = getDB();
    ensureEsignReminderTable($pdo);
    $alreadySent = $force ? [] : remindedUserIdsThisYear($pdo, (int) $year);
    $stmt = $pdo->prepare(
        "SELECT u.id AS user_id, u.full_name, u.email,
                e.id AS employee_id, COALESCE(e.staff_id, u.staff_id) AS staff_id,
                e.esign_data, e.signature_ref, e.initials_text, e.initials_font
          FROM users u
          LEFT JOIN employees e ON e.user_id = u.id
          WHERE u.email IS NOT NULL AND u.email <> ''
            AND (u.status = 'active' OR u.status IS NULL)
            AND u.role IN ('admin', 'staff')
          ORDER BY u.id"
    );
    $stmt->execute();
    $users = $stmt->fetchAll();
    $subject = 'Action Required: Renew Your eSign & Initial by 31 December';
    $stats = ['total' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    foreach ($users as $user) {
        $userId = (int) $user['user_id'];
        if (in_array($userId, $alreadySent, true)) {
            $stats['skipped']++;
            continue;
        }
        $stats['total']++;
        $name = trim($user['full_name'] ?: 'Employee');
        $body = esignRenewalMessage($name, $year);
        $link = esignRenewalLink();
        $html = emailBodyTemplate(
            'eSign & Initial Renewal Reminder',
            $body,
            $link,
            'Renew My eSign & Initial'
        );
        queueEmail($user['email'], $subject, $body, $name);
        if (sendHtmlEmail($user['email'], $subject, $html, 'KMC Employee System')) {
            $stats['sent']++;
            $pdo->prepare(
                "UPDATE email_notifications SET status = 'sent', sent_at = NOW()
                  WHERE recipient_email = ? AND subject = ?
                  ORDER BY id DESC LIMIT 1"
            )->execute([normalizeEmail($user['email']), $subject]);
        } else {
            $stats['failed']++;
            $pdo->prepare(
                "UPDATE email_notifications SET status = 'failed', error_message = 'mail() returned false'
                  WHERE recipient_email = ? AND subject = ?
                  ORDER BY id DESC LIMIT 1"
            )->execute([normalizeEmail($user['email']), $subject]);
        }
        logEsignReminder($pdo, $user);
    }
    return $stats;
}
function esignRenewalMessage($name, $year)
{
    return implode("\n", [
        "Dear {$name},",
        '',
        'This is a reminder that your eSign and initials registered in the',
        'KMC Employee Management System expire at the end of this year.',
        '',
        'Please log in and renew them before 31 December ' . $year . ' so your',
        'documents and submissions are not held up in January.',
        '',
        'How to renew:',
        '1. Log in to the KMC Employee Management System.',
        '2. Go to Employee Management > eSign & Initial.',
        '3. Draw your signature, confirm your initials, and click',
        '   "Save".',
        '',
        'This reminder is sent automatically every year on 31 December at 11:30 PM.',
        '',
        'Thank you.',
        'Employee Management System',
        'Kedah Medical Centre (KMC)'
    ]);
}
function esignRenewalLink()
{
    $base = getenv('APP_BASE_URL') ?: 'http://localhost';
    return rtrim($base, '/') . '/ems_sign.php';
}
function ensureEsignReminderTable($pdo)
{

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS esign_reminder_log (
            id INT NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            employee_id INT NULL DEFAULT NULL,
            staff_id VARCHAR(50) NULL DEFAULT NULL,
            full_name VARCHAR(255) NULL DEFAULT NULL,
            email VARCHAR(254) NULL DEFAULT NULL,
            esign_data MEDIUMTEXT NULL,
            signature_ref VARCHAR(50) NULL DEFAULT NULL,
            initials_text VARCHAR(10) NULL DEFAULT NULL,
            initials_font VARCHAR(255) NULL DEFAULT NULL,
            triggered_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_id (user_id),
            KEY idx_staff_id (staff_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function remindedUserIdsThisYear($pdo, $year)
{
    $stmt = $pdo->prepare(
        'SELECT DISTINCT user_id FROM esign_reminder_log
          WHERE triggered_at >= ? AND triggered_at < ?'
    );
    $stmt->execute([
        $year . '-01-01 00:00:00',
        ($year + 1) . '-01-01 00:00:00',
    ]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function logEsignReminder($pdo, array $user)
{
    try {
        $pdo->prepare(
            'INSERT INTO esign_reminder_log
                (user_id, employee_id, staff_id, full_name, email,
                 esign_data, signature_ref, initials_text, initials_font, triggered_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([
            (int) $user['user_id'],
            $user['employee_id'] !== null ? (int) $user['employee_id'] : null,
            $user['staff_id'] !== null ? $user['staff_id'] : null,
            $user['full_name'] !== null ? $user['full_name'] : null,
            $user['email'] !== null ? $user['email'] : null,
            $user['esign_data'] !== null ? $user['esign_data'] : null,
            $user['signature_ref'] !== null ? $user['signature_ref'] : null,
            $user['initials_text'] !== null ? $user['initials_text'] : null,
            $user['initials_font'] !== null ? $user['initials_font'] : null,
        ]);
    } catch (Throwable $e) {
        error_log('[esign] could not write reminder log: ' . $e->getMessage());
    }
}