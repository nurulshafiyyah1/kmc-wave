<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
requireAdmin();
date_default_timezone_set('Asia/Kuala_Lumpur');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin_employees.php');
    exit;
}
requireCsrf();

$pdo = getDB();
$userId = (int) ($_POST['user_id'] ?? 0);
$newStatus = (string) ($_POST['status'] ?? '');
$back = '/admin_employees.php';
$requested = (string) ($_POST['redirect'] ?? '');
if (
    $requested !== ''
    && !str_contains($requested, "\r")
    && !str_contains($requested, "\n")
    && (strpos($requested, '/admin_employees.php') === 0 || strpos($requested, '/admin.php') === 0)
) {
    $back = $requested;
}

$notice = '';
$noticeType = 'success';

if ($userId < 1 || !in_array($newStatus, ['active', 'inactive'], true)) {
    $notice = 'That request could not be understood.';
    $noticeType = 'error';
} else {
    $stmt = $pdo->prepare('SELECT id, username, full_name, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $target = $stmt->fetch();

    if (!$target) {
        $notice = 'That user no longer exists.';
        $noticeType = 'error';
    } elseif ($target['status'] === $newStatus) {
        $notice = 'No change — ' . $target['username'] . ' is already ' . $newStatus . '.';
        $noticeType = 'error';
    } elseif ($userId === (int) ($_SESSION['user_id'] ?? 0)) {
        $notice = 'You cannot change your own account status.';
        $noticeType = 'error';
    } elseif ($newStatus === 'inactive' && $target['role'] === 'admin') {
        $activeAdmins = (int) $pdo->query(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'"
        )->fetchColumn();
        if ($activeAdmins <= 1) {
            $notice = 'This is the only active administrator. Promote another admin before deactivating this one.';
            $noticeType = 'error';
        }
    }

    if ($notice === '') {
        $update = $pdo->prepare('UPDATE users SET status = ? WHERE id = ?');
        $update->execute([$newStatus, $userId]);

        if ($newStatus === 'inactive') {
            try {
                $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$userId]);
            } catch (Throwable $e) {
                error_log('[admin] could not clear sessions for user ' . $userId . ': ' . $e->getMessage());
            }
        }

        $name = $target['full_name'] ?: $target['username'];
        $notice = $newStatus === 'active'
            ? $name . ' is now active and can sign in again.'
            : $name . ' is now inactive. Their sign-in is blocked and their record is kept for the record.';
    }
}

$fragment = '';
$hashPos = strpos($back, '#');
if ($hashPos !== false) {
    $fragment = substr($back, $hashPos);
    $back = substr($back, 0, $hashPos);
}
$separator = strpos($back, '?') === false ? '?' : '&';
$back .= $separator . 'msg=' . urlencode($notice) . '&type=' . urlencode($noticeType) . $fragment;

header('Location: ' . $back);
exit;

