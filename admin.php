<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}
$pdo = getDB();
try {
    $cols = $pdo->query("SHOW COLUMNS FROM feedback")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('name', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN name VARCHAR(255) NULL AFTER employee_id");
    }
    if (!in_array('email', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN email VARCHAR(254) NULL AFTER name");
    }
    if (!in_array('admin_reply', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN admin_reply TEXT NULL, ADD COLUMN replied_at TIMESTAMP NULL, ADD COLUMN replied_by INT NULL");
    }
} catch (Throwable $e) {}
$errors = [];
$accountFilter = in_array($_GET['accounts'] ?? '', ['active', 'inactive'], true) ? $_GET['accounts'] : '';
$accountMsg = $accountMsg ?? '';
$accountMsgType = $accountMsgType ?? 'success';
function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function fmtDate($value)
{
    if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? h($value) : date('M d, Y g:i A', $ts);
}
function runCount($pdo, $sql, $params = [])
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}
function fetchRows($pdo, $sql, $params = [])
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return false;
    }
}
function renderStatusBadge($status)
{
    if ($status === 'active') {
        return '<span class="status in">Active</span>';
    }
    if ($status === 'inactive') {
        return '<span class="status out">Inactive</span>';
    }
    return '<span class="status">' . h($status) . '</span>';
}
function renderRoleBadge($role)
{
    $class = ($role === 'admin') ? 'admin' : 'staff';
    return '<span class="role-badge ' . $class . '">' . h($role) . '</span>';
}
function buildEmpUrl($page)
{
    $params = [];
    if ($empSearch) $params['emp_search'] = $empSearch;
    if ($empDate) $params['emp_date'] = $empDate;
    if ($empStaffId) $params['emp_staff_id'] = $empStaffId;
    $params['emp_page'] = $page;
    return '?' . http_build_query($params);
}
function buildAttUrl($page)
{
    $params = [];
    if ($attSearch) $params['att_search'] = $attSearch;
    if ($attDateFrom) $params['att_date_from'] = $attDateFrom;
    if ($attDateTo) $params['att_date_to'] = $attDateTo;
    $params['att_page'] = $page;
    return '?' . http_build_query($params);
}
function buildLogUrl($page) {
    $params = $_GET;
    $params['log_page'] = $page;
    return '?' . http_build_query($params) . '#activity-log-title';
}
function formatActivityAction($action) {
    $map = [
        'clock_in' => 'Clock In',
        'clock_out' => 'Clock Out',
        'login' => 'Login',
        'logout' => 'Logout',
        'submit_form' => 'Submit Form',
        'upload_profile_picture' => 'Upload Profile Picture',
        'remove_profile_picture' => 'Remove Profile Picture',
        'submit_feedback' => 'Submit Feedback',
        'feedback_reply' => 'Feedback Reply',
    ];
    return $map[$action] ?? ucwords(str_replace(['_', '-'], ' ', (string) $action));
}
function renderRating($score)
{
    $score = (int) $score;
    if ($score < 1 || $score > 5) {
        return '—';
    }
    $filled = str_repeat('&#9733;', $score);
    $empty = str_repeat('&#9734;', 5 - $score);
    return '<span class="rating-stars">' . $filled . $empty . '</span>';
}
$registeredUsers   = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$inactiveUsers    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'inactive'")->fetchColumn();
$activeUserCount  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
$activeEmployees   = (int)$pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn();
$todayAttendance   = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE clock_date = CURDATE()")->fetchColumn();
$feedbackSubmissions = (int)$pdo->query('SELECT COUNT(*) FROM feedback')->fetchColumn();
$oneMonthAgo = date('Y-m-d', strtotime('-30 days'));
// Handle unlock login
$unlockMsg = '';
$unlockMsgType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unlock_login'])) {
    if (function_exists('requireCsrf')) { @requireCsrf(); }
    $unlockUser = trim($_POST['unlock_username'] ?? '');
    if ($unlockUser === '') {
        $unlockMsg = 'Please enter a username.';
        $unlockMsgType = 'error';
    } else {
        try {
            require_once __DIR__ . '/security.php';
$pdo = getDB();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $uid = (int) ($_POST['user_id'] ?? 0);
    $eid = (int) ($_POST['employee_id'] ?? 0);
    if ($uid > 0 && $uid !== (int)($_SESSION['user_id'] ?? 0)) {
        try {
            $pdo->prepare('DELETE FROM employees WHERE user_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        } catch (Throwable $e) {}
    } elseif ($eid > 0) {
        try {
            $pdo->prepare('DELETE FROM employees WHERE id = ?')->execute([$eid]);
        } catch (Throwable $e) {}
    }
    header('Location: admin.php#accounts');
    exit;
}
            ensureSecurityTables($pdo);
            $key = mb_substr(mb_strtolower(trim($unlockUser)), 0, 191);
            $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE username = ? AND success = 0');
            $stmt->execute([$key]);
            $unlockMsg = 'Login attempts cleared for "' . htmlspecialchars($unlockUser) . '".';
            $unlockMsgType = 'ok';
        } catch (Throwable $e) {
            $unlockMsg = 'Failed to unlock.';
            $unlockMsgType = 'error';
        }
    }
}
if (!isset($feedbackMsg)) {
    $feedbackMsg = $_SESSION['feedback_msg'] ?? '';
    $feedbackMsgType = $_SESSION['feedback_msg_type'] ?? 'ok';
    unset($_SESSION['feedback_msg'], $_SESSION['feedback_msg_type']);
}
// Handle delete feedback reply
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_feedback_reply'])) {
    $feedbackId = (int) ($_POST['feedback_id'] ?? 0);
    if ($feedbackId > 0) {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM feedback LIKE 'admin_reply'")->fetch();
            if ($check) {
                $stmt = $pdo->prepare('UPDATE feedback SET admin_reply = NULL, replied_at = NULL, replied_by = NULL WHERE id = ?');
                $stmt->execute([$feedbackId]);
                $_SESSION['feedback_msg'] = 'Reply deleted successfully.';
                $_SESSION['feedback_msg_type'] = 'ok';
            }
        } catch (Throwable $e) {
            $_SESSION['feedback_msg'] = 'Failed to delete reply.';
            $_SESSION['feedback_msg_type'] = 'error';
        }
    }
    header('Location: admin.php#feedback');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_feedback'])) {
    $feedbackId = (int) ($_POST['feedback_id'] ?? 0);
    $reply = trim($_POST['admin_reply'] ?? '');
    if ($feedbackId <= 0) {
        $_SESSION['feedback_msg'] = 'Invalid feedback ID.';
        $_SESSION['feedback_msg_type'] = 'error';
        header('Location: admin.php#feedback');
        exit;
    } elseif ($reply === '') {
        $_SESSION['feedback_msg'] = 'Reply cannot be empty.';
        $_SESSION['feedback_msg_type'] = 'error';
        header('Location: admin.php#feedback');
        exit;
    } elseif (strlen($reply) > 2000) {
        $_SESSION['feedback_msg'] = 'Reply cannot exceed 2,000 characters.';
        $_SESSION['feedback_msg_type'] = 'error';
        header('Location: admin.php#feedback');
        exit;
    } else {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM feedback LIKE 'admin_reply'")->fetch();
            if (!$check) {
                $pdo->exec("ALTER TABLE feedback ADD COLUMN admin_reply TEXT NULL, ADD COLUMN replied_at TIMESTAMP NULL, ADD COLUMN replied_by INT NULL");
            }
            $stmt = $pdo->prepare('UPDATE feedback SET admin_reply = ?, replied_at = NOW(), replied_by = ? WHERE id = ?');
            $stmt->execute([$reply, $_SESSION['user_id'], $feedbackId]);
            if (function_exists('logActivity')) { logActivity($pdo, 'feedback_reply', 'Replied to feedback #' . $feedbackId); }
            // Trace recipient email even if user was not logged in
            $emailSent = false;
            $mailError = '';
            $recipientEmail = '';
            $recipientName = '';
            try {
                // Always get the direct email from the feedback form first (as submitted)
                $fbDirectStmt = $pdo->prepare('SELECT id, employee_id, name, email FROM feedback WHERE id = ? LIMIT 1');
                $fbDirectStmt->execute([$feedbackId]);
                $fbDirect = $fbDirectStmt->fetch();
                if ($fbDirect) {
                    if (!empty($fbDirect['email']) && filter_var(trim($fbDirect['email']), FILTER_VALIDATE_EMAIL)) {
                        $recipientEmail = trim($fbDirect['email']);
                    }
                    if (!empty($fbDirect['name'])) {
                        $recipientName = trim($fbDirect['name']);
                    }
                    // Also trace via linked accounts if no direct email/name found
                    if (($recipientEmail === '' || $recipientName === '') && !empty($fbDirect['employee_id'])) {
                        $fbStmt = $pdo->prepare('
                            SELECT f.id, f.employee_id, f.name AS direct_name, f.email AS direct_email,
                                   e.user_id, e.email AS emp_email, e.full_name AS emp_name,
                                   u.email AS user_email, u.full_name AS user_name
                            FROM feedback f
                            LEFT JOIN employees e ON e.id = f.employee_id
                            LEFT JOIN users u ON u.id = e.user_id
                            WHERE f.id = ?
                        ');
                        $fbStmt->execute([$feedbackId]);
                        $fbUser = $fbStmt->fetch();
                        if ($fbUser) {
                            if ($recipientEmail === '' && !empty($fbUser['direct_email']) && filter_var(trim($fbUser['direct_email']), FILTER_VALIDATE_EMAIL)) {
                                $recipientEmail = trim($fbUser['direct_email']);
                            } elseif ($recipientEmail === '' && !empty($fbUser['user_email']) && filter_var(trim($fbUser['user_email']), FILTER_VALIDATE_EMAIL)) {
                                $recipientEmail = trim($fbUser['user_email']);
                            } elseif ($recipientEmail === '' && !empty($fbUser['emp_email']) && filter_var(trim($fbUser['emp_email']), FILTER_VALIDATE_EMAIL)) {
                                $recipientEmail = trim($fbUser['emp_email']);
                            }
                            if ($recipientName === '' && !empty($fbUser['direct_name'])) {
                                $recipientName = trim($fbUser['direct_name']);
                            } elseif ($recipientName === '' && !empty($fbUser['emp_name'])) {
                                $recipientName = trim($fbUser['emp_name']);
                            } elseif ($recipientName === '' && !empty($fbUser['user_name'])) {
                                $recipientName = trim($fbUser['user_name']);
                            }
                        }
                    }
                } else {
                    // Fallback if direct lookup failed
                    $fbStmt = $pdo->prepare('
                        SELECT f.id, f.employee_id, f.name AS direct_name, f.email AS direct_email,
                               e.user_id, e.email AS emp_email, e.full_name AS emp_name,
                               u.email AS user_email, u.full_name AS user_name
                        FROM feedback f
                        LEFT JOIN employees e ON e.id = f.employee_id
                        LEFT JOIN users u ON u.id = e.user_id
                        WHERE f.id = ?
                    ');
                    $fbStmt->execute([$feedbackId]);
                    $fbUser = $fbStmt->fetch();
                    if ($fbUser) {
                        if (!empty($fbUser['direct_email']) && filter_var(trim($fbUser['direct_email']), FILTER_VALIDATE_EMAIL)) {
                            $recipientEmail = trim($fbUser['direct_email']);
                        } elseif (!empty($fbUser['user_email']) && filter_var(trim($fbUser['user_email']), FILTER_VALIDATE_EMAIL)) {
                            $recipientEmail = trim($fbUser['user_email']);
                        } elseif (!empty($fbUser['emp_email']) && filter_var(trim($fbUser['emp_email']), FILTER_VALIDATE_EMAIL)) {
                            $recipientEmail = trim($fbUser['emp_email']);
                        }
                        if (!empty($fbUser['direct_name'])) {
                            $recipientName = trim($fbUser['direct_name']);
                        } elseif (!empty($fbUser['emp_name'])) {
                            $recipientName = trim($fbUser['emp_name']);
                        } elseif (!empty($fbUser['user_name'])) {
                            $recipientName = trim($fbUser['user_name']);
                        }
                    }
                }
                if ($recipientName === '') {
                    $recipientName = 'Valued User';
                }
                // Final safety check - pull from direct feedback table again
                if ($recipientEmail === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                    try {
                        $fbEmailStmt = $pdo->prepare('SELECT email, name FROM feedback WHERE id = ? LIMIT 1');
                        $fbEmailStmt->execute([$feedbackId]);
                        $fbEmailRow = $fbEmailStmt->fetch();
                        if ($fbEmailRow) {
                            if (!empty($fbEmailRow['email']) && filter_var(trim($fbEmailRow['email']), FILTER_VALIDATE_EMAIL)) {
                                $recipientEmail = trim($fbEmailRow['email']);
                            }
                            if (($recipientName === '' || $recipientName === 'Valued User') && !empty($fbEmailRow['name'])) {
                                $recipientName = trim($fbEmailRow['name']);
                            }
                        }
                    } catch (Throwable $e2) {}
                }
                if ($recipientEmail !== '' && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                    if (!function_exists('configuredMailer')) {
                        @require_once __DIR__ . '/email-settings/app/mailer.php';
                    }
                    if (function_exists('configuredMailer')) {
                        $m = @configuredMailer();
                        if ($m && is_object($m)) {
                            if (method_exists($m, 'clearAddresses')) { @$m->clearAddresses(); }
                            if (method_exists($m, 'addAddress')) { @$m->addAddress($recipientEmail, $recipientName); }
                            $m->Subject = 'Reply to Your Feedback - Kedah Medical Centre';
                            if (method_exists($m, 'isHTML')) { $m->isHTML(true); }
                            $replySafe = htmlspecialchars($reply, ENT_QUOTES, 'UTF-8');
                            $nameSafe = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
                            $m->Body = '<h2>Response to Your Feedback</h2>'
                                . '<p>Dear ' . $nameSafe . ',</p>'
                                . '<p>Thank you for submitting feedback to Kedah Medical Centre.</p>'
                                . '<p><strong>Admin / Management Reply:</strong></p>'
                                . '<div style="background:#f5f7fa;padding:15px;border-left:4px solid #007bff;border-radius:4px;margin:15px 0;">'
                                . nl2br($replySafe)
                                . '</div>'
                                . '<p>Best regards,<br><strong>Kedah Medical Centre Team</strong></p>';
                            $m->AltBody = "Response to Your Feedback\n\nDear {$recipientName},\n\nThank you for submitting feedback to Kedah Medical Centre.\n\nAdmin Reply:\n" . $reply . "\n\nBest regards,\nKedah Medical Centre Team";
                            if (method_exists($m, 'send')) {
                                try {
                                    $m->send();
                                    $emailSent = true;
                                } catch (Throwable $sendEx) {
                                    $mailError = $sendEx->getMessage();
                                    @error_log('Feedback reply email send exception: ' . $mailError);
                                    $emailSent = false;
                                }
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                $mailError = $e->getMessage();
                @error_log('Feedback reply email failed: ' . $mailError);
            }
            if ($emailSent) {
                $_SESSION['feedback_msg'] = 'Reply submitted successfully.';
                $_SESSION['feedback_msg_type'] = 'ok';
            } elseif ($recipientEmail !== '' && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['feedback_msg'] = 'Reply saved, but could not send the email to ' . htmlspecialchars($recipientEmail) . '.';
                $_SESSION['feedback_msg_type'] = 'error';
            } elseif ($recipientEmail !== '') {
                $_SESSION['feedback_msg'] = 'Reply saved, but the email address provided is invalid.';
                $_SESSION['feedback_msg_type'] = 'error';
            } else {
                $_SESSION['feedback_msg'] = 'Reply saved successfully.';
                $_SESSION['feedback_msg_type'] = 'ok';
            }
            header('Location: admin.php#feedback');
            exit;
        } catch (PDOException $e) {
            $_SESSION['feedback_msg'] = 'Failed to submit reply.';
            $_SESSION['feedback_msg_type'] = 'error';
            header('Location: admin.php#feedback');
            exit;
        }
    }
}
$recentUsers = fetchRows(
    $pdo,
    'SELECT id, username, full_name, role, status, last_login, created_at FROM users ORDER BY created_at DESC LIMIT 10',
    []
);
if ($recentUsers === false) {
    $recentUsers = [];
    $errors[] = 'Account activity could not be loaded.';
}
$employeesList = [];
try {
    $employeesList = fetchRows($pdo, 'SELECT e.id, e.full_name, e.staff_id, e.email, e.phone, e.created_at, u.username FROM employees e LEFT JOIN users u ON u.id = e.user_id ORDER BY e.created_at DESC LIMIT 10');
    if ($employeesList === false) { $employeesList = []; }
} catch (Exception $e) { $employeesList = []; } catch (Throwable $e) { $employeesList = []; }
$empSearch = $_GET['emp_search'] ?? '';
$empDate = $_GET['emp_date'] ?? '';
$empStaffId = $_GET['emp_staff_id'] ?? '';
$empPage = max(1, (int) ($_GET['emp_page'] ?? 1));
$empPerPage = 10;
$empOffset = ($empPage - 1) * $empPerPage;
$empWhere = ['e.created_at >= :date0', "e.full_name NOT LIKE '%test%'", "e.full_name NOT LIKE '%Test%'", "e.full_name NOT LIKE '%TEST%'", "e.staff_id NOT LIKE '%test%'", "e.staff_id NOT LIKE '%Test%'", "e.staff_id NOT LIKE '%TEST%'"];
$empParams = [':date0' => $oneMonthAgo];
$paramIndex = 1;
if ($empSearch) {
    $empWhere[] = '(e.full_name LIKE :search' . $paramIndex . ' OR e.staff_id LIKE :search' . ($paramIndex + 1) . ')';
    $searchTerm = "%$empSearch%";
    $empParams[':search' . $paramIndex] = $searchTerm;
    $empParams[':search' . ($paramIndex + 1)] = $searchTerm;
    $paramIndex += 2;
}
if ($empDate) {
    $empWhere[] = 'DATE(e.created_at) = :date' . $paramIndex;
    $empParams[':date' . $paramIndex] = $empDate;
    $paramIndex++;
}
if ($empStaffId) {
    $empWhere[] = 'e.staff_id LIKE :staff' . $paramIndex;
    $empParams[':staff' . $paramIndex] = "%$empStaffId%";
    $paramIndex++;
}
$empWhereSql = 'WHERE ' . implode(' AND ', $empWhere);
$empTotal = runCount($pdo, "SELECT COUNT(*) FROM employees e $empWhereSql", $empParams);
$stmt = $pdo->prepare(
    "SELECT e.id, e.user_id, e.full_name, e.staff_id, e.department, e.position, e.created_at FROM employees e $empWhereSql ORDER BY e.created_at DESC LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $empPerPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $empOffset, PDO::PARAM_INT);
foreach ($empParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$recentEmployees = $stmt->fetchAll();
if ($recentEmployees === false) {
    $recentEmployees = [];
    $errors[] = 'Recent employee submissions could not be loaded.';
}
$attSearch = $_GET['att_search'] ?? '';
$attDateFrom = $_GET['att_date_from'] ?? '';
$attDateTo = $_GET['att_date_to'] ?? '';
$attendancePage = max(1, (int) ($_GET['att_page'] ?? 1));
$attendancePerPage = 10;
$attendanceOffset = ($attendancePage - 1) * $attendancePerPage;
$attWhere = ['a.clock_date >= :date0'];
$attParams = [':date0' => $oneMonthAgo];
$paramIndex = 1;
if ($attSearch) {
    $attWhere[] = '(COALESCE(e.full_name, u.full_name) LIKE :search' . $paramIndex . ' OR COALESCE(e.staff_id, u.staff_id) LIKE :search' . ($paramIndex + 1) . ')';
    $searchTerm = "%$attSearch%";
    $attParams[':search' . $paramIndex] = $searchTerm;
    $attParams[':search' . ($paramIndex + 1)] = $searchTerm;
    $paramIndex += 2;
}
if ($attDateFrom) {
    $attWhere[] = 'a.clock_date >= :date' . $paramIndex;
    $attParams[':date' . $paramIndex] = $attDateFrom;
    $paramIndex++;
}
if ($attDateTo) {
    $attWhere[] = 'a.clock_date <= :date' . $paramIndex;
    $attParams[':date' . $paramIndex] = $attDateTo;
    $paramIndex++;
}
$attWhereSql = 'WHERE 1=1';
$attParams = [];
$attendanceTotal = (int)$pdo->query('SELECT COUNT(*) FROM attendance')->fetchColumn();
$attendanceList = [];
try {
    $stmtAtt = $pdo->query("SELECT a.clock_date, a.clock_in_time, a.clock_out_time, a.status, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id FROM attendance a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN employees e ON e.user_id = u.id ORDER BY a.clock_date DESC, a.clock_in_time DESC LIMIT 10");
    $attendanceList = $stmtAtt->fetchAll();
} catch (Exception $e) {
    $attendanceList = [];
} catch (Throwable $e) {
    $attendanceList = [];
}
$stmt = $pdo->prepare(
    "SELECT a.clock_date, a.clock_in_time, a.clock_out_time, a.status,
           COALESCE(e.full_name, u.full_name) AS full_name,
           COALESCE(e.staff_id, u.staff_id) AS staff_id
     FROM attendance a
     LEFT JOIN users u ON u.id = a.user_id
     LEFT JOIN employees e ON e.user_id = u.id
     $attWhereSql
     ORDER BY a.clock_date DESC, a.clock_in_time DESC LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $attendancePerPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $attendanceOffset, PDO::PARAM_INT);
foreach ($attParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$recentAttendance = $stmt->fetchAll();
if ($recentAttendance === false) {
    $recentAttendance = [];
    $errors[] = 'Recent attendance could not be loaded.';
}
$recentFeedback = [];
try {
    $recentFeedback = fetchRows(
        $pdo,
        'SELECT f.id, f.employee_id, f.name, f.email, f.q1_overall, f.q2_responsiveness, f.q3_efficiency, f.q4_cleanliness, f.q5_recommend, f.comments, f.photo_path, f.created_at, f.admin_reply, f.replied_at,
                COALESCE(e.full_name, u.full_name) AS emp_name,
                COALESCE(e.staff_id, u.staff_id) AS staff_id,
                COALESCE(f.email, u.email, e.email) AS display_email,
                COALESCE(f.name, e.full_name, u.full_name) AS display_name
         FROM feedback f
         LEFT JOIN employees e ON e.id = f.employee_id
         LEFT JOIN users u ON u.id = e.user_id
         ORDER BY f.created_at DESC LIMIT 8'
    );
    if ($recentFeedback === false) {
        $recentFeedback = fetchRows(
            $pdo,
            'SELECT f.id, f.employee_id, f.name, f.email, f.q1_overall, f.q2_responsiveness, f.q3_efficiency, f.q4_cleanliness, f.q5_recommend, f.comments, f.photo_path, f.created_at, f.admin_reply, f.replied_at
             FROM feedback f
             ORDER BY f.created_at DESC LIMIT 8'
        ) ?: [];
    }
} catch (Exception $e) {
    $recentFeedback = [];
} catch (Throwable $e) {
    $recentFeedback = [];
}
foreach (['registeredUsers', 'inactiveUsers', 'activeUserCount', 'activeEmployees', 'todayAttendance', 'feedbackSubmissions'] as $key) {
    if ($$key === false) {
        $$key = '—';
        $errors[] = 'One or more summary statistics could not be retrieved.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="300">
    <title>Administrator Dashboard</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        .role-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 3px;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: capitalize;
        }
        .role-badge.admin {
            background: var(--chip-bg, #e6ebf3);
            color: var(--primary, #33629b);
        }
        .role-badge.staff {
            background: var(--surface, var(--surface));
            color: var(--muted, #5c6b7a);
        }
        .admin-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            margin-bottom: 28px;
        }
        .summary-card {
            background: var(--card, #fff);
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 1px 4px rgba(30, 45, 72, 0.08);
            border: 1px solid var(--border, var(--border));
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .summary-card .icon {
            width: 44px;
            height: 44px;
            border-radius: 6px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }
        .summary-card .icon svg {
            width: 22px;
            height: 22px;
            fill: currentColor;
        }
        .summary-card .value {
            font-size: 1.9rem;
            font-weight: 700;
            color: var(--brand, #2e4468);
        }
        .summary-card .label {
            font-size: 0.78rem;
            color: var(--muted, #5c6b7a);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-top: 2px;
        }
        .icon.users {
            background: var(--primary, #33629b);
        }
        .icon.active {
            background: var(--ok, #2f6b4f);
        }
        .icon.attend {
            background: var(--brand-deep, #233350);
        }
        .icon.feedback {
            background: var(--accent, #8a6d3b);
        }
        .summary-card--link {
            text-decoration: none;
            color: inherit;
            transition: border-color 0.15s ease, background 0.15s ease, transform 0.15s ease;
        }
        .summary-card--link:hover {
            border-color: var(--primary, #33629b);
            background: var(--card-alt, #eff2f7);
            transform: translateY(-1px);
        }
        .summary-card--link:focus-visible {
            outline: 2px solid var(--primary, #33629b);
            outline-offset: 2px;
        }
        .anchor-target {
            scroll-margin-top: 18px;
        }
        #accounts, #attendance, #feedback {
            scroll-margin-top: 18px;
        }
        .chip-row { display: flex; gap: 6px; margin-left: auto; flex-wrap: wrap; }
        .chip {
            padding: 5px 13px;
            border: 1px solid var(--border);
            border-radius: 3px;
            background: var(--surface);
            color: var(--muted);
            font-size: 0.78rem;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }
        .chip:hover { border-color: var(--primary); color: var(--primary); }
        .chip.is-on { background: var(--primary); border-color: var(--primary); color: #fff; }
        .chip.is-on:hover { color: #fff; }
        .chip-n {
            display: inline-block;
            min-width: 18px;
            margin-left: 4px;
            padding: 0 5px;
            border-radius: 3px;
            background: var(--border);
            color: var(--text);
            font-size: 0.72rem;
            text-align: center;
        }
        .chip.is-on .chip-n { background: rgba(255, 255, 255, 0.22); color: #fff; }
        .you-tag {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 3px;
            background: var(--surface);
            color: var(--muted);
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
        }
        .mark-form { margin: 0; }
        .account-notice {
            margin: 0 0 14px;
            padding: 11px 15px;
            border-radius: 6px;
            font-size: 0.88rem;
            font-weight: 600;
        }
        .account-notice.success { background: var(--ok-bg); color: var(--ok-hover); border: 1px solid var(--ok-border); }
        .account-notice.error { background: var(--danger-bg); color: var(--danger); border: 1px solid var(--danger-border); }
        .btn-status {
            padding: 6px 14px;
            border: 1px solid transparent;
            border-radius: 4px;
            font-family: inherit;
            font-size: 0.75rem;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;
        }
        .btn-deactivate { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
        .btn-deactivate:hover { background: var(--danger); color: #fff; }
        .btn-activate { background: var(--ok-bg); color: var(--ok-hover); border-color: var(--ok-border); }
        .btn-activate:hover { background: var(--ok); color: #fff; }
        .btn-status:disabled { opacity: 0.45; cursor: not-allowed; }
        .rating-stars {
            color: var(--accent, #8a6d3b);
            letter-spacing: 1px;
        }
        .emp-name-link {
            color: var(--brand, #2e4468);
            font-weight: 700;
            text-decoration: none;
        }
        .emp-name-link:hover {
            text-decoration: underline;
        }
        .admin-error {
            margin-bottom: 18px;
            padding: 14px 18px;
            border-radius: 4px;
            background: var(--danger-bg, #faf1f1);
            color: var(--danger, #8e3b3b);
            border: 1px solid var(--danger-border, #ebcfcf);
            font-size: 0.9rem;
        }
        .admin-error ul {
            margin: 4px 0 0;
            padding-left: 20px;
        }
        .empty-state {
            padding: 28px;
            text-align: center;
            color: var(--muted, #5c6b7a);
            font-style: italic;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .meta-row .updated {
            font-size: 0.82rem;
            color: var(--muted, #5c6b7a);
        }
        .overview-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 22px;
        }
        @media (max-width: 768px) {
            .admin-summary {
                grid-template-columns: 1fr 1fr;
            }
            .summary-card {
                padding: 18px;
            }
            .summary-card .value {
                font-size: 1.5rem;
            }
            .overview-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="page">
        <?php if (!empty($errors)): ?>
            <div class="admin-error">
                Some information is temporarily unavailable.
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?php echo h($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <section class="admin-summary" aria-label="Operational summary">
            <a class="summary-card summary-card--link" href="admin.php#accounts">
                <div class="icon users" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4Zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4Z" />
                    </svg>
                </div>
                <div>
                    <div class="value"><?php echo $registeredUsers; ?></div>
                    <div class="label">Registered Users</div>
                </div>
            </a>
            <a class="summary-card summary-card--link" href="admin.php?accounts=active#accounts">
                <div class="icon active" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M9 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm-7 9v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2m12-9h2a3 3 0 0 1 3 3v1h-2v-1a1 1 0 0 0-1-1h-2v-2Z" />
                    </svg>
                </div>
                <div>
                    <div class="value"><?php echo $activeEmployees; ?></div>
                    <div class="label">Active Employees</div>
                </div>
            </a>
            <a class="summary-card summary-card--link" href="admin_attendance.php">
                <div class="icon attend" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 16H5V9h14Z" />
                    </svg>
                </div>
                <div>
                    <div class="value"><?php echo $todayAttendance; ?></div>
                    <div class="label">Today's Attendance</div>
                </div>
            </a>
            <a class="summary-card summary-card--link" href="admin.php#feedback">
                <div class="icon feedback" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M4 3h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2Zm2 5h12v2H6V8Zm0 4h8v2H6v-2Z" />
                    </svg>
                </div>
                <div>
                    <div class="value"><?php echo $feedbackSubmissions; ?></div>
                    <div class="label">Feedback Submissions</div>
                </div>
            </a>
        </section>
        <section aria-labelledby="account-activity-title" id="accounts">
            <div class="panel">
            <div class="panel-header">
                <h2 style="margin: 0;" id="account-activity-title">Account Activity</h2>
                <div style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                    <form method="POST" action="admin.php#accounts" style="display:flex; gap:6px; align-items:center;">
                        <?php if (function_exists('csrfField')) echo csrfField(); ?>
                        <input type="hidden" name="unlock_login" value="1">
                        <input type="text" name="unlock_username" placeholder="Unlock username" style="padding:6px 10px; border:1px solid var(--border); border-radius:6px; font-size:0.8rem;">
                        <button type="submit" style="padding:6px 12px; background:var(--warn); color:#fff; border:none; border-radius:6px; cursor:pointer; font-size:0.8rem;">Unlock Login</button>
                    </form>
                    <div class="chip-row" role="group" aria-label="Filter accounts by status">
                        <a class="chip<?= ($accountFilter ?? '') === '' ? ' is-on' : '' ?>" href="admin.php#accounts">All <span class="chip-n"><?= (int) $registeredUsers ?></span></a>
                        <a class="chip<?= ($accountFilter ?? '') === 'active' ? ' is-on' : '' ?>" href="admin.php?accounts=active#accounts">Active <span class="chip-n"><?= (int) $activeUserCount ?></span></a>
                        <a class="chip<?= ($accountFilter ?? '') === 'inactive' ? ' is-on' : '' ?>" href="admin.php?accounts=inactive#accounts">Retired &amp; Resigned <span class="chip-n"><?= (int) $inactiveUsers ?></span></a>
                    </div>
                </div>
            </div>
            <?php if ($unlockMsg !== ''): ?>
                <div class="account-notice <?= $unlockMsgType === 'ok' ? 'ok' : 'error' ?>" style="margin: 12px 24px 0;"><?= $unlockMsg ?></div>
            <?php endif; ?>
                <?php if (!empty($accountMsg)): ?>
                    <div class="account-notice <?= ($accountMsgType ?? '') === 'error' ? 'error' : 'ok' ?>"><?php echo h($accountMsg); ?></div>
                <?php endif; ?>
                <div class="table-responsive">
                    <?php if (empty($recentUsers)): ?>
                        <div class="empty-state">No user accounts<?= $accountFilter !== '' ? ' with this status' : '' ?> found.</div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                    <th>Mark As</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentUsers as $user): ?>
                                    <?php
                                    $rowId = (int) ($user['id'] ?? 0);
                                    $rowActive = ($user['status'] ?? '') === 'active';
                                    $rowNext = $rowActive ? 'inactive' : 'active';
                                    $rowIsSelf = $rowId === (int) ($_SESSION['user_id'] ?? 0);
                                    ?>
                                    <tr>
                                        <td><?php echo h($user['full_name'] ?? $user['username'] ?? ''); ?></td>
                                        <td><?php echo h($user['username']); ?><?= $rowIsSelf ? ' <span class="you-tag">you</span>' : '' ?></td>
                                        <td><?php echo renderRoleBadge($user['role'] ?? ''); ?></td>
                                        <td><?php echo renderStatusBadge($user['status'] ?? ''); ?></td>
                                        <td><?php echo fmtDate($user['last_login'] ?? null); ?></td>
                                        <td>
                                            <form method="POST" action="admin_user_status_action.php" class="mark-form"
                                                  onsubmit="return confirm('<?= $rowActive ? 'Mark' : 'Reactivate' ?> <?= h($user['username']) ?> as <?= $rowActive ? 'retired / resigned' : 'active' ?>?<?= $rowActive ? '\n\nThey will be signed out immediately and cannot log in again until reactivated. Their record stays on file.' : '' ?>')">
                                                <input type="hidden" name="csrf_token" value="<?php echo h(csrfToken()); ?>">
                                                <input type="hidden" name="user_id" value="<?= $rowId ?>">
                                                <input type="hidden" name="status" value="<?= $rowNext ?>">
                                                <input type="hidden" name="redirect" value="/admin.php<?= $accountFilter !== '' ? '?accounts=' . urlencode($accountFilter) : '' ?>#accounts">
                                                <button type="submit"
                                                        class="btn-status <?= $rowActive ? 'btn-deactivate' : 'btn-activate' ?>"
                                                        <?= $rowIsSelf ? 'disabled title="You cannot change your own status"' : '' ?>>
                                                    <?= $rowActive ? 'Retired' : 'Active' ?>
                                                </button>
                                             </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <section aria-labelledby="activity-log-title" style="margin-top: 28px;">
            <div class="panel">
                <?php
                $logPage = max(1, (int) ($_GET['log_page'] ?? 1));
                $logPerPage = 10;
                $logOffset = ($logPage - 1) * $logPerPage;
                $logMonth = (isset($_GET['log_month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['log_month'])) 
                    ? $_GET['log_month'] 
                    : date('Y-m');
                $startOfMonth = date('Y-m-01 00:00:00', strtotime($logMonth . '-01'));
                $endOfMonth = date('Y-m-t 23:59:59', strtotime($logMonth . '-01'));
                $alRows = [];
                $logTotal = 0;
                $logTotalPages = 1;
                $availableMonths = [];
                try {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, action VARCHAR(100), details TEXT, ip VARCHAR(45), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
                    
                    // Fetch distinct months from activity_logs to allow tracing past logs
                    $mStmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM activity_logs WHERE created_at IS NOT NULL ORDER BY ym DESC");
                    $dbMonths = $mStmt ? $mStmt->fetchAll(PDO::FETCH_COLUMN) : [];
                    $monthsList = array_unique(array_merge([date('Y-m')], $dbMonths ?: []));
                    for ($i = 0; $i < 6; $i++) {
                        $monthsList[] = date('Y-m', strtotime("-$i months"));
                    }
                    $availableMonths = array_values(array_unique($monthsList));
                    rsort($availableMonths);

                    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM activity_logs a WHERE a.created_at >= :start_date AND a.created_at <= :end_date');
                    $countStmt->execute([':start_date' => $startOfMonth, ':end_date' => $endOfMonth]);
                    $logTotal = (int) $countStmt->fetchColumn();
                    $logTotalPages = max(1, (int) ceil($logTotal / $logPerPage));
                    if ($logPage > $logTotalPages) {
                        $logPage = $logTotalPages;
                        $logOffset = ($logPage - 1) * $logPerPage;
                    }
                    $stmt = $pdo->prepare('SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id 
                           FROM activity_logs a 
                           LEFT JOIN users u ON u.id = a.user_id 
                           LEFT JOIN employees e ON e.user_id = u.id 
                           WHERE a.created_at >= :start_date AND a.created_at <= :end_date 
                           ORDER BY a.id DESC 
                                           LIMIT :limit OFFSET :offset');
                    $stmt->bindValue(':start_date', $startOfMonth);
                    $stmt->bindValue(':end_date', $endOfMonth);
                    $stmt->bindValue(':limit', $logPerPage, PDO::PARAM_INT);
                    $stmt->bindValue(':offset', $logOffset, PDO::PARAM_INT);
                    $stmt->execute();
                    $alRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e) { $alRows = []; }
                ?>
                <div class="panel-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <h2 style="margin:0;" id="activity-log-title">Activity Log</h2>
                        <span style="color: var(--muted); font-size: 0.85rem;">
                            <?= date('F Y', strtotime($startOfMonth)) ?> &bull; <?= $logTotal ?> recorded <?= $logTotal === 1 ? 'activity' : 'activities' ?> (resets 1st of every month)
                        </span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <form method="GET" action="#activity-log-title" style="display: inline-flex; align-items: center; gap: 8px; margin: 0;">
                            <?php foreach ($_GET as $k => $v): ?>
                                <?php if ($k !== 'log_month' && $k !== 'log_page' && is_string($v)): ?>
                                    <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <label for="log_month_select" style="font-size: 0.82rem; font-weight: 600; color: var(--muted);">View Month:</label>
                            <select id="log_month_select" name="log_month" onchange="this.form.submit()" class="form-input" style="padding: 5px 10px; font-size: 0.85rem; border-radius: 6px; border: 1px solid var(--border); background: #fff; cursor: pointer; color: var(--text);">
                                <?php foreach ($availableMonths as $ym): ?>
                                    <option value="<?= $ym ?>" <?= $ym === $logMonth ? 'selected' : '' ?>>
                                        <?= date('F Y', strtotime($ym . '-01')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                        <a href="activity_log_download.php?month=<?= urlencode($logMonth) ?>&format=csv" class="action-btn secondary" style="padding: 5px 12px; border-radius: 6px; font-weight: 600; font-size: 0.82rem; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;" title="Download CSV">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            Download CSV
                        </a>
                        <a href="activity_log_download.php?month=<?= urlencode($logMonth) ?>&format=pdf" class="action-btn" style="padding: 5px 12px; border-radius: 6px; font-weight: 600; font-size: 0.82rem; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;" title="Download PDF">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            Download PDF
                        </a>
                    </div>
                </div>
                <div class="table-responsive">
                    <?php if (empty($alRows)): ?>
                        <div class="empty-state">No activity recorded for <?= date('F Y', strtotime($startOfMonth)) ?>.</div>
                    <?php else: ?>
                        <table>
                            <thead><tr><th>Full Name</th><th>Staff ID</th><th>Action</th><th>Time</th></tr></thead>
                            <tbody>
                            <?php foreach ($alRows as $r): ?>
                                <tr>
                                    <td><?= htmlspecialchars($r['full_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($r['staff_id'] ?? '') ?></td>
                                    <td><?= htmlspecialchars(formatActivityAction($r['action'])) ?></td>
                                    <td><?= htmlspecialchars($r['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php if ($logTotal > $logPerPage): ?>
                            <div style="display: flex; justify-content: center; align-items: center; gap: 10px; margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--border);">
                                <?php if ($logPage > 1): ?>
                                    <a href="<?= htmlspecialchars(buildLogUrl($logPage - 1)) ?>" class="back-link" style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 14px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 600;" aria-label="Previous Page">&larr; Prev</a>
                                <?php else: ?>
                                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 14px; background: var(--border, #e2e8f0); color: var(--muted, #888); border-radius: 6px; font-size: 0.85rem; font-weight: 600; cursor: not-allowed; opacity: 0.6;" aria-disabled="true">&larr; Prev</span>
                                <?php endif; ?>
                                <span style="color: var(--muted); font-size: 0.85rem; font-weight: 600; padding: 0 6px;">
                                    Page <?= $logPage ?> of <?= $logTotalPages ?> (<?= $logTotal ?> total)
                                </span>
                                <?php if ($logPage < $logTotalPages): ?>
                                    <a href="<?= htmlspecialchars(buildLogUrl($logPage + 1)) ?>" class="back-link" style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 14px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 600;" aria-label="Next Page">Next &rarr;</a>
                                <?php else: ?>
                                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 14px; background: var(--border, #e2e8f0); color: var(--muted, #888); border-radius: 6px; font-size: 0.85rem; font-weight: 600; cursor: not-allowed; opacity: 0.6;" aria-disabled="true">Next &rarr;</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>
            <div class="meta-row">
                <h2 style="margin: 0; font-size: 1.35rem; color: var(--brand);" id="operational-overview-title">Operational Overview</h2>
                <span class="updated">Last updated: <?php echo date('D, M d, Y g:i A'); ?> (auto-refreshes every 5 min)</span>
            </div>
            <div class="overview-grid">
                <div class="panel" style="border-top-left-radius: 0;">
                    <div class="panel-header">
                        <h2 style="margin: 0;">Recent Employee Records</h2>
                        <span style="color: var(--muted); font-size: 0.9rem;"><?= (isset($employeesList) && count($employeesList)>0) ? count($employeesList).' records' : '' ?></span>
                    </div>
                    <div class="search-box" style="padding: 12px 24px; border-bottom: 1px solid var(--border); background: var(--surface);">
                        <form method="GET" style="display: flex; gap: 12px; align-items: end;">
                            <div style="flex: 1; min-width: 220px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">Name</label>
                                <input type="text" name="emp_search" value="<?php echo h($empSearch); ?>" placeholder="Search by name" class="form-input">
                            </div>
                            <div style="flex: 1; min-width: 160px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">Date</label>
                                <input type="date" name="emp_date" value="<?php echo h($empDate); ?>" class="form-input" style="padding: 6px 10px;">
                            </div>
                            <div style="flex: 1; min-width: 160px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">Staff ID</label>
                                <input type="text" name="emp_staff_id" value="<?php echo h($empStaffId); ?>" placeholder="Search by Staff ID" class="form-input" style="padding: 6px 10px;">
                            </div>
                            <div style="display:flex; gap:8px; align-items:end;">
                                <button type="submit" class="action-btn" style="padding:6px 14px; border-radius:6px; font-weight:600; font-size:0.85rem;" aria-label="Search">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                </button>
                                <a href="?" class="action-btn secondary" style="padding:6px 14px; border-radius:6px; text-decoration:none; font-weight:600; font-size:0.85rem;">Clear</a>
                            </div>
                        </form>
                    </div>
                    <div class="table-responsive">
                        <?php if (empty($recentEmployees)): ?>
                            <div class="empty-state">No employee records found.</div>
                        <?php else: ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Staff ID</th>
                                        <th>Name</th>
                                        <th>Department</th>
                                        <th>Position</th>
                                        <th>Joined</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
<?php foreach ($recentEmployees as $employee): ?>
                                    <tr>
                                        <td><?php echo h($employee['staff_id'] ?? '—'); ?></td>
                                        <td><a href="admin_employee.php?id=<?php echo (int) $employee['id']; ?>" class="emp-name-link" style="color: var(--brand); font-weight: 700"><?php echo h($employee['full_name'] ?? '—'); ?></a></td>
                                        <td><?php echo h($employee['department'] ?? '—'); ?></td>
                                        <td><?php echo h($employee['position'] ?? '—'); ?></td>
                                        <td><?php echo fmtDate($employee['created_at']); ?></td>
                                        <td>
<?php if (!empty($employee['user_id']) && (int)$employee['user_id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
<form method="POST" style="margin:0;" onsubmit="return confirm('Delete this user?');">
<input type="hidden" name="delete_user" value="1">
<input type="hidden" name="user_id" value="<?= (int)$employee['user_id'] ?>">
<button type="submit" class="btn-status btn-deactivate" style="padding:6px 12px;font-size:0.75rem;">Delete</button>
</form>
<?php else: ?>
<form method="POST" style="margin:0;" onsubmit="return confirm('Delete this record?');">
<input type="hidden" name="delete_user" value="1">
<input type="hidden" name="employee_id" value="<?= (int)$employee['id'] ?>">
<button type="submit" class="btn-status btn-deactivate" style="padding:6px 12px;font-size:0.75rem;">Delete</button>
</form>
<?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php if ($empTotal > $empPerPage): ?>
                                <div style="display: flex; justify-content: center; gap: 8px; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--border);">
                                    <?php if ($empPage > 1): ?>
                                        <a href="<?php echo buildEmpUrl($empPage - 1); ?>" class="back-link" style="padding: 6px 12px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">&larr; Prev</a>
                                    <?php endif; ?>
                                    <span style="display: flex; align-items: center; color: var(--muted); font-size: 0.85rem;">Page <?php echo $empPage; ?> of <?php echo ceil($empTotal / $empPerPage); ?></span>
                                    <?php if ($empPage < ceil($empTotal / $empPerPage)): ?>
                                        <a href="<?php echo buildEmpUrl($empPage + 1); ?>" class="back-link" style="padding: 6px 12px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">Next &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="panel" id="attendance" style="border-top-left-radius: 0;">
                    <div class="panel-header">
                        <h2 style="margin: 0;">Recent Attendance</h2>
                        <span style="color: var(--muted); font-size: 0.9rem; margin-left: 10px;"><?php echo $attendanceTotal > $attendancePerPage ? $attendanceTotal . ' total' : ''; ?></span>
                        <div style="display: flex; gap: 8px; margin-left: auto; align-items: center;">
                            <a href="admin_attendance.php" class="back-link" style="font-size: 0.8rem; padding: 4px 10px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none;">View All</a>
                            <a href="admin_attendance.php?download=pdf<?= $attSearch ? '&name=' . urlencode($attSearch) : '' ?>" class="back-link" style="font-size: 0.8rem; padding: 4px 10px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none;">PDF</a>
                            <a href="admin_attendance.php?download=csv<?= $attSearch ? '&name=' . urlencode($attSearch) : '' ?>" class="back-link" style="font-size: 0.8rem; padding: 4px 10px; background: var(--ok); color: #fff; border-radius: 6px; text-decoration: none;">CSV</a>
                        </div>
                    </div>
                    <div class="search-box" style="padding: 12px 24px; border-bottom: 1px solid var(--border); background: var(--surface);">
                        <form method="GET" style="display: flex; gap: 12px; align-items: end;">
                            <div style="flex: 1; min-width: 220px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">Name</label>
                                <input type="text" name="att_search" value="<?php echo h($attSearch); ?>" placeholder="Search by name" class="form-input">
                            </div>
                            <div style="flex: 1; min-width: 160px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">From</label>
                                <input type="date" name="att_date_from" value="<?php echo h($attDateFrom); ?>" class="form-input" style="padding: 6px 10px;">
                            </div>
                            <div style="flex: 1; min-width: 160px;">
                                <label style="display:block; font-size:0.7rem; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:0.04em;">To</label>
                                <input type="date" name="att_date_to" value="<?php echo h($attDateTo); ?>" class="form-input" style="padding: 6px 10px;">
                            </div>
                            <div style="display:flex; gap:8px; align-items:end;">
                                <button type="submit" class="action-btn" style="padding:6px 14px; border-radius:6px; font-weight:600; font-size:0.85rem;" aria-label="Search">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                </button>
                                <a href="?" class="action-btn secondary" style="padding:6px 14px; border-radius:6px; text-decoration:none; font-weight:600; font-size:0.85rem;">Clear</a>
                            </div>
                        </form>
                    </div>
                    <div class="table-responsive">
                        <?php if (empty($recentAttendance)): ?>
                            <div class="empty-state">No attendance records found.</div>
                        <?php else: ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Day</th>
                                        <th>Employee</th>
                                        <th>Clock In</th>
                                        <th>Clock Out</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentAttendance as $att): ?>
                                        <tr>
                                            <td><?= date('M d, Y', strtotime($att['clock_date'])) ?></td>
                                            <td><?= date('l', strtotime($att['clock_date'])) ?></td>
                                            <td><?php echo h($att['full_name'] ?? '—'); ?></td>
                                            <td><?php echo $att['clock_in_time'] ? date('h:i A', strtotime($att['clock_in_time'])) : '—'; ?></td>
                                            <td><?php echo $att['clock_out_time'] ? date('h:i A', strtotime($att['clock_out_time'])) : '—'; ?></td>
                                            <td><?php echo renderStatusBadge($att['status'] ?? ''); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php if ($attendanceTotal > $attendancePerPage): ?>
                                <div style="display: flex; justify-content: center; gap: 8px; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--border);">
                                    <?php if ($attendancePage > 1): ?>
                                        <a href="<?php echo buildAttUrl($attendancePage - 1); ?>" class="back-link" style="padding: 6px 12px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">&larr; Prev</a>
                                    <?php endif; ?>
                                    <span style="display: flex; align-items: center; color: var(--muted); font-size: 0.85rem;">Page <?php echo $attendancePage; ?> of <?php echo ceil($attendanceTotal / $attendancePerPage); ?></span>
                                    <?php if ($attendancePage < ceil($attendanceTotal / $attendancePerPage)): ?>
                                        <a href="<?php echo buildAttUrl($attendancePage + 1); ?>" class="back-link" style="padding: 6px 12px; background: var(--primary); color: #fff; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">Next &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <div class="panel" id="feedback" style="border-top-left-radius: 0;">
                    <div class="panel-header">
                        <h2 style="margin: 0;">Recent Feedback Activity</h2>
                        <div style="display: flex; gap: 8px; margin-left: auto; align-items: center;">
                            <span style="color: var(--muted); font-size: 0.85rem;"><?php echo $feedbackSubmissions > 8 ? $feedbackSubmissions . ' total' : 'Last ' . count($recentFeedback); ?></span>
                        </div>
                    </div>
                <?php if ($feedbackMsg !== ''): ?>
                    <div class="account-notice <?= $feedbackMsgType === 'ok' ? 'ok' : 'error' ?>" style="margin: 12px 24px 0;"><?= h($feedbackMsg) ?></div>
                <?php endif; ?>
                    <div class="table-responsive">
                        <?php if (empty($recentFeedback)): ?>
                            <div class="empty-state">No feedback submissions found.</div>
                        <?php else: ?>
                            <table>
                    <thead>
                        <tr>
                            <th>Overall</th>
                            <th>Responsive</th>
                            <th>Efficiency</th>
                            <th>Cleanliness</th>
                            <th>Recommend</th>
                            <th>Comments</th>
                            <th>Attachment</th>
                            <th>Reply</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                                <tbody>
                                    <?php foreach ($recentFeedback as $feedback): ?>
                                        <?php
                                        $fName = !empty($feedback['display_name']) ? $feedback['display_name'] : (!empty($feedback['name']) ? $feedback['name'] : '');
                                        $fEmail = !empty($feedback['display_email']) ? $feedback['display_email'] : (!empty($feedback['email']) ? $feedback['email'] : '');
                                        $fStaffId = $feedback['staff_id'] ?? '';
                                        $isLinkedStaff = !empty($feedback['employee_id']);
                                        ?>
                                        <tr>
                                            <td><?php echo renderRating($feedback['q1_overall'] ?? null); ?></td>
                                            <td><?php echo renderRating($feedback['q2_responsiveness'] ?? null); ?></td>
                                            <td><?php echo renderRating($feedback['q3_efficiency'] ?? null); ?></td>
                                            <td><?php echo renderRating($feedback['q4_cleanliness'] ?? null); ?></td>
                                            <td><?php echo renderRating($feedback['q5_recommend'] ?? null); ?></td>
                                            <td>
                                                <?php if (($feedback['comments'] ?? '') !== ''): ?>
                                                    <div style="max-width:200px; overflow-wrap:anywhere;"><?= h($feedback['comments']) ?></div>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                                <?php if (!empty($feedback['admin_reply'] ?? '')): ?>
                                                    <div style="margin-top:8px; padding:6px 8px; background:var(--info-bg); border-left:3px solid var(--primary); border-radius:4px; font-size:0.75rem;">
                                                        <div style="font-weight:700; color:var(--primary);">Admin Reply</div>
                                                        <div style="white-space:pre-wrap; word-break:break-word;"><?= h($feedback['admin_reply']) ?></div>
                                                        <?php if (!empty($feedback['replied_at'])): ?>
                                                            <div style="color:var(--muted); font-size:0.7rem; margin-top:2px;"><?= fmtDate($feedback['replied_at']) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (($feedback['photo_path'] ?? '') !== ''): ?>
                                                    <a href="<?= h($feedback['photo_path']) ?>" target="_blank" rel="noopener noreferrer">
                                                        <img src="<?= h($feedback['photo_path']) ?>" alt="Attachment" style="width:50px;height:50px;object-fit:cover;border-radius:4px;border:1px solid var(--border);">
                                                    </a>
                                                <?php else: ?>
                                                    <span style="color:var(--muted); font-size:0.75rem;">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="min-width:220px;">
                                                <?php if (isset($feedback['admin_reply']) && !empty($feedback['admin_reply'])): ?>
                                                    <details>
                                                        <summary style="cursor:pointer; font-size:0.75rem; color:var(--primary);">Edit Reply</summary>
                                                        <form method="POST" action="admin.php#feedback" style="margin-top:6px;">
                                                            <?php if (function_exists('csrfField')) echo csrfField(); ?>
                                                            <input type="hidden" name="feedback_id" value="<?= $feedback['id'] ?>">
                                                            <input type="hidden" name="reply_feedback" value="1">
                                                            <textarea name="admin_reply" rows="2" required maxlength="2000" style="width:100%; padding:6px 8px; border:1px solid var(--border); border-radius:6px; font-size:0.75rem; resize:vertical; box-sizing:border-box;"><?= h($feedback['admin_reply']) ?></textarea>
                                                            <button type="submit" style="margin-top:4px; padding:4px 10px; background:var(--primary); color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:0.75rem;">Update & Resend Email</button>
                                                        </form>
                                                        <form method="POST" action="admin.php#feedback" style="margin-top:4px;" onsubmit="return confirm('Delete this reply?');">
                                                            <?php if (function_exists('csrfField')) echo csrfField(); ?>
                                                            <input type="hidden" name="feedback_id" value="<?= $feedback['id'] ?>">
                                                            <input type="hidden" name="delete_feedback_reply" value="1">
                                                            <button type="submit" style="padding:3px 8px; background:var(--danger); color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:0.7rem;">Delete Reply</button>
                                                        </form>
                                                    </details>
                                                <?php else: ?>
                                                    <form method="POST" action="admin.php#feedback">
                                                        <?php if (function_exists('csrfField')) echo csrfField(); ?>
                                                        <input type="hidden" name="feedback_id" value="<?= $feedback['id'] ?>">
                                                        <input type="hidden" name="reply_feedback" value="1">
                                                        <textarea name="admin_reply" rows="2" placeholder="Write reply..." required maxlength="2000" style="width:100%; padding:6px 8px; border:1px solid var(--border); border-radius:6px; font-size:0.75rem; resize:vertical; box-sizing:border-box;"></textarea>
                                                        <button type="submit" style="margin-top:4px; padding:4px 10px; background:var(--primary); color:#fff; border:none; border-radius:4px; cursor:pointer; font-size:0.75rem;">Send Reply & Email</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                            <td style="white-space:nowrap; font-size:0.8rem;"><?= fmtDate($feedback['created_at']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    </div>
</body>
</html>
