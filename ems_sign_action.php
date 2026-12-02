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
    header('Location: ems_sign.php');
    exit;
}
requireCsrf();
$pdo = getDB();
$userId = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ?');
    $stmt->execute([$userId]);
    $employee = $stmt->fetch();
    if (!$employee) {
        header('Location: ems_personal.php');
        exit;
    }
    emsRedirectIfSubmitted($employee);
    $employeeId = $employee['id'];

    if (!emsHasAgreed($_POST)) {
        $_SESSION['ems_errors'] = ['You must tick the Terms & Conditions box before your e-signature and initials can be saved.'];
        header('Location: ems_sign.php');
        exit;
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $initials = trim($_POST['initials'] ?? '');
    $signDate = !empty($_POST['sign_date']) ? $_POST['sign_date'] : null;
    $rawSignature = trim($_POST['signature_data'] ?? '');
    if ($fullName === '' || $initials === '' || $rawSignature === '') {
        $_SESSION['ems_errors'] = ['Please fill in all required signature fields'];
        header('Location: ems_sign.php');
        exit;
    }
    $signatureData = emsSanitizeSignatureData($rawSignature);
    if ($signatureData === null) {
        $_SESSION['ems_errors'] = ['Your signature image was too large or unreadable. Please clear it and draw your signature again.'];
        header('Location: ems_sign.php');
        exit;
    }
    $refCode = substr(str_shuffle('0123456789ABCDEF'), 0, 12);
    $initialsFont = trim($_POST['initials_font'] ?? "'Brush Script MT', 'Segoe Script', cursive");
    $stmt = $pdo->prepare(
        'UPDATE employees SET
            full_name = ?, initials_text = ?, esign_data = ?, signature_ref = ?, initials_font = ?,
            sign_date = ?, terms_agreed_at = NOW(),
            updated_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([
        $fullName,
        strtoupper($initials),
        $signatureData,
        $refCode,
        $initialsFont,
        $signDate,
        $employeeId
    ]);
    $action = $_POST['action'] ?? 'save';
    if ($action !== 'submit') {
        header('Location: ems_sign.php?saved=1');
        exit;
    }
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
    $stmt->execute([$employeeId]);
    $saved = $stmt->fetch();
    $errors = emsRequiredFieldErrors($saved ?: []);
    if (!empty($errors)) {
        $_SESSION['ems_errors'] = $errors;
        $_SESSION['ems_notice'] = 'Your form has not been submitted because some required information is still missing.';
        header('Location: ems_personal.php');
        exit;
    }
    $result = emsMarkSubmitted($pdo, $saved);
    if (!$result['ok']) {
        $_SESSION['ems_errors'] = ['Something went wrong while submitting, so your form has not been saved. Please try again.'];
        header('Location: ems_personal.php');
        exit;
    }
    $_SESSION['ems_submitted_at'] = $result['submitted_at'];
    if (function_exists('logActivity')) { logActivity($pdo, 'submit_form', 'Submitted e-signature and employee record (Staff ID: ' . ($employee['staff_id'] ?? '') . ')'); }
    header('Location: ems_view.php');
    exit;
} catch (Throwable $e) {
    error_log('[ems_sign_action] error: ' . $e->getMessage());
    $_SESSION['ems_errors'] = ['Failed to save signature. Please check your inputs and try again.'];
    header('Location: ems_sign.php');
    exit;
}
