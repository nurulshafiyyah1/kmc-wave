<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_family.php');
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

    $stmt = $pdo->prepare('SELECT id FROM employee_family WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
    $family = $stmt->fetch();

    $maritalStatus = !empty($_POST['marital_status']) ? $_POST['marital_status'] : null;
    $spouseName = trim($_POST['spouse_name'] ?? '');
    $spouseIc = trim($_POST['spouse_ic'] ?? '');
    $spouseOccupation = trim($_POST['spouse_occupation'] ?? '');
    $spouseWorkplace = trim($_POST['spouse_workplace'] ?? '');
    $spousePhone = trim($_POST['spouse_phone'] ?? '');
    $fatherName = trim($_POST['father_name'] ?? '');
    $fatherIc = trim($_POST['father_ic'] ?? '');
    $fatherStatus = !empty($_POST['father_status']) ? $_POST['father_status'] : null;
    $fatherPhone = trim($_POST['father_phone'] ?? '');
    $motherName = trim($_POST['mother_name'] ?? '');
    $motherIc = trim($_POST['mother_ic'] ?? '');
    $motherStatus = !empty($_POST['mother_status']) ? $_POST['mother_status'] : null;
    $motherPhone = trim($_POST['mother_phone'] ?? '');
    $emergencyName = trim($_POST['emergency_name'] ?? '');
    $relationship = !empty($_POST['relationship']) ? $_POST['relationship'] : null;
    $emergencyPhone = trim($_POST['emergency_phone'] ?? '');

    if (!$family) {
        $stmt = $pdo->prepare(
            'INSERT INTO employee_family (employee_id, marital_status, spouse_name, spouse_ic, spouse_occupation, spouse_workplace, spouse_phone, father_name, father_ic, father_status, father_phone, mother_name, mother_ic, mother_status, mother_phone, emergency_contact_name, emergency_contact_relationship, emergency_contact_phone)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $employeeId,
            $maritalStatus,
            $spouseName,
            $spouseIc,
            $spouseOccupation,
            $spouseWorkplace,
            $spousePhone,
            $fatherName,
            $fatherIc,
            $fatherStatus,
            $fatherPhone,
            $motherName,
            $motherIc,
            $motherStatus,
            $motherPhone,
            $emergencyName,
            $relationship,
            $emergencyPhone
        ]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE employee_family SET
                marital_status = ?, spouse_name = ?, spouse_ic = ?, spouse_occupation = ?, spouse_workplace = ?, spouse_phone = ?,
                father_name = ?, father_ic = ?, father_status = ?, father_phone = ?,
                mother_name = ?, mother_ic = ?, mother_status = ?, mother_phone = ?,
                emergency_contact_name = ?, emergency_contact_relationship = ?, emergency_contact_phone = ?
             WHERE employee_id = ?'
        );
        $stmt->execute([
            $maritalStatus,
            $spouseName,
            $spouseIc,
            $spouseOccupation,
            $spouseWorkplace,
            $spousePhone,
            $fatherName,
            $fatherIc,
            $fatherStatus,
            $fatherPhone,
            $motherName,
            $motherIc,
            $motherStatus,
            $motherPhone,
            $emergencyName,
            $relationship,
            $emergencyPhone,
            $employeeId
        ]);
    }

    $stmt = $pdo->prepare('DELETE FROM employee_children WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
    $childNames = $_POST['child_name'] ?? [];
    $childIcs = $_POST['child_ic'] ?? [];
    $childDobs = $_POST['child_dob'] ?? [];
    if (is_array($childNames)) {
        $stmt = $pdo->prepare('INSERT INTO employee_children (employee_id, child_name, child_ic, child_dob) VALUES (?, ?, ?, ?)');
        foreach ($childNames as $index => $name) {
            $name = is_string($name) ? trim($name) : '';
            if ($name !== '') {
                $dobVal = !empty($childDobs[$index]) ? $childDobs[$index] : null;
                $stmt->execute([
                    $employeeId,
                    $name,
                    is_string($childIcs[$index] ?? null) ? trim($childIcs[$index]) : '',
                    $dobVal
                ]);
            }
        }
    }
    header('Location: ems_education.php');
    exit;
} catch (Throwable $e) {
    error_log('[ems_family_action] error: ' . $e->getMessage());
    $_SESSION['ems_errors'] = ['Failed to save family details. Please check your inputs and try again.'];
    header('Location: ems_family.php');
    exit;
}