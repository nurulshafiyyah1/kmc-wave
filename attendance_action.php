<?php
require_once 'auth.php';
require_once 'security.php';
require_once 'db.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
header('Content-Type: application/json');

function formatTime12($time24) {
    return $time24 ? date('h:i A', strtotime($time24)) : null;
}

try {
    if (empty($_SESSION['logged_in'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Not logged in. Please sign in again.']);
        exit;
    }
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_INACTIVITY_LIMIT) {
        forceLogout();
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Session expired. Please sign in again.']);
        exit;
    }
    $_SESSION['last_activity'] = time();

    $userQuickAccess = $_SESSION['quick_access'] ?? null;
    if ($userQuickAccess !== null && $userQuickAccess !== 'attendance') {
        http_response_code(403);
        $otherModule = $userQuickAccess === 'attendance' ? 'EMS' : 'Attendance';
        echo json_encode(['success' => false, 'message' => 'Your quick access is limited to ' . $otherModule . '. You cannot access Attendance.']);
        exit;
    }

    requireCsrf(true);
    if (!in_array($_POST['action'] ?? '', ['in', 'out'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action.']);
        exit;
    }
    $action = $_POST['action'];
    $latitude = isset($_POST['latitude']) && $_POST['latitude'] !== '' ? (float) $_POST['latitude'] : null;
    $longitude = isset($_POST['longitude']) && $_POST['longitude'] !== '' ? (float) $_POST['longitude'] : null;
    $userId = $_SESSION['user_id'];
    $today = date('Y-m-d');
    $now = date('H:i:s');
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND clock_date = ? LIMIT 1');
    $stmt->execute([$userId, $today]);
    $record = $stmt->fetch();
    if ($action === 'in') {
        if ($record && $record['clock_in_time'] !== null) {
            echo json_encode(['success' => false, 'message' => 'You have already clocked in today.']);
            exit;
        }
        if ($record) {
            $update = $pdo->prepare(
                'UPDATE attendance
                 SET clock_in_time = ?, clock_in_latitude = ?, clock_in_longitude = ?,
                     status = ?
                 WHERE id = ?'
            );
             $update->execute([$now, $latitude, $longitude, 'Clock in', $record['id']]);
            if (function_exists('logActivity')) { logActivity($pdo, 'clock_in', 'Clocked in'); }
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO attendance (user_id, clock_date, clock_in_time, clock_in_latitude, clock_in_longitude, status)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$userId, $today, $now, $latitude, $longitude, 'Clock in']);
            if (function_exists('logActivity')) { logActivity($pdo, 'clock_in', 'Clocked in'); }
        }
        echo json_encode(['success' => true, 'time' => formatTime12($now)]);
        exit;
    }
    if ($action === 'out') {
        if (!$record || $record['clock_in_time'] === null) {
            echo json_encode(['success' => false, 'message' => 'You need to clock in first.']);
            exit;
        }
        if ($record['clock_out_time'] !== null) {
            echo json_encode(['success' => false, 'message' => 'You have already clocked out today.']);
            exit;
        }
        $update = $pdo->prepare(
            'UPDATE attendance
             SET clock_out_time = ?, clock_out_latitude = ?, clock_out_longitude = ?,
                 status = ?
             WHERE id = ?'
        );
         $update->execute([$now, $latitude, $longitude, 'Complete', $record['id']]);
        if (function_exists('logActivity')) { logActivity($pdo, 'clock_out', 'Clocked out'); }
        echo json_encode(['success' => true, 'time' => formatTime12($now)]);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    exit;
}
