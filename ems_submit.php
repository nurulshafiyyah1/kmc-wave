<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
date_default_timezone_set('Asia/Kuala_Lumpur');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_personal.php');
    exit;
}
requireCsrf();
$pdo = getDB();
$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ? LIMIT 1');
$stmt->execute([(int) $userId]);
$employee = $stmt->fetch();
if (!$employee) {
    header('Location: ems_personal.php');
    exit;
}
if (!empty($employee['submitted_at'])) {
    header('Location: ems_view.php');
    exit;
}
$errors = emsRequiredFieldErrors($employee);
if (!empty($errors)) {
    $_SESSION['ems_errors'] = $errors;
    $_SESSION['ems_notice'] = 'Your form has not been submitted because some required information is still missing.';
    header('Location: ems_personal.php');
    exit;
}
$result = emsMarkSubmitted($pdo, $employee);
if (!$result['ok']) {
    $_SESSION['ems_errors'] = ['Something went wrong while submitting, so your form has not been saved. Please try again.'];
    header('Location: ems_personal.php');
    exit;
}
$_SESSION['ems_submitted_at'] = $result['submitted_at'];
if (function_exists('logActivity')) { logActivity($pdo, 'submit_form', 'Submitted employee record (Staff ID: ' . ($employee['staff_id'] ?? '') . ')'); }
header('Location: ems_view.php');
exit;
