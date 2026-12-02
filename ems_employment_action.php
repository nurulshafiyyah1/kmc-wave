<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_employment.php');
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

    $staffId = trim($_POST['entry_number'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
    $employmentType = emsEmploymentTypeValue($_POST['employment_type'] ?? '');
    $workLocation = trim($_POST['work_location'] ?? '');

    $stmt = $pdo->prepare(
        'UPDATE employees SET
            staff_id = ?, department = ?, position = ?, start_date = ?, employment_type = ?, work_location = ?,
            updated_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([
        $staffId,
        $department,
        $position,
        $startDate,
        $employmentType,
        $workLocation,
        $employeeId
    ]);
    header('Location: ems_family.php');
    exit;
} catch (Throwable $e) {
    error_log('[ems_employment_action] error: ' . $e->getMessage());
    $_SESSION['ems_errors'] = ['Failed to save employment details. Please check your inputs and try again.'];
    header('Location: ems_employment.php');
    exit;
}