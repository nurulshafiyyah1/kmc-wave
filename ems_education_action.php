<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_education.php');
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

    $stmt = $pdo->prepare('DELETE FROM employee_education WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
    $levels = $_POST['edu_level'] ?? [];
    $fields = $_POST['field_of_study'] ?? [];
    $institutions = $_POST['institution'] ?? [];
    $years = $_POST['grad_year'] ?? [];
    if (is_array($levels)) {
        $stmt = $pdo->prepare('INSERT INTO employee_education (employee_id, level, field_of_study, institution, year_graduated) VALUES (?, ?, ?, ?, ?)');
        foreach ($levels as $index => $level) {
            $level = is_string($level) ? trim($level) : '';
            if ($level !== '') {
                $year = is_numeric($years[$index] ?? null) ? (int) $years[$index] : 0;
                $stmt->execute([
                    $employeeId,
                    $level,
                    is_string($fields[$index] ?? null) ? trim($fields[$index]) : '',
                    is_string($institutions[$index] ?? null) ? trim($institutions[$index]) : '',
                    $year > 0 ? $year : null
                ]);
            }
        }
    }
    $stmt = $pdo->prepare('UPDATE employees SET other_qualifications = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute([
        trim($_POST['other_qualifications'] ?? ''),
        $employeeId
    ]);
    header('Location: ems_sign.php');
    exit;
} catch (Throwable $e) {
    error_log('[ems_education_action] error: ' . $e->getMessage());
    $_SESSION['ems_errors'] = ['Failed to save education details. Please check your inputs and try again.'];
    header('Location: ems_education.php');
    exit;
}



